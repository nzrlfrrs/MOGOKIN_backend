<?php

namespace Tests\Feature;

use App\Models\MitraCommissionInvoice;
use App\Models\Payment;
use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Verification;
use App\Services\CommissionBillingService;
use App\Services\FcmService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Kreait\Firebase\Contract\Messaging;
use Mockery;
use Tests\TestCase;

class FcmNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected User $rider;

    protected User $mitra;

    protected Vehicle $vehicle;

    protected ServiceRequest $serviceRequest;

    protected function setUp(): void
    {
        parent::setUp();

        // 1. Buat user pengendara (pemilik order) dengan FCM token
        $this->rider = User::factory()->create([
            'role' => 'user',
            'name' => 'Pengendara Uji',
            'email' => 'rider@example.com',
            'fcm_token' => 'fcm-token-rider-12345',
        ]);

        // 2. Buat user mitra bengkel dengan FCM token
        $this->mitra = User::factory()->create([
            'role' => 'mitra',
            'name' => 'Mitra Bengkel Uji',
            'email' => 'mitra@example.com',
            'workshop_name' => 'Bengkel Sejahtera',
            'fcm_token' => 'fcm-token-mitra-67890',
        ]);

        // 3. Buat kendaraan milik pengendara
        $this->vehicle = Vehicle::create([
            'user_id' => $this->rider->id,
            'name' => 'Honda Vario 150',
            'plate' => 'B 1234 XYZ',
            'is_primary' => true,
        ]);

        // 4. Buat pesanan bantuan darurat
        $this->serviceRequest = ServiceRequest::create([
            'service_code' => 'MGK-20261027-TEST',
            'user_id' => $this->rider->id,
            'mitra_id' => $this->mitra->id,
            'vehicle_id' => $this->vehicle->id,
            'problem_type' => 'ban_bocor',
            'problem_description' => 'Ban belakang bocor mendadak.',
            'pickup_address' => 'Jl. Pemuda No. 10, Semarang',
            'pickup_latitude' => -6.98970000,
            'pickup_longitude' => 110.42290000,
            'call_fee' => 20000,
        ]);
    }

    /**
     * M4: Pastikan satu transisi status memicu tepat satu notifikasi ke pemilik order.
     */
    public function test_status_transition_triggers_exactly_one_notification_to_order_owner(): void
    {
        $fake = FcmService::fake();

        // Buat satu transisi status baru pada order
        ServiceStatusLog::create([
            'service_request_id' => $this->serviceRequest->id,
            'status' => 'menuju_lokasi',
            'is_active' => true,
            'status_at' => now(),
            'notes' => 'Montir sedang dalam perjalanan menuju lokasi Anda.',
        ]);

        // 1. Tepat satu notifikasi terkirim
        $fake->assertSentCount(1);

        // 2. Notifikasi terkirim ke pemilik order (pengendara)
        $fake->assertSentTo($this->rider, function (string $title, string $body, array $data) {
            return $title === 'Montir Menuju Lokasi'
                && str_contains($body, $this->serviceRequest->service_code)
                && $data['service_code'] === $this->serviceRequest->service_code
                && $data['status'] === 'menuju_lokasi';
        });

        // 3. Mitra tidak menerima notifikasi milik pengendara
        $fake->assertNotSentTo($this->mitra);
    }

    /**
     * M4: Pastikan mitra tidak menerima notifikasi milik pengendara pada setiap transisi status.
     */
    public function test_mitra_does_not_receive_rider_notification_on_multiple_transitions(): void
    {
        $fake = FcmService::fake();

        $transitions = [
            'diterima',
            'menuju_lokasi',
            'tiba',
            'inspeksi',
            'menunggu_pembayaran',
            'selesai',
        ];

        foreach ($transitions as $status) {
            ServiceStatusLog::where('service_request_id', $this->serviceRequest->id)
                ->where('is_active', true)
                ->update(['is_active' => false]);

            ServiceStatusLog::create([
                'service_request_id' => $this->serviceRequest->id,
                'status' => $status,
                'is_active' => true,
                'status_at' => now(),
                'notes' => "Status berganti ke {$status}",
            ]);
        }

        // Jumlah total notifikasi harus sama dengan jumlah transisi
        $fake->assertSentCount(count($transitions));

        // Seluruh notifikasi hanya terkirim ke pengendara
        $riderCount = count(array_filter($fake->sent, fn ($i) => $i['user']->id === $this->rider->id));
        $this->assertEquals(count($transitions), $riderCount);

        // Mitra tidak menerima notifikasi apa pun dari transisi ini
        $fake->assertNotSentTo($this->mitra);
    }

    /**
     * M4: Pastikan judul dan isi pesan dalam Bahasa Indonesia dan payload memuat service_code & status.
     */
    public function test_notification_messages_in_indonesian_with_service_code_and_status(): void
    {
        $fake = FcmService::fake();

        $statuses = [
            'mencari_montir',
            'diterima',
            'menuju_lokasi',
            'tiba',
            'inspeksi',
            'menunggu_pembayaran',
            'selesai',
            'dibatalkan',
        ];

        foreach ($statuses as $index => $status) {
            ServiceStatusLog::where('service_request_id', $this->serviceRequest->id)
                ->where('is_active', true)
                ->update(['is_active' => false]);

            $log = ServiceStatusLog::create([
                'service_request_id' => $this->serviceRequest->id,
                'status' => $status,
                'is_active' => true,
                'status_at' => now(),
                'notes' => 'Catatan status '.$status,
            ]);

            $lastNotification = end($fake->sent);

            $this->assertEquals($this->rider->id, $lastNotification['user']->id);
            $this->assertNotEmpty($lastNotification['title']);
            $this->assertNotEmpty($lastNotification['body']);
            $this->assertEquals($this->serviceRequest->service_code, $lastNotification['data']['service_code']);
            $this->assertEquals($status, $lastNotification['data']['status']);
        }
    }

    /**
     * M4: Pastikan transisi status melalui API MitraOrderController memicu notifikasi FCM ke pengendara.
     */
    public function test_status_update_via_mitra_api_triggers_notification_to_rider(): void
    {
        $fake = FcmService::fake();

        // Set status awal ke 'diterima'
        ServiceStatusLog::create([
            'service_request_id' => $this->serviceRequest->id,
            'status' => 'diterima',
            'is_active' => true,
            'status_at' => now(),
        ]);

        // Reset buffer fake agar hanya merekam aksi PATCH API
        $fake->sent = [];

        $response = $this->actingAs($this->mitra, 'sanctum')
            ->patchJson("/api/mitra/orders/{$this->serviceRequest->id}/status", [
                'status' => 'menuju_lokasi',
                'notes' => 'Montir sedang menuju ke lokasi Anda.',
            ]);

        $response->assertStatus(200);

        // Tepat satu notifikasi terkirim
        $fake->assertSentCount(1);
        $fake->assertSentTo($this->rider, function ($title, $body, $data) {
            return $data['status'] === 'menuju_lokasi'
                && $data['service_code'] === $this->serviceRequest->service_code;
        });
        $fake->assertNotSentTo($this->mitra);
    }

    /**
     * M4: Ganti dua Log::info di VerificationController dengan FCM nyata (Verifikasi Bengkel Disetujui).
     */
    public function test_admin_approving_verification_sends_fcm_to_mitra(): void
    {
        $fake = FcmService::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $verification = Verification::create([
            'user_id' => $this->mitra->id,
            'id_card_number' => '3301012345670001',
            'id_card_photo' => 'documents/ktp.jpg',
            'workshop_photo' => 'documents/bengkel.jpg',
            'verification_status' => 'pending',
        ]);

        $response = $this->actingAs($admin, 'web')
            ->post("/admin/bengkel/{$verification->id}/approve");

        $response->assertRedirect("/admin/bengkel/{$verification->id}");

        $fake->assertSentTo($this->mitra, function (string $title, string $body, array $data) use ($verification) {
            return $title === 'Verifikasi Bengkel Disetujui'
                && str_contains($body, 'disetujui')
                && $data['type'] === 'verification'
                && $data['status'] === 'approved'
                && $data['verification_id'] === (string) $verification->id;
        });
    }

    /**
     * M4: Ganti dua Log::info di VerificationController dengan FCM nyata (Verifikasi Bengkel Ditolak).
     */
    public function test_admin_rejecting_verification_sends_fcm_to_mitra(): void
    {
        $fake = FcmService::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $verification = Verification::create([
            'user_id' => $this->mitra->id,
            'id_card_number' => '3301012345670001',
            'id_card_photo' => 'documents/ktp.jpg',
            'workshop_photo' => 'documents/bengkel.jpg',
            'verification_status' => 'pending',
        ]);

        $response = $this->actingAs($admin, 'web')
            ->post("/admin/bengkel/{$verification->id}/reject", [
                'rejection_reason' => 'Foto KTP tidak terbaca jelas.',
            ]);

        $response->assertRedirect("/admin/bengkel/{$verification->id}");

        $fake->assertSentTo($this->mitra, function (string $title, string $body, array $data) use ($verification) {
            return $title === 'Verifikasi Bengkel Ditolak'
                && str_contains($body, 'Foto KTP tidak terbaca jelas.')
                && $data['type'] === 'verification'
                && $data['status'] === 'rejected'
                && $data['verification_id'] === (string) $verification->id
                && $data['reason'] === 'Foto KTP tidak terbaca jelas.';
        });
    }

    /**
     * M4: Kalau kredensial kosong, service cukup Log::warning dan return false -- jangan crash.
     */
    public function test_fcm_service_logs_warning_and_returns_false_when_credentials_empty(): void
    {
        config([
            'services.fcm.credentials' => null,
            'services.firebase.credentials' => null,
            'firebase.projects.app.credentials' => null,
        ]);

        Log::shouldReceive('warning')
            ->atLeast()
            ->once()
            ->withArgs(function ($message) {
                return str_contains($message, 'credentials are not configured');
            });

        $service = new FcmService;
        $result = $service->sendToUser($this->rider, 'Judul', 'Pesan');

        $this->assertFalse($result);
    }

    /**
     * M4: Service tidak crash jika kredensial file tidak ditemukan di disk.
     */
    public function test_fcm_service_logs_warning_when_credentials_file_not_found(): void
    {
        config([
            'services.fcm.credentials' => 'nonexistent/path/to/firebase-credentials.json',
        ]);

        Log::shouldReceive('warning')
            ->atLeast()
            ->once()
            ->withArgs(function ($message) {
                return str_contains($message, 'credentials file not found');
            });

        $service = new FcmService;
        $result = $service->sendToUser($this->rider, 'Judul', 'Pesan');

        $this->assertFalse($result);
    }

    /**
     * M4: Service mengembalikan false dan mencatat log jika user tidak punya FCM token.
     */
    public function test_fcm_service_returns_false_when_user_has_no_fcm_token(): void
    {
        config([
            'services.fcm.credentials' => '{"type": "service_account"}',
        ]);

        $userWithoutToken = User::factory()->create(['fcm_token' => null]);

        Log::shouldReceive('warning')
            ->atLeast()
            ->once()
            ->withArgs(function ($message) use ($userWithoutToken) {
                return str_contains($message, (string) $userWithoutToken->id);
            });

        $service = new FcmService;
        $result = $service->sendToUser($userWithoutToken, 'Judul', 'Pesan');

        $this->assertFalse($result);
    }

    /**
     * M4: Service menangani pengecualian messaging tanpa crash dan mengembalikan false.
     */
    public function test_fcm_service_catches_messaging_exception_gracefully(): void
    {
        config([
            'services.fcm.credentials' => '{"type": "service_account"}',
        ]);

        $mockMessaging = Mockery::mock(Messaging::class);
        $mockMessaging->shouldReceive('send')
            ->once()
            ->andThrow(new \RuntimeException('FCM Network connection timeout'));

        Log::shouldReceive('warning')
            ->atLeast()
            ->once()
            ->withArgs(function ($message) {
                return str_contains($message, 'FCM Network connection timeout');
            });

        $service = new FcmService($mockMessaging);
        $result = $service->sendToUser($this->rider, 'Judul', 'Pesan');

        $this->assertFalse($result);
    }

    public function test_new_order_sends_incoming_order_fcm_to_preferred_mitra_only(): void
    {
        $fake = FcmService::fake();

        $preferredMitra = User::factory()->create([
            'role' => 'mitra',
            'is_active' => true,
            'is_online' => true,
            'latitude' => -6.9900,
            'longitude' => 110.4230,
            'fcm_token' => 'token-preferred',
        ]);
        Verification::create([
            'user_id' => $preferredMitra->id,
            'id_card_number' => '3301012345670099',
            'id_card_photo' => 'documents/ktp.jpg',
            'workshop_photo' => 'documents/bengkel.jpg',
            'verification_status' => 'approved',
        ]);

        $otherMitra = User::factory()->create([
            'role' => 'mitra',
            'is_active' => true,
            'is_online' => true,
            'latitude' => -6.9901,
            'longitude' => 110.4231,
            'fcm_token' => 'token-other',
        ]);
        Verification::create([
            'user_id' => $otherMitra->id,
            'id_card_number' => '3301012345670098',
            'id_card_photo' => 'documents/ktp.jpg',
            'workshop_photo' => 'documents/bengkel.jpg',
            'verification_status' => 'approved',
        ]);

        $response = $this->actingAs($this->rider, 'sanctum')
            ->postJson('/api/service-requests', [
                'vehicle_id' => $this->vehicle->id,
                'preferred_mitra_id' => $preferredMitra->id,
                'problem_type' => 'ban_bocor',
                'problem_description' => 'Ban belakang kempes',
                'pickup_address' => 'Jl. Pandanaran No. 5, Semarang',
                'pickup_latitude' => -6.9897,
                'pickup_longitude' => 110.4229,
            ]);

        $response->assertStatus(201);

        $fake->assertSentTo($preferredMitra, fn ($t, $b, $d) => $d['type'] === 'incoming_order'
            && $d['channel_id'] === FcmService::CHANNEL_EMERGENCY
            && $d['problem_type'] === 'ban_bocor');
        $fake->assertNotSentTo($otherMitra);
    }

    public function test_broadcast_order_notifies_only_nearby_online_approved_mitras(): void
    {
        $fake = FcmService::fake();

        $nearbyMitra = User::factory()->create([
            'role' => 'mitra',
            'is_active' => true,
            'is_online' => true,
            'latitude' => -6.9910,
            'longitude' => 110.4240,
            'fcm_token' => 'token-nearby',
        ]);
        Verification::create([
            'user_id' => $nearbyMitra->id,
            'id_card_number' => '3301012345670011',
            'id_card_photo' => 'documents/ktp.jpg',
            'workshop_photo' => 'documents/bengkel.jpg',
            'verification_status' => 'approved',
        ]);

        $farMitra = User::factory()->create([
            'role' => 'mitra',
            'is_active' => true,
            'is_online' => true,
            'latitude' => -7.7956, // Yogyakarta (> 80 km)
            'longitude' => 110.3695,
            'fcm_token' => 'token-far',
        ]);
        Verification::create([
            'user_id' => $farMitra->id,
            'id_card_number' => '3301012345670012',
            'id_card_photo' => 'documents/ktp.jpg',
            'workshop_photo' => 'documents/bengkel.jpg',
            'verification_status' => 'approved',
        ]);

        $offlineMitra = User::factory()->create([
            'role' => 'mitra',
            'is_active' => true,
            'is_online' => false,
            'latitude' => -6.9910,
            'longitude' => 110.4240,
            'fcm_token' => 'token-offline',
        ]);
        Verification::create([
            'user_id' => $offlineMitra->id,
            'id_card_number' => '3301012345670013',
            'id_card_photo' => 'documents/ktp.jpg',
            'workshop_photo' => 'documents/bengkel.jpg',
            'verification_status' => 'approved',
        ]);

        $response = $this->actingAs($this->rider, 'sanctum')
            ->postJson('/api/service-requests', [
                'vehicle_id' => $this->vehicle->id,
                'problem_type' => 'aki_mati',
                'problem_description' => 'Motor tidak bisa distarter',
                'pickup_address' => 'Simpang Lima, Semarang',
                'pickup_latitude' => -6.9903,
                'pickup_longitude' => 110.4229,
            ]);

        $response->assertStatus(201);

        $fake->assertSentTo($nearbyMitra, fn ($t, $b, $d) => $d['type'] === 'incoming_order');
        $fake->assertNotSentTo($farMitra);
        $fake->assertNotSentTo($offlineMitra);
    }

    public function test_chat_messages_send_two_way_fcm_to_counterpart_only(): void
    {
        $fake = FcmService::fake();

        ServiceStatusLog::create([
            'service_request_id' => $this->serviceRequest->id,
            'status' => 'menuju_lokasi',
            'is_active' => true,
            'status_at' => now(),
        ]);
        $fake->sent = [];

        $this->actingAs($this->rider, 'sanctum')
            ->postJson("/api/service-requests/{$this->serviceRequest->id}/messages", [
                'body' => 'Halo mas, posisi saya dekat halte ya.',
            ])
            ->assertStatus(201);

        $fake->assertSentTo($this->mitra, fn ($t, $b, $d) => $d['type'] === 'chat_message'
            && $d['channel_id'] === FcmService::CHANNEL_CHAT
            && str_contains($b, 'dekat halte'));
        $fake->assertNotSentTo($this->rider);

        $fake->sent = [];

        $this->actingAs($this->mitra, 'sanctum')
            ->postJson("/api/service-requests/{$this->serviceRequest->id}/messages", [
                'body' => 'Siap kak, 5 menit lagi sampai.',
            ])
            ->assertStatus(201);

        $fake->assertSentTo($this->rider, fn ($t, $b, $d) => $d['type'] === 'chat_message'
            && str_contains($b, '5 menit lagi'));
        $fake->assertNotSentTo($this->mitra);
    }

    public function test_payment_submission_sends_fcm_to_mitra(): void
    {
        Storage::fake('public');
        $fake = FcmService::fake();

        $this->mitra->update(['qris_image' => 'qris/mitra-test.png']);
        $this->serviceRequest->update(['total_amount' => 50000]);
        ServiceStatusLog::create([
            'service_request_id' => $this->serviceRequest->id,
            'status' => 'menunggu_pembayaran',
            'is_active' => true,
            'status_at' => now(),
        ]);
        $fake->sent = [];

        $pngBytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
        );

        $response = $this->actingAs($this->rider, 'sanctum')
            ->post("/api/service-requests/{$this->serviceRequest->id}/payment", [
                'payment_method' => 'qris',
                'payment_proof' => UploadedFile::fake()->createWithContent('bukti.png', $pngBytes),
            ]);

        $response->assertStatus(201);

        $fake->assertSentTo($this->mitra, fn ($t, $b, $d) => $d['type'] === 'payment_submitted'
            && $d['payment_method'] === 'qris'
            && $d['service_request_id'] === (string) $this->serviceRequest->id);
    }

    public function test_rider_cancellation_sends_fcm_to_assigned_mitra(): void
    {
        $fake = FcmService::fake();

        ServiceStatusLog::create([
            'service_request_id' => $this->serviceRequest->id,
            'status' => 'menuju_lokasi',
            'is_active' => true,
            'status_at' => now(),
        ]);
        $fake->sent = [];

        $this->actingAs($this->rider, 'sanctum')
            ->postJson("/api/service-requests/{$this->serviceRequest->id}/cancel", [
                'reason' => 'Motor sudah hidup kembali.',
            ])
            ->assertStatus(200);

        $fake->assertSentTo($this->mitra, fn ($t, $b, $d) => $d['type'] === 'order_cancelled_mitra'
            && $d['reason'] === 'Motor sudah hidup kembali.');
    }

    public function test_commission_created_and_overdue_send_fcm_to_mitra(): void
    {
        $fake = FcmService::fake();

        Payment::create([
            'service_request_id' => $this->serviceRequest->id,
            'payment_method' => 'tunai',
            'payment_status' => 'paid',
            'amount' => 100000,
            'platform_fee' => 10000,
            'mitra_earnings' => 90000,
            'paid_at' => now('Asia/Jakarta')->subMonthNoOverflow()->startOfMonth()->addDays(2),
        ]);

        $billing = app(CommissionBillingService::class);
        $period = now('Asia/Jakarta')->subMonthNoOverflow()->format('Y-m');

        $generated = $billing->generateForMonth($period);
        $this->assertEquals(1, $generated);

        $fake->assertSentTo($this->mitra, fn ($t, $b, $d) => $d['type'] === 'commission_created'
            && $d['period_month'] === $period);

        $fake->sent = [];
        $invoice = MitraCommissionInvoice::where('mitra_id', $this->mitra->id)->firstOrFail();
        $invoice->update(['due_date' => now('Asia/Jakarta')->subDay()->toDateString()]);

        $overdueCount = $billing->enforceOverdue(now('Asia/Jakarta'));
        $this->assertEquals(1, $overdueCount);

        $fake->assertSentTo($this->mitra, fn ($t, $b, $d) => $d['type'] === 'commission_overdue'
            && $d['invoice_id'] === (string) $invoice->id);
    }

    public function test_review_submission_sends_fcm_to_mitra(): void
    {
        $fake = FcmService::fake();

        ServiceStatusLog::create([
            'service_request_id' => $this->serviceRequest->id,
            'status' => 'selesai',
            'is_active' => true,
            'status_at' => now(),
        ]);
        $fake->sent = [];

        $this->actingAs($this->rider, 'sanctum')
            ->postJson("/api/service-requests/{$this->serviceRequest->id}/review", [
                'rating' => 5,
                'comment' => 'Montir sangat cepat dan ramah!',
            ])
            ->assertStatus(201);

        $fake->assertSentTo($this->mitra, fn ($t, $b, $d) => $d['type'] === 'review_received'
            && $d['rating'] === '5');
    }

    public function test_admin_suspend_and_reactivate_send_account_status_fcm(): void
    {
        $fake = FcmService::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $reason = config('suspend.reasons_by_role.mitra')[0];

        $this->actingAs($admin, 'web')
            ->patch("/admin/users/{$this->mitra->id}/toggle-status", [
                'is_active' => false,
                'suspend_reason' => $reason,
            ])
            ->assertRedirect();

        $fake->assertSentTo($this->mitra, fn ($t, $b, $d) => $d['type'] === 'account_status'
            && $d['is_active'] === 'false'
            && str_contains($d['reason'], $reason));

        $fake->sent = [];

        $this->actingAs($admin, 'web')
            ->patch("/admin/users/{$this->mitra->id}/toggle-status", [
                'is_active' => true,
            ])
            ->assertRedirect();

        $fake->assertSentTo($this->mitra, fn ($t, $b, $d) => $d['type'] === 'account_status'
            && $d['is_active'] === 'true');
    }

    /**
     * Issue #84: Transisi ServiceStatusLog mengirim FCM data-only berpayload progres lengkap
     * (type=order_status_progress, title, body, service_request_id, service_code, status, workshop_name)
     * tepat ke pemilik order, sementara notifikasi umum (sendToUser) tetap non-data-only.
     */
    public function test_status_transition_sends_data_only_live_order_progress_payload_with_workshop_name(): void
    {
        $fake = FcmService::fake();

        ServiceStatusLog::create([
            'service_request_id' => $this->serviceRequest->id,
            'status' => 'menuju_lokasi',
            'is_active' => true,
            'status_at' => now(),
            'notes' => 'Montir sedang menuju lokasi.',
        ]);

        $fake->assertSentCount(1);
        $fake->assertDataOnlySentTo($this->rider, function (array $data) {
            return ($data['type'] ?? null) === 'order_status_progress'
                && ($data['title'] ?? null) === 'Montir Menuju Lokasi'
                && str_contains((string) ($data['body'] ?? ''), $this->serviceRequest->service_code)
                && ($data['service_request_id'] ?? null) === (string) $this->serviceRequest->id
                && ($data['service_code'] ?? null) === $this->serviceRequest->service_code
                && ($data['status'] ?? null) === 'menuju_lokasi'
                && ($data['workshop_name'] ?? null) === 'Bengkel Sejahtera';
        });
        $fake->assertNotSentTo($this->mitra);

        // Saat belum ada mitra (mencari_montir), workshop_name dikirim sebagai string kosong.
        $searchingOrder = ServiceRequest::create([
            'service_code' => 'MGK-20261130-SEARCH',
            'user_id' => $this->rider->id,
            'mitra_id' => null,
            'vehicle_id' => $this->vehicle->id,
            'problem_type' => 'aki_mati',
            'problem_description' => 'Aki drop.',
            'pickup_address' => 'Jl. Pandanaran',
            'pickup_latitude' => -6.9900,
            'pickup_longitude' => 110.4200,
            'call_fee' => 10000,
        ]);

        $fake->sent = [];
        ServiceStatusLog::create([
            'service_request_id' => $searchingOrder->id,
            'status' => 'mencari_montir',
            'is_active' => true,
            'status_at' => now(),
        ]);

        $fake->assertDataOnlySentTo($this->rider, fn (array $data) => ($data['type'] ?? null) === 'order_status_progress'
            && ($data['status'] ?? null) === 'mencari_montir'
            && ($data['workshop_name'] ?? null) === ''
            && ($data['service_code'] ?? null) === 'MGK-20261130-SEARCH');
    }

    /**
     * Issue #84: FcmService::sendDataOnlyToUser mengirim CloudMessage tanpa blok notification
     * dengan Android priority high, sedangkan sendToUser tetap menyertakan blok notification.
     */
    public function test_fcm_service_send_data_only_omits_notification_block_and_uses_android_high_priority(): void
    {
        config(['services.fcm.credentials' => '{"type":"service_account","project_id":"mogokin-test"}']);

        $capturedPayload = null;
        $messagingMock = Mockery::mock(Messaging::class);
        $messagingMock->shouldReceive('send')
            ->once()
            ->with(Mockery::on(function ($message) use (&$capturedPayload) {
                $capturedPayload = method_exists($message, 'jsonSerialize')
                    ? $message->jsonSerialize()
                    : (is_array($message) ? $message : []);

                return true;
            }))
            ->andReturn([]);

        $service = new FcmService($messagingMock);
        $sent = $service->sendDataOnlyToUser($this->rider, [
            'type' => 'order_status_progress',
            'title' => 'Montir Tiba di Lokasi',
            'body' => 'Montir sudah tiba.',
            'service_request_id' => $this->serviceRequest->id,
            'service_code' => $this->serviceRequest->service_code,
            'status' => 'tiba',
            'workshop_name' => 'Bengkel Sejahtera',
        ]);

        $this->assertTrue($sent);
        $this->assertIsArray($capturedPayload);
        $this->assertArrayNotHasKey('notification', $capturedPayload);
        $this->assertSame('high', $capturedPayload['android']['priority'] ?? null);
        $this->assertArrayNotHasKey('notification', $capturedPayload['android'] ?? []);
        $this->assertSame('order_status_progress', $capturedPayload['data']['type'] ?? null);
        $this->assertSame((string) $this->serviceRequest->id, $capturedPayload['data']['service_request_id'] ?? null);
        $this->assertSame('Bengkel Sejahtera', $capturedPayload['data']['workshop_name'] ?? null);

        // Pastikan notifikasi umum via sendToUser tetap membawa blok notification (non-regresi).
        $generalPayload = null;
        $generalMock = Mockery::mock(Messaging::class);
        $generalMock->shouldReceive('send')
            ->once()
            ->with(Mockery::on(function ($message) use (&$generalPayload) {
                $generalPayload = method_exists($message, 'jsonSerialize')
                    ? $message->jsonSerialize()
                    : (is_array($message) ? $message : []);

                return true;
            }))
            ->andReturn([]);

        $generalService = new FcmService($generalMock);
        $this->assertTrue($generalService->sendToUser(
            $this->mitra,
            'Pesan Baru',
            'Halo montir',
            ['type' => 'chat_message']
        ));
        $this->assertArrayHasKey('notification', $generalPayload);
        $this->assertSame('Pesan Baru', $generalPayload['notification']['title'] ?? null);
    }
}
