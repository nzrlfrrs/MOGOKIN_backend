<?php

namespace Tests\Feature;

use App\Models\AdminActivityLog;
use App\Models\MitraCommissionInvoice;
use App\Models\Payment;
use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Verification;
use App\Services\CommissionBillingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuditV141BugfixesTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_admin_css_defines_commission_and_audit_utility_classes(): void
    {
        $css = file_get_contents(resource_path('css/admin.css'));
        $this->assertNotFalse($css);

        foreach (['.btn-primary', '.form-label', '.section-title', '.summary-pill', '.alert-warning'] as $selector) {
            $this->assertStringContainsString($selector, $css);
        }
    }

    public function test_overview_montir_sebaran_uses_wib_and_activity_log_filters_by_wib_date(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        // 2026-11-26 18:30:00 UTC === 2026-11-27 01:30:00 WIB
        $utcInstant = Carbon::create(2026, 11, 26, 18, 30, 0, 'UTC');
        Carbon::setTestNow($utcInstant);

        $this->actingAs($admin, 'web')
            ->getJson('/admin/montir-sebaran')
            ->assertOk()
            ->assertJsonPath('updated_at', '01:30:00');

        AdminActivityLog::create([
            'admin_id' => $admin->id,
            'action' => 'user.activated',
            'target_type' => 'user',
            'target_id' => $admin->id,
            'target_label' => 'Target WIB Midnight',
            'created_at' => $utcInstant,
        ]);

        // Pada WIB tanggal 2026-11-27 harus menangkap log jam 18:30 UTC (01:30 WIB)
        $this->actingAs($admin, 'web')
            ->get('/admin/aktivitas?date_from=2026-11-27&date_to=2026-11-27')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/ActivityLogs/Index')
                ->has('logs.data', 1)
                ->where('logs.data.0.target_label', 'Target WIB Midnight')
            );

        // Pada WIB tanggal 2026-11-26 TIDAK boleh menangkap log 01:30 WIB tanggal 27
        $this->actingAs($admin, 'web')
            ->get('/admin/aktivitas?date_from=2026-11-26&date_to=2026-11-26')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/ActivityLogs/Index')
                ->has('logs.data', 0)
            );
    }

    public function test_transaction_filter_supports_pending_confirmation(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $customer = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $mitra = User::factory()->create(['role' => 'mitra', 'is_active' => true, 'workshop_name' => 'Bengkel Konfirmasi']);
        $vehicle = Vehicle::create([
            'user_id' => $customer->id,
            'name' => 'Vario 160',
            'plate' => 'H 4421 AA',
            'color' => 'Putih',
            'is_primary' => true,
        ]);

        $order = ServiceRequest::create([
            'service_code' => 'MGN-CONF-0001',
            'user_id' => $customer->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'pickup_address' => 'Simpang Lima',
            'pickup_latitude' => -6.99,
            'pickup_longitude' => 110.42,
            'call_fee' => 10000,
            'service_fee' => 40000,
            'total_amount' => 50000,
        ]);

        Payment::create([
            'service_request_id' => $order->id,
            'payment_method' => 'transfer_bank',
            'payment_status' => 'pending_confirmation',
            'amount' => 50000,
            'platform_fee' => 5000,
            'mitra_earnings' => 45000,
        ]);

        $this->actingAs($admin, 'web')
            ->get('/admin/transaksi?status=pending_confirmation')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Transactions/Index')
                ->where('filters.status', 'pending_confirmation')
                ->has('payments.data', 1)
                ->where('payments.data.0.payment_status', 'pending_confirmation')
            );
    }

    public function test_commission_proof_url_is_relative_and_admin_actions_record_audit_trail(): void
    {
        Storage::fake('local');

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $mitra = User::factory()->create([
            'role' => 'mitra',
            'workshop_name' => 'Bengkel Audit Komisi',
            'is_active' => false,
            'suspend_reason' => MitraCommissionInvoice::OVERDUE_SUSPEND_REASON,
        ]);

        Storage::disk('local')->put('commission_proofs/proof_1.png', 'fake-image');

        $invoice = MitraCommissionInvoice::create([
            'mitra_id' => $mitra->id,
            'period_month' => '2026-10',
            'total_orders' => 2,
            'total_revenue' => 100000,
            'commission_amount' => 10000,
            'due_date' => '2026-11-05',
            'status' => MitraCommissionInvoice::STATUS_PENDING_REVIEW,
            'payment_proof' => 'commission_proofs/proof_1.png',
        ]);

        $this->actingAs($admin, 'web')
            ->get(route('admin.komisi.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Commissions/Index')
                ->where('invoices.data.0.proof_url', "/admin/komisi/{$invoice->id}/proof")
            );

        $this->actingAs($admin, 'web')
            ->post(route('admin.komisi.generate'), ['period_month' => '2026-10'])
            ->assertRedirect(route('admin.komisi.index'));

        $this->actingAs($admin, 'web')
            ->post(route('admin.komisi.reject', $invoice->id), [
                'rejection_note' => 'Bukti setor kurang jelas',
            ])
            ->assertRedirect(route('admin.komisi.index'));

        $this->actingAs($admin, 'web')
            ->post(route('admin.komisi.approve', $invoice->id))
            ->assertRedirect(route('admin.komisi.index'));

        $actions = AdminActivityLog::pluck('action')->all();
        $this->assertContains('commission.generated', $actions);
        $this->assertContains('commission.rejected', $actions);
        $this->assertContains('commission.approved', $actions);
    }

    public function test_overdue_locked_mitra_login_otp_and_profile_expose_lock_flags(): void
    {
        $mitraLocked = User::factory()->create([
            'email' => 'locked.mitra@mogokin.id',
            'password' => Hash::make('secret123'),
            'role' => 'mitra',
            'is_active' => false,
            'suspend_reason' => MitraCommissionInvoice::OVERDUE_SUSPEND_REASON,
        ]);

        $loginResp = $this->postJson('/api/login', [
            'email' => 'locked.mitra@mogokin.id',
            'password' => 'secret123',
        ]);

        $loginResp->assertOk()
            ->assertJsonPath('data.user.is_active', false)
            ->assertJsonPath('data.user.is_commission_overdue_locked', true)
            ->assertJsonPath('data.user.suspend_reason', MitraCommissionInvoice::OVERDUE_SUSPEND_REASON);

        $token = $loginResp->json('data.token');

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.is_commission_overdue_locked', true)
            ->assertJsonPath('data.suspend_reason', MitraCommissionInvoice::OVERDUE_SUSPEND_REASON);

        // OTP login juga menyertakan flag lock komisi
        Cache::put('otp_locked.mitra@mogokin.id', ['code' => '654321', 'attempts' => 0], now()->addMinutes(5));
        $this->postJson('/api/otp/verify', [
            'email' => 'LOCKED.MITRA@MOGOKIN.ID',
            'code' => '654321',
        ])
            ->assertOk()
            ->assertJsonPath('data.user.is_commission_overdue_locked', true)
            ->assertJsonPath('data.user.suspend_reason', MitraCommissionInvoice::OVERDUE_SUSPEND_REASON);

        // Mitra yang dinonaktifkan manual tetap ditolak 403
        User::factory()->create([
            'email' => 'banned.mitra@mogokin.id',
            'password' => Hash::make('secret123'),
            'role' => 'mitra',
            'is_active' => false,
            'suspend_reason' => 'Pelanggaran kebijakan',
        ]);

        $this->postJson('/api/login', [
            'email' => 'banned.mitra@mogokin.id',
            'password' => 'secret123',
        ])->assertForbidden();
    }

    public function test_auth_handles_mixed_case_emails_for_register_login_otp_and_password_reset(): void
    {
        $registerResp = $this->postJson('/api/register', [
            'name' => 'Case Rider',
            'email' => 'Case.Rider@Mogokin.ID',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'user',
        ]);

        $registerResp->assertCreated()
            ->assertJsonPath('data.user.email', 'case.rider@mogokin.id');

        $this->postJson('/api/login', [
            'email' => 'CASE.RIDER@MOGOKIN.ID',
            'password' => 'password123',
        ])->assertOk();

        // Request & verify OTP dengan variasi huruf kapital
        $this->postJson('/api/otp/request', [
            'email' => 'Case.Rider@MOGOKIN.id',
        ])->assertOk();

        $cached = Cache::get('otp_case.rider@mogokin.id');
        $this->assertNotNull($cached);

        $this->postJson('/api/otp/verify', [
            'email' => 'CASE.RIDER@mogokin.id',
            'code' => $cached['code'],
        ])->assertOk();

        // Forgot & reset password dengan akun lama yang email-nya mixed-case di DB
        $legacyUser = User::factory()->create([
            'email' => 'Legacy.Mixed@Mogokin.ID',
            'password' => Hash::make('oldpass123'),
            'role' => 'user',
            'is_active' => true,
        ]);

        $this->postJson('/api/auth/forgot-password', [
            'email' => 'legacy.mixed@mogokin.id',
        ])->assertOk();

        $resetRow = DB::table('password_reset_tokens')
            ->where('email', 'legacy.mixed@mogokin.id')
            ->where('purpose', 'reset_password')
            ->first();
        $this->assertNotNull($resetRow);

        $this->postJson('/api/auth/reset-password', [
            'email' => 'LEGACY.MIXED@MOGOKIN.ID',
            'otp' => $resetRow->token,
            'password' => 'newpass1234',
            'password_confirmation' => 'newpass1234',
        ])->assertOk();

        $legacyUser->refresh();
        $this->assertTrue(Hash::check('newpass1234', $legacyUser->password));
    }

    public function test_vehicle_photo_rejects_arbitrary_string_and_guards_file_deletion(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('profiles/victim.jpg', 'sensitive-avatar');

        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);
        Sanctum::actingAs($user);

        // Kirim string path bebas saat store -> harus ditolak 422
        $this->postJson('/api/vehicles', [
            'name' => 'Honda Beat',
            'plate' => 'H 7788 XY',
            'color' => 'Hitam',
            'photo' => 'profiles/victim.jpg',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['photo']);

        $vehicle = Vehicle::create([
            'user_id' => $user->id,
            'name' => 'Honda Beat',
            'plate' => 'H 7788 XY',
            'color' => 'Hitam',
            'photo' => 'profiles/victim.jpg',
            'is_primary' => true,
        ]);

        // Kirim string path bebas saat update -> harus ditolak 422
        $this->putJson("/api/vehicles/{$vehicle->id}", [
            'photo' => '../.env',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['photo']);

        // Hapus kendaraan tidak boleh menghapus file di luar folder vehicles/
        $this->deleteJson("/api/vehicles/{$vehicle->id}")->assertOk();
        Storage::disk('public')->assertExists('profiles/victim.jpg');

        // Unggah file valid tetap bekerja dan file vehicles/ lama tetap dihapus saat delete
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $created = $this->postJson('/api/vehicles', [
            'name' => 'Yamaha NMAX',
            'plate' => 'H 8899 ZZ',
            'photo' => UploadedFile::fake()->createWithContent('nmax.png', $pngBytes),
        ])->assertCreated();

        $storedPath = $created->json('data.photo');
        $this->assertStringStartsWith('vehicles/', $storedPath);
        Storage::disk('public')->assertExists($storedPath);

        $this->deleteJson('/api/vehicles/' . $created->json('data.id'))->assertOk();
        Storage::disk('public')->assertMissing($storedPath);
    }

    public function test_commission_billing_handles_day_31_safely_and_prevents_premature_unlock(): void
    {
        // Tanggal 31 Maret -> tanpa '!', createFromFormat('Y-m', '2026-02') meluap ke Maret
        Carbon::setTestNow(Carbon::create(2026, 3, 31, 10, 0, 0, 'Asia/Jakarta'));

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $customer = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $mitra = User::factory()->create([
            'role' => 'mitra',
            'is_active' => false,
            'is_online' => false,
            'suspend_reason' => MitraCommissionInvoice::OVERDUE_SUSPEND_REASON,
        ]);
        $vehicle = Vehicle::create([
            'user_id' => $customer->id,
            'name' => 'Scoopy',
            'plate' => 'H 5566 BB',
            'is_primary' => true,
        ]);

        $order = ServiceRequest::create([
            'service_code' => 'MGN-FEB-0001',
            'user_id' => $customer->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'aki_mati',
            'pickup_address' => 'Tembalang',
            'pickup_latitude' => -7.05,
            'pickup_longitude' => 110.44,
            'call_fee' => 10000,
            'service_fee' => 90000,
            'total_amount' => 100000,
        ]);

        Payment::create([
            'service_request_id' => $order->id,
            'payment_method' => 'qris',
            'payment_status' => 'paid',
            'amount' => 100000,
            'platform_fee' => 10000,
            'mitra_earnings' => 90000,
            'paid_at' => Carbon::create(2026, 2, 15, 10, 0, 0, 'Asia/Jakarta')->utc(),
        ]);

        $service = app(CommissionBillingService::class);
        $this->assertSame(1, $service->generateForMonth('2026-02'));

        $febInvoice = MitraCommissionInvoice::where('mitra_id', $mitra->id)
            ->where('period_month', '2026-02')
            ->firstOrFail();

        $this->assertSame('Februari 2026', $febInvoice->periodLabel());
        $this->assertSame('2026-03-05', $febInvoice->due_date->format('Y-m-d'));

        // Buat tagihan kedua yang juga jatuh tempo (status pending_review)
        $janInvoice = MitraCommissionInvoice::create([
            'mitra_id' => $mitra->id,
            'period_month' => '2026-01',
            'total_orders' => 1,
            'total_revenue' => 50000,
            'commission_amount' => 5000,
            'due_date' => '2026-02-05',
            'status' => MitraCommissionInvoice::STATUS_PENDING_REVIEW,
        ]);

        $febInvoice->update(['status' => MitraCommissionInvoice::STATUS_OVERDUE]);

        // Setujui tagihan Februari: tagihan Januari masih pending_review & lewat jatuh tempo -> mitra BELUM boleh aktif
        $service->approvePayment($febInvoice, $admin->id);
        $mitra->refresh();
        $this->assertFalse($mitra->is_active);
        $this->assertTrue(CommissionBillingService::hasOverdueInvoice($mitra));

        // Setelah tagihan Januari juga disetujui -> akun baru aktif kembali
        $service->approvePayment($janInvoice, $admin->id);
        $mitra->refresh();
        $this->assertTrue($mitra->is_active);
        $this->assertNull($mitra->suspend_reason);
    }

    public function test_service_request_show_exposes_mitra_bank_account_fields(): void
    {
        $customer = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $mitra = User::factory()->create([
            'role' => 'mitra',
            'is_active' => true,
            'workshop_name' => 'Bengkel Rekening Jelas',
            'bank_name' => 'BCA',
            'bank_account_number' => '1234567890',
            'bank_account_holder' => 'Budi Santoso',
        ]);
        $vehicle = Vehicle::create([
            'user_id' => $customer->id,
            'name' => 'Beat Street',
            'plate' => 'H 9090 CC',
            'is_primary' => true,
        ]);

        $order = ServiceRequest::create([
            'service_code' => 'MGN-BANK-0001',
            'user_id' => $customer->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'pickup_address' => 'Jl. Pandanaran',
            'pickup_latitude' => -6.99,
            'pickup_longitude' => 110.42,
            'call_fee' => 10000,
            'service_fee' => 30000,
            'total_amount' => 40000,
        ]);

        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'menunggu_pembayaran',
            'is_active' => true,
            'status_at' => now(),
        ]);

        Sanctum::actingAs($customer);

        $this->getJson("/api/service-requests/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.mitra.bank_name', 'BCA')
            ->assertJsonPath('data.mitra.bank_account_number', '1234567890')
            ->assertJsonPath('data.mitra.bank_account_holder', 'Budi Santoso');
    }

    public function test_mitra_decline_requires_verified_active_mitra_and_respects_preferred_window(): void
    {
        $customer = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $vehicle = Vehicle::create([
            'user_id' => $customer->id,
            'name' => 'Supra X',
            'plate' => 'H 3210 DD',
            'is_primary' => true,
        ]);

        $preferredMitra = User::factory()->create([
            'role' => 'mitra',
            'is_active' => true,
            'is_online' => true,
            'workshop_name' => 'Bengkel Prioritas',
        ]);
        Verification::create([
            'user_id' => $preferredMitra->id,
            'id_card_number' => '3374011111111111',
            'id_card_photo' => 'verifications/ktp1.jpg',
            'workshop_photo' => 'verifications/ws1.jpg',
            'verification_status' => 'approved',
        ]);

        $otherVerifiedMitra = User::factory()->create([
            'role' => 'mitra',
            'is_active' => true,
            'is_online' => true,
            'workshop_name' => 'Bengkel Lain',
        ]);
        Verification::create([
            'user_id' => $otherVerifiedMitra->id,
            'id_card_number' => '3374012222222222',
            'id_card_photo' => 'verifications/ktp2.jpg',
            'workshop_photo' => 'verifications/ws2.jpg',
            'verification_status' => 'approved',
        ]);

        $unverifiedMitra = User::factory()->create([
            'role' => 'mitra',
            'is_active' => true,
            'is_online' => false,
            'workshop_name' => 'Bengkel Belum Verif',
        ]);

        $order = ServiceRequest::create([
            'service_code' => 'MGN-DECL-0001',
            'user_id' => $customer->id,
            'mitra_id' => null,
            'preferred_mitra_id' => $preferredMitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'mesin_mogok',
            'pickup_address' => 'Simpang Lima',
            'pickup_latitude' => -6.99,
            'pickup_longitude' => 110.42,
            'call_fee' => 0,
            'service_fee' => 0,
            'total_amount' => 0,
        ]);

        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'mencari_montir',
            'is_active' => true,
            'status_at' => now(),
        ]);

        // Mitra belum terverifikasi -> 403
        Sanctum::actingAs($unverifiedMitra);
        $this->postJson("/api/mitra/orders/{$order->id}/decline", ['reason' => 'Sibuk'])
            ->assertForbidden();

        // Mitra terverifikasi lain saat jendela eksklusif preferred_mitra masih aktif -> 403
        Sanctum::actingAs($otherVerifiedMitra);
        $this->postJson("/api/mitra/orders/{$order->id}/decline", ['reason' => 'Jauh'])
            ->assertForbidden();

        // Preferred mitra sendiri boleh decline
        Sanctum::actingAs($preferredMitra);
        $this->postJson("/api/mitra/orders/{$order->id}/decline", ['reason' => 'Penuh'])
            ->assertOk();
    }

    public function test_additional_v142_guards_fcm_orphan_photo_and_verification_suspend(): void
    {
        Storage::fake('public');

        // 1. Overdue-locked mitra tetap boleh update FCM token & is_overdue_locked tetap true saat pending_review lewat jatuh tempo
        $lockedMitra = User::factory()->create([
            'role' => 'mitra',
            'is_active' => false,
            'suspend_reason' => MitraCommissionInvoice::OVERDUE_SUSPEND_REASON,
        ]);
        MitraCommissionInvoice::create([
            'mitra_id' => $lockedMitra->id,
            'period_month' => '2026-01',
            'total_orders' => 1,
            'total_revenue' => 50000,
            'commission_amount' => 5000,
            'due_date' => now('Asia/Jakarta')->subDays(3)->format('Y-m-d'),
            'status' => MitraCommissionInvoice::STATUS_PENDING_REVIEW,
        ]);

        Sanctum::actingAs($lockedMitra);
        $this->patchJson('/api/fcm-token', ['fcm_token' => 'fcm-overdue-test'])
            ->assertOk();
        $this->getJson('/api/mitra/commissions')
            ->assertOk()
            ->assertJsonPath('data.is_overdue_locked', true)
            ->assertJsonPath('data.overdue_count', 1);

        // 2. Approve verifikasi tidak boleh otomatis mengaktifkan akun yang di-suspend
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $verification = Verification::create([
            'user_id' => $lockedMitra->id,
            'id_card_number' => '3374019999999999',
            'id_card_photo' => 'verifications/ktp_lock.jpg',
            'workshop_photo' => 'verifications/ws_lock.jpg',
            'verification_status' => 'pending',
        ]);
        $this->actingAs($admin, 'web')
            ->post(route('admin.bengkel.approve', $verification->id))
            ->assertRedirect(route('admin.bengkel.show', $verification->id));
        $lockedMitra->refresh();
        $this->assertFalse($lockedMitra->is_active);

        // 3. Orphan problem_photo dibersihkan ketika store order ditolak 409 (masih punya order aktif)
        $customer = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $vehicle = Vehicle::create([
            'user_id' => $customer->id,
            'name' => 'Vario 125',
            'plate' => 'H 1111 OR',
            'is_primary' => true,
        ]);
        $activeOrder = ServiceRequest::create([
            'service_code' => 'MGN-ORPH-0001',
            'user_id' => $customer->id,
            'mitra_id' => null,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'pickup_address' => 'Simpang Lima',
            'pickup_latitude' => -6.99,
            'pickup_longitude' => 110.42,
            'call_fee' => 0,
            'service_fee' => 0,
            'total_amount' => 0,
        ]);
        ServiceStatusLog::create([
            'service_request_id' => $activeOrder->id,
            'status' => 'diterima',
            'is_active' => true,
            'status_at' => now(),
        ]);

        Sanctum::actingAs($customer);
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $this->postJson('/api/service-requests', [
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'aki_mati',
            'pickup_address' => 'Tembalang',
            'pickup_latitude' => -7.05,
            'pickup_longitude' => 110.44,
            'problem_photo' => UploadedFile::fake()->createWithContent('orphan.png', $pngBytes),
        ])->assertStatus(409);

        $this->assertEmpty(Storage::disk('public')->files('problem_photos'));
    }
}
