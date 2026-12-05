<?php

namespace Tests\Feature;

use App\Models\ServiceItem;
use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\CallFeePricingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MitraOrderFlowApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        // Selesaikan order aktif seeder milik mitra agar test accept() dimulai dari kondisi mitra bebas order
        ServiceStatusLog::whereHas('serviceRequest', fn ($q) => $q->whereNotNull('mitra_id'))
            ->where('is_active', true)
            ->whereIn('status', ['diterima', 'menuju_lokasi', 'tiba', 'inspeksi', 'menunggu_pembayaran'])
            ->update(['status' => 'selesai']);
    }

    /**
     * Helper untuk membuat pesanan darurat baru berstatus 'mencari_montir'.
     */
    protected function createEmergencyOrder(User $user, array $overrides = []): ServiceRequest
    {
        $vehicle = $user->vehicles()->first() ?? Vehicle::create([
            'user_id' => $user->id,
            'plate_number' => 'H 1234 XY',
            'brand' => 'Honda',
            'model' => 'Vario 150',
            'year' => 2021,
            'color' => 'Hitam',
            'is_default' => true,
        ]);

        $order = ServiceRequest::create(array_merge([
            'service_code' => 'MGN-' . now()->format('Ymd') . '-9999',
            'user_id' => $user->id,
            'mitra_id' => null,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'problem_description' => 'Ban bocor di Simpang Lima',
            'problem_photo' => null,
            'pickup_address' => 'Simpang Lima, Semarang',
            'pickup_latitude' => -6.990200,
            'pickup_longitude' => 110.422800,
            'call_fee' => 0,
            'service_fee' => 0,
            'total_amount' => 0,
        ], $overrides));

        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'mencari_montir',
            'is_active' => true,
            'status_at' => now(),
            'notes' => 'Pesanan baru mencari montir.',
        ]);

        return $order;
    }

    public function test_mitra_can_get_nearby_orders_within_radius_with_haversine()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $token = $mitra->createToken('mitra_token')->plainTextToken;

        // Order 1: Sekitar Simpang Lima (~0.1 km dari Bengkel Sinar Jaya di Pandanaran)
        $nearOrder = $this->createEmergencyOrder($user, [
            'service_code' => 'MGN-20261025-0001',
            'pickup_latitude' => -6.990200,
            'pickup_longitude' => 110.422800,
        ]);

        // Order 2: Di Jakarta (~440 km dari Semarang)
        $farOrder = $this->createEmergencyOrder($user, [
            'service_code' => 'MGN-20261025-0002',
            'pickup_latitude' => -6.208800,
            'pickup_longitude' => 106.845600,
        ]);

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/mitra/orders/nearby?latitude=-6.989700&longitude=110.422900&radius=15');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Daftar pesanan darurat terdekat berhasil dimuat.',
            ]);

        $data = $response->json('data');
        $this->assertTrue(collect($data)->contains('id', $nearOrder->id));
        $this->assertFalse(collect($data)->contains('id', $farOrder->id));

        $foundNear = collect($data)->firstWhere('id', $nearOrder->id);
        $this->assertNotNull($foundNear);
        $this->assertArrayHasKey('distance', $foundNear);
        $this->assertLessThanOrEqual(1.0, $foundNear['distance']);
    }

    public function test_mitra_nearby_orders_uses_fallback_to_mitra_profile_coordinates()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $mitra = User::where('email', 'mitra@mogokin.id')->first(); // Punya lat & lon di DB
        $token = $mitra->createToken('mitra_token')->plainTextToken;

        $nearOrder = $this->createEmergencyOrder($user, [
            'service_code' => 'MGN-20261025-0010',
            'pickup_latitude' => -6.990200,
            'pickup_longitude' => 110.422800,
        ]);

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/mitra/orders/nearby');

        $response->assertStatus(200);
        $data = $response->json('data');
        $this->assertTrue(collect($data)->contains('id', $nearOrder->id));
    }

    public function test_non_mitra_cannot_access_nearby_orders()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $token = $user->createToken('user_token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/mitra/orders/nearby');

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Akses ditolak. Endpoint ini hanya untuk mitra.',
            ]);
    }

    public function test_mitra_can_accept_available_order()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $token = $mitra->createToken('mitra_token')->plainTextToken;

        $order = $this->createEmergencyOrder($user);

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/mitra/orders/{$order->id}/accept");

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Pesanan berhasil diterima.',
                'data' => [
                    'id' => $order->id,
                    'mitra_id' => $mitra->id,
                    'active_status_log' => [
                        'status' => 'diterima',
                        'is_active' => true,
                    ],
                ],
            ]);

        // Verifikasi database
        $this->assertDatabaseHas('service_requests', [
            'id' => $order->id,
            'mitra_id' => $mitra->id,
        ]);

        $this->assertDatabaseHas('service_status_logs', [
            'service_request_id' => $order->id,
            'status' => 'mencari_montir',
            'is_active' => false,
        ]);

        $this->assertDatabaseHas('service_status_logs', [
            'service_request_id' => $order->id,
            'status' => 'diterima',
            'is_active' => true,
        ]);
    }

    public function test_race_condition_second_mitra_gets_409_conflict()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $mitra1 = User::where('email', 'mitra@mogokin.id')->first();
        $mitra2 = User::where('email', 'mitra2@mogokin.id')->first();
        $mitra2->latestVerification->update(['verification_status' => 'approved']);

        $token1 = $mitra1->createToken('mitra1_token')->plainTextToken;
        $token2 = $mitra2->createToken('mitra2_token')->plainTextToken;

        $order = $this->createEmergencyOrder($user);

        // Mitra 1 menerima order lebih dulu
        $response1 = $this->withHeader('Authorization', 'Bearer ' . $token1)
            ->postJson("/api/mitra/orders/{$order->id}/accept");
        $response1->assertStatus(200);

        // Reset auth cache agar berganti user ke Mitra 2
        $this->app['auth']->forgetGuards();

        // Mitra 2 mencoba menerima order yang sama
        $response2 = $this->withHeader('Authorization', 'Bearer ' . $token2)
            ->postJson("/api/mitra/orders/{$order->id}/accept");

        $response2->assertStatus(409)
            ->assertJson([
                'success' => false,
                'message' => 'Order sudah diambil oleh mitra lain atau tidak tersedia.',
            ]);
    }

    public function test_mitra_decline_order_leaves_status_and_mitra_id_unchanged()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $token = $mitra->createToken('mitra_token')->plainTextToken;

        $order = $this->createEmergencyOrder($user);

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/mitra/orders/{$order->id}/decline");

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Pesanan berhasil ditolak. Pesanan tetap tersedia untuk mitra lain.',
                'data' => [
                    'id' => $order->id,
                    'mitra_id' => null,
                    'active_status_log' => [
                        'status' => 'mencari_montir',
                        'is_active' => true,
                    ],
                ],
            ]);

        $this->assertDatabaseHas('service_requests', [
            'id' => $order->id,
            'mitra_id' => null,
        ]);
    }

    public function test_full_mitra_status_transition_step_by_step()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $token = $mitra->createToken('mitra_token')->plainTextToken;

        $order = $this->createEmergencyOrder($user);

        // 1. Terima order
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/mitra/orders/{$order->id}/accept")
            ->assertStatus(200);

        // 2. Transisi: diterima -> menuju_lokasi
        $resStep1 = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->patchJson("/api/mitra/orders/{$order->id}/status", [
                'status' => 'menuju_lokasi',
                'notes' => 'Sedang dalam perjalanan membawa peralatan tambal ban.',
            ]);
        $resStep1->assertStatus(200)
            ->assertJsonPath('data.active_status_log.status', 'menuju_lokasi');

        // 3. Transisi: menuju_lokasi -> tiba
        $resStep2 = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->patchJson("/api/mitra/orders/{$order->id}/status", [
                'status' => 'tiba',
                'notes' => 'Montir sudah tiba di lokasi pengendara.',
            ]);
        $resStep2->assertStatus(200)
            ->assertJsonPath('data.active_status_log.status', 'tiba');

        // 4. Transisi: tiba -> inspeksi
        $resStep3 = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->patchJson("/api/mitra/orders/{$order->id}/status", [
                'status' => 'inspeksi',
                'notes' => 'Sedang memeriksa kondisi kebocoran ban dan velg.',
            ]);
        $resStep3->assertStatus(200)
            ->assertJsonPath('data.active_status_log.status', 'inspeksi');
    }

    public function test_invalid_status_transition_jump_rejected_with_422()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $token = $mitra->createToken('mitra_token')->plainTextToken;

        $order = $this->createEmergencyOrder($user);

        // Terima order (status saat ini: 'diterima')
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/mitra/orders/{$order->id}/accept")
            ->assertStatus(200);

        // Coba loncat langsung ke 'inspeksi' tanpa 'menuju_lokasi' & 'tiba'
        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->patchJson("/api/mitra/orders/{$order->id}/status", [
                'status' => 'inspeksi',
            ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
            ]);
    }

    public function test_mitra_cannot_set_status_to_selesai_or_menunggu_pembayaran_via_status_endpoint()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $token = $mitra->createToken('mitra_token')->plainTextToken;

        $order = $this->createEmergencyOrder($user);
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/mitra/orders/{$order->id}/accept")
            ->assertStatus(200);

        // Coba set status 'selesai' langsung
        $resSelesai = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->patchJson("/api/mitra/orders/{$order->id}/status", [
                'status' => 'selesai',
            ]);
        $resSelesai->assertStatus(422);

        // Coba set status 'menunggu_pembayaran' via status endpoint (harus via inspection endpoint)
        $resBayar = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->patchJson("/api/mitra/orders/{$order->id}/status", [
                'status' => 'menunggu_pembayaran',
            ]);
        $resBayar->assertStatus(422);
    }

    public function test_mitra_can_cancel_order_with_cancellation_reason()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $token = $mitra->createToken('mitra_token')->plainTextToken;

        $order = $this->createEmergencyOrder($user);
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/mitra/orders/{$order->id}/accept")
            ->assertStatus(200);

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->patchJson("/api/mitra/orders/{$order->id}/status", [
                'status' => 'dibatalkan',
                'notes' => 'Pengendara membatalkan karena motor berhasil didorong ke rumah teman.',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.active_status_log.status', 'dibatalkan');

        $this->assertDatabaseHas('service_requests', [
            'id' => $order->id,
            'cancellation_reason' => 'Pengendara membatalkan karena motor berhasil didorong ke rumah teman.',
        ]);
    }

    public function test_unauthorized_mitra_cannot_update_status_or_inspect()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $mitra1 = User::where('email', 'mitra@mogokin.id')->first();
        $mitra2 = User::where('email', 'mitra2@mogokin.id')->first();
        $mitra2->latestVerification->update(['verification_status' => 'approved']);

        $token1 = $mitra1->createToken('mitra1_token')->plainTextToken;
        $token2 = $mitra2->createToken('mitra2_token')->plainTextToken;

        $order = $this->createEmergencyOrder($user);

        // Mitra 1 menerima order
        $this->withHeader('Authorization', 'Bearer ' . $token1)
            ->postJson("/api/mitra/orders/{$order->id}/accept")
            ->assertStatus(200);

        // Reset auth cache agar berganti user ke Mitra 2
        $this->app['auth']->forgetGuards();

        // Mitra 2 mencoba mengubah status order milik Mitra 1
        $resStatus = $this->withHeader('Authorization', 'Bearer ' . $token2)
            ->patchJson("/api/mitra/orders/{$order->id}/status", [
                'status' => 'menuju_lokasi',
            ]);
        $resStatus->assertStatus(403);

        // Mitra 2 mencoba menginput inspeksi
        $resInspect = $this->withHeader('Authorization', 'Bearer ' . $token2)
            ->postJson("/api/mitra/orders/{$order->id}/inspection", [
                'diagnosis' => 'Ban bocor',
                'call_fee' => 10000,
                'service_items' => [
                    ['item_name' => 'Tambal', 'item_price' => 15000, 'quantity' => 1],
                ],
            ]);
        $resInspect->assertStatus(403);
    }

    public function test_mitra_can_store_inspection_with_fees_and_service_items()
    {
        Storage::fake('public');

        $user = User::where('email', 'user@mogokin.id')->first();
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $token = $mitra->createToken('mitra_token')->plainTextToken;

        $order = $this->createEmergencyOrder($user);

        // Alur sampai ke status 'inspeksi'
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/mitra/orders/{$order->id}/accept");
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->patchJson("/api/mitra/orders/{$order->id}/status", ['status' => 'menuju_lokasi']);
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->patchJson("/api/mitra/orders/{$order->id}/status", ['status' => 'tiba']);
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->patchJson("/api/mitra/orders/{$order->id}/status", ['status' => 'inspeksi']);

        $photo = UploadedFile::fake()->create('inspeksi_ban.jpg', 150, 'image/jpeg');

        $expectedPricing = CallFeePricingService::calculateFromCoords(
            (float) $mitra->latitude,
            (float) $mitra->longitude,
            (float) $order->pickup_latitude,
            (float) $order->pickup_longitude
        );
        $expectedCallFee = (float) $expectedPricing['call_fee'];
        $expectedTotal = $expectedCallFee + 35000;

        // Input hasil inspeksi (menguji juga bahwa payload call_fee klien diabaikan & tetap terkunci sesuai jarak server)
        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/mitra/orders/{$order->id}/inspection", [
                'diagnosis' => 'Paku baja 5cm menancap pada ban belakang. Velg aman.',
                'inspection_photo' => $photo,
                'call_fee' => 99999,
                'service_items' => [
                    [
                        'item_name' => 'Jasa Tambal Ban Tubeless',
                        'item_price' => 25000,
                        'quantity' => 1,
                    ],
                    [
                        'item_name' => 'Pengisian Angin Nitrogen',
                        'item_price' => 5000,
                        'quantity' => 2,
                    ],
                ],
            ]);

        // Total: call_fee jarak server + 25.000 + (5.000 * 2)
        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Hasil inspeksi dan rincian biaya berhasil disimpan. Menunggu pembayaran pelanggan.',
                'data' => [
                    'id' => $order->id,
                    'diagnosis' => 'Paku baja 5cm menancap pada ban belakang. Velg aman.',
                    'call_fee' => $expectedCallFee,
                    'service_fee' => 35000,
                    'total_amount' => $expectedTotal,
                    'active_status_log' => [
                        'status' => 'menunggu_pembayaran',
                        'is_active' => true,
                    ],
                ],
            ]);

        // Verifikasi database
        $this->assertDatabaseHas('service_requests', [
            'id' => $order->id,
            'call_fee' => $expectedCallFee,
            'service_fee' => 35000,
            'total_amount' => $expectedTotal,
        ]);

        $this->assertDatabaseHas('service_items', [
            'service_request_id' => $order->id,
            'item_name' => 'Jasa Tambal Ban Tubeless',
            'item_price' => 25000,
            'quantity' => 1,
            'subtotal' => 25000,
        ]);

        $this->assertDatabaseHas('service_items', [
            'service_request_id' => $order->id,
            'item_name' => 'Pengisian Angin Nitrogen',
            'item_price' => 5000,
            'quantity' => 2,
            'subtotal' => 10000,
        ]);

        $this->assertDatabaseHas('service_status_logs', [
            'service_request_id' => $order->id,
            'status' => 'inspeksi',
            'is_active' => false,
        ]);

        $this->assertDatabaseHas('service_status_logs', [
            'service_request_id' => $order->id,
            'status' => 'menunggu_pembayaran',
            'is_active' => true,
        ]);
    }

    public function test_store_inspection_rejected_if_order_not_in_inspeksi_status()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $token = $mitra->createToken('mitra_token')->plainTextToken;

        $order = $this->createEmergencyOrder($user);
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/mitra/orders/{$order->id}/accept"); // Status saat ini: 'diterima'

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/mitra/orders/{$order->id}/inspection", [
                'diagnosis' => 'Mesin brebet',
                'call_fee' => 20000,
                'service_items' => [
                    ['item_name' => 'Ganti Busi', 'item_price' => 35000, 'quantity' => 1],
                ],
            ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'Inspeksi hanya dapat dilakukan saat status pesanan adalah inspeksi.',
            ]);
    }

    public function test_mitra_can_view_earnings_summary()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $token = $mitra->createToken('mitra_token')->plainTextToken;

        // Seeder sudah memiliki order yang selesai dan terbayar untuk mitra ini
        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/mitra/earnings');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Ringkasan pendapatan mitra berhasil dimuat.',
            ]);

        $data = $response->json('data');
        $this->assertArrayHasKey('transaction_count', $data);
        $this->assertArrayHasKey('total_earnings', $data);
        $this->assertArrayHasKey('recent_transactions', $data);
        $this->assertGreaterThanOrEqual(1, $data['transaction_count']);
        $this->assertGreaterThan(0, $data['total_earnings']);
        $this->assertArrayHasKey('service_request_id', $data['recent_transactions'][0]);
        $this->assertArrayHasKey('customer_name', $data['recent_transactions'][0]);
        $this->assertArrayHasKey('vehicle_label', $data['recent_transactions'][0]);
    }

    public function test_non_mitra_cannot_view_earnings()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $token = $user->createToken('user_token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/mitra/earnings');

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Akses ditolak. Endpoint ini hanya untuk mitra.',
            ]);
    }

    public function test_mitra_declined_order_is_hidden_from_same_mitra_but_visible_to_other_mitra()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $mitra1 = User::where('email', 'mitra@mogokin.id')->first();
        $mitra2 = User::where('email', 'mitra2@mogokin.id')->first();
        $mitra2->latestVerification->update(['verification_status' => 'approved']);

        $token1 = $mitra1->createToken('mitra1_token')->plainTextToken;
        $token2 = $mitra2->createToken('mitra2_token')->plainTextToken;

        $order = $this->createEmergencyOrder($user, [
            'service_code' => 'MGN-20261124-9001',
            'pickup_latitude' => -6.990200,
            'pickup_longitude' => 110.422800,
        ]);

        // Mitra 1 menolak order
        $this->withHeader('Authorization', 'Bearer ' . $token1)
            ->postJson("/api/mitra/orders/{$order->id}/decline", ['reason' => 'Sedang penuh'])
            ->assertStatus(200);

        // Tidak muncul lagi di radar Mitra 1
        $nearby1 = $this->withHeader('Authorization', 'Bearer ' . $token1)
            ->getJson('/api/mitra/orders/nearby?latitude=-6.990200&longitude=110.422800&radius=15')
            ->assertStatus(200)
            ->json('data');
        $this->assertFalse(collect($nearby1)->contains('id', $order->id));

        // Reset guard & cek Mitra 2 masih bisa melihat order tersebut
        $this->app['auth']->forgetGuards();
        $nearby2 = $this->withHeader('Authorization', 'Bearer ' . $token2)
            ->getJson('/api/mitra/orders/nearby?latitude=-6.990200&longitude=110.422800&radius=15')
            ->assertStatus(200)
            ->json('data');
        $this->assertTrue(collect($nearby2)->contains('id', $order->id));
    }

    public function test_mitra_nearby_ignores_stale_orders_older_than_60_minutes()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $token = $mitra->createToken('mitra_token')->plainTextToken;

        $staleOrder = $this->createEmergencyOrder($user, [
            'service_code' => 'MGN-20261124-9002',
            'pickup_latitude' => -6.990200,
            'pickup_longitude' => 110.422800,
        ]);
        ServiceStatusLog::where('service_request_id', $staleOrder->id)
            ->update(['status_at' => now()->subMinutes(90)]);

        $freshOrder = $this->createEmergencyOrder($user, [
            'service_code' => 'MGN-20261124-9003',
            'pickup_latitude' => -6.990200,
            'pickup_longitude' => 110.422800,
        ]);

        $nearby = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/mitra/orders/nearby?latitude=-6.990200&longitude=110.422800&radius=15')
            ->assertStatus(200)
            ->json('data');

        $this->assertFalse(collect($nearby)->contains('id', $staleOrder->id));
        $this->assertTrue(collect($nearby)->contains('id', $freshOrder->id));
    }

    public function test_mitra_can_upload_inspection_photo_up_to_5mb_and_non_image_is_rejected()
    {
        Storage::fake('public');

        $user = User::where('email', 'user@mogokin.id')->first();
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $token = $mitra->createToken('mitra_token')->plainTextToken;

        $order = $this->createEmergencyOrder($user, [
            'service_code' => 'MGN-20261125-5001',
        ]);

        $this->withHeader('Authorization', 'Bearer ' . $token)->postJson("/api/mitra/orders/{$order->id}/accept")->assertStatus(200);
        $this->withHeader('Authorization', 'Bearer ' . $token)->patchJson("/api/mitra/orders/{$order->id}/status", ['status' => 'menuju_lokasi'])->assertStatus(200);
        $this->withHeader('Authorization', 'Bearer ' . $token)->patchJson("/api/mitra/orders/{$order->id}/status", ['status' => 'tiba'])->assertStatus(200);
        $this->withHeader('Authorization', 'Bearer ' . $token)->patchJson("/api/mitra/orders/{$order->id}/status", ['status' => 'inspeksi'])->assertStatus(200);

        // File non-gambar ditolak 422
        $invalidFile = UploadedFile::fake()->create('payload.html', 50, 'text/html');
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->post("/api/mitra/orders/{$order->id}/inspection", [
                'diagnosis' => 'Cek busi',
                'call_fee' => 5000,
                'inspection_photo' => $invalidFile,
                'service_items' => [
                    ['item_name' => 'Busi NGK', 'item_price' => 25000, 'quantity' => 1],
                ],
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['inspection_photo']);

        // File > 5MB (5500 KB) ditolak 422
        $tooBig = UploadedFile::fake()->create('besar.jpg', 5500, 'image/jpeg');
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->post("/api/mitra/orders/{$order->id}/inspection", [
                'diagnosis' => 'Cek busi',
                'call_fee' => 5000,
                'inspection_photo' => $tooBig,
                'service_items' => [
                    ['item_name' => 'Busi NGK', 'item_price' => 25000, 'quantity' => 1],
                ],
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['inspection_photo']);

        // Foto 3 MB (3072 KB, di atas batas lama 2 MB) diterima sukses dan disimpan dengan ekstensi MIME aman
        $photo3Mb = UploadedFile::fake()->create('kamera_hp.jpg', 3072, 'image/jpeg');
        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->post("/api/mitra/orders/{$order->id}/inspection", [
                'diagnosis' => 'Kabel busi putus',
                'call_fee' => 5000,
                'inspection_photo' => $photo3Mb,
                'service_items' => [
                    ['item_name' => 'Kabel Busi', 'item_price' => 30000, 'quantity' => 1],
                ],
            ], ['Accept' => 'application/json']);

        $response->assertStatus(200);
        $storedPath = $response->json('data.inspection_photo');
        $this->assertNotEmpty($storedPath);
        $this->assertStringStartsWith('inspection_photos/', $storedPath);
        $this->assertMatchesRegularExpression('/\.jpe?g$/', $storedPath);
        Storage::disk('public')->assertExists($storedPath);

        // Pastikan entrypoint Docker mengatur kepemilikan /var/lib/nginx/tmp ke www-data
        $entrypoint = file_get_contents(base_path('docker/entrypoint.sh'));
        $this->assertStringContainsString('/var/lib/nginx/tmp/client_body', $entrypoint);
        $this->assertStringContainsString('chown -R www-data:www-data /var/lib/nginx', $entrypoint);
    }
}
