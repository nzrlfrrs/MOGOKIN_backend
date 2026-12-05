<?php

namespace Tests\Feature;

use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Verification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminOverviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setTime(12, 0));
        $this->seed(DatabaseSeeder::class);
    }

    public function test_non_admin_cannot_access_overview()
    {
        $user = User::where('email', 'user@mogokin.id')->first();

        $response = $this->actingAs($user, 'web')->get('/admin/overview');

        $response->assertStatus(403);
    }

    public function test_admin_can_view_overview_with_matching_metric_values()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();

        $expectedMontirTerdaftar = User::where('role', 'mitra')->count();
        $expectedMontirMenungguAcc = Verification::where('verification_status', 'pending')->count();
        $expectedMontirAktif = User::where('role', 'mitra')
            ->where('is_active', true)
            ->where('is_online', true)
            ->whereHas('latestVerification', fn ($query) => $query->where('verification_status', 'approved'))
            ->count();

        $this->assertEquals(5, $expectedMontirTerdaftar);
        $this->assertEquals(2, $expectedMontirMenungguAcc);

        $response = $this->actingAs($admin, 'web')->get('/admin/overview');

        $response->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Overview')
                ->where('montirAktifCount', $expectedMontirAktif)
                ->where('montirTerdaftarCount', $expectedMontirTerdaftar)
                ->where('montirMenungguAccCount', $expectedMontirMenungguAcc)
                ->where('volumeTransaksi', 320000)
                ->where('feePlatform', 32000)
                ->where('period', 'today')
                ->where('periodLabel', 'Hari Ini')
                ->where('pendingVerificationsCount', $expectedMontirMenungguAcc)
                ->has('montirList')
                ->has('activeOrders')
            );
    }

    public function test_pending_verification_metric_counts_each_application(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();
        $pendingVerification = Verification::where('verification_status', 'pending')
            ->firstOrFail();
        $duplicateVerification = $pendingVerification->replicate();
        $duplicateVerification->id_card_number = '9999999999999999';
        while (
            Verification::where('id_card_number', $duplicateVerification->id_card_number)
                ->exists()
        ) {
            $duplicateVerification->id_card_number = (string) ((int) $duplicateVerification->id_card_number - 1);
        }
        $duplicateVerification->save();
        $expectedPendingApplications = Verification::where(
            'verification_status',
            'pending'
        )->count();

        $response = $this->actingAs($admin, 'web')->get('/admin/overview');

        $response->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->where('montirMenungguAccCount', $expectedPendingApplications)
                ->where('pendingVerificationsCount', $expectedPendingApplications)
            );
    }

    public function test_period_filter_works_on_overview()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();

        // Uji filter periode 7 hari
        $weekResponse = $this->actingAs($admin, 'web')->get('/admin/overview?period=week');
        $weekResponse->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Overview')
                ->where('period', 'week')
                ->where('periodLabel', '7 Hari Terakhir')
            );

        // Uji filter periode bulan ini
        $monthResponse = $this->actingAs($admin, 'web')->get('/admin/overview?period=month');
        $monthResponse->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Overview')
                ->where('period', 'month')
                ->where('periodLabel', 'Bulan Ini')
            );
    }

    public function test_web_montir_sebaran_polling_endpoint_returns_json()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();

        $response = $this->actingAs($admin, 'web')->getJson('/admin/montir-sebaran');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ])
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'name', 'workshop_name', 'latitude', 'longitude', 'is_online'],
                ],
                'active_orders',
                'updated_at',
            ]);

        $activeOrders = $response->json('active_orders');
        $this->assertIsArray($activeOrders);
        $this->assertNotEmpty($activeOrders);
        foreach ($activeOrders as $order) {
            $this->assertArrayHasKey('service_code', $order);
            $this->assertArrayHasKey('rider_name', $order);
            $this->assertArrayHasKey('problem_label', $order);
            $this->assertArrayHasKey('status_label', $order);
            $this->assertArrayHasKey('detail_url', $order);
            $this->assertNotContains($order['status'], ['selesai', 'dibatalkan']);
        }
    }

    public function test_api_montir_sebaran_endpoint_requires_admin_token()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();
        $token = $admin->createToken('admin_token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/admin/montir-sebaran');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);
    }

    public function test_seeder_can_be_run_twice_without_duplicating_data()
    {
        // Hitung jumlah record awal setelah setUp seed pertama
        $initialUserCount = User::count();
        $initialVerificationCount = \App\Models\Verification::count();
        $initialServiceRequestCount = \App\Models\ServiceRequest::count();
        $initialPaymentCount = \App\Models\Payment::count();
        $initialReviewCount = \App\Models\Review::count();

        // Jalankan seeder kedua kali
        $this->seed(DatabaseSeeder::class);

        // Pastikan jumlah record tetap sama (idempoten)
        $this->assertEquals($initialUserCount, User::count(), 'User count should not increase on repeated seed.');
        $this->assertEquals($initialVerificationCount, \App\Models\Verification::count(), 'Verification count should not increase on repeated seed.');
        $this->assertEquals($initialServiceRequestCount, \App\Models\ServiceRequest::count(), 'ServiceRequest count should not increase on repeated seed.');
        $this->assertEquals($initialPaymentCount, \App\Models\Payment::count(), 'Payment count should not increase on repeated seed.');
        $this->assertEquals($initialReviewCount, \App\Models\Review::count(), 'Review count should not increase on repeated seed.');
    }

    public function test_montir_sebaran_only_includes_approved_mitras(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();
        $approvedMitra = User::where('email', 'mitra@mogokin.id')->firstOrFail();
        $pendingMitra = User::where('email', 'mitra2@mogokin.id')->firstOrFail();

        $pendingMitra->update([
            'latitude' => -6.9950,
            'longitude' => 110.4250,
        ]);

        $response = $this->actingAs($admin, 'web')->getJson('/admin/montir-sebaran');
        $response->assertStatus(200);

        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertContains($approvedMitra->id, $ids);
        $this->assertNotContains($pendingMitra->id, $ids);
    }

    public function test_montir_sebaran_includes_orders_waiting_for_payment(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();
        $order = ServiceRequest::whereNotNull('pickup_latitude')
            ->whereNotNull('pickup_longitude')
            ->whereHas('activeStatusLog')
            ->firstOrFail();

        $order->activeStatusLog()->update(['is_active' => false]);
        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'menunggu_pembayaran',
            'is_active' => true,
            'status_at' => now(),
        ]);

        $response = $this->actingAs($admin, 'web')->getJson('/admin/montir-sebaran');

        $response->assertStatus(200);
        $matchingOrder = collect($response->json('active_orders'))
            ->firstWhere('id', $order->id);
        $this->assertNotNull($matchingOrder);
        $this->assertSame('menunggu_pembayaran', $matchingOrder['status']);
        $this->assertSame('Menunggu Pembayaran', $matchingOrder['status_label']);
    }

    public function test_montir_sebaran_reports_distinct_operational_states_by_active_order(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();
        $user = User::where('email', 'user@mogokin.id')->firstOrFail();
        $mitra = User::where('email', 'mitra@mogokin.id')->firstOrFail();
        $vehicle = $user->vehicles()->firstOrFail();

        // Bersihkan order aktif lama milik mitra agar status awalnya bersih
        ServiceStatusLog::whereHas('serviceRequest', fn ($q) => $q->where('mitra_id', $mitra->id))
            ->where('is_active', true)
            ->update(['is_active' => false]);

        $mitra->update(['is_online' => true]);
        $idleRow = collect($this->actingAs($admin, 'web')->getJson('/admin/montir-sebaran')->json('data'))
            ->firstWhere('id', $mitra->id);
        $this->assertSame('online_idle', $idleRow['operational_state']);
        $this->assertNull($idleRow['active_order']);

        $mitra->update(['is_online' => false]);
        $offRow = collect($this->actingAs($admin, 'web')->getJson('/admin/montir-sebaran')->json('data'))
            ->firstWhere('id', $mitra->id);
        $this->assertSame('offline', $offRow['operational_state']);

        $order = ServiceRequest::create([
            'service_code' => 'MGN-20261206-0155',
            'user_id' => $user->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'problem_description' => 'Tes warna pin peta',
            'pickup_address' => 'Simpang Lima',
            'pickup_latitude' => -6.9902,
            'pickup_longitude' => 110.4228,
            'call_fee' => 10000,
            'service_fee' => 0,
            'total_amount' => 10000,
        ]);

        foreach ([
            ['menuju_lokasi', 'en_route'],
            ['inspeksi', 'inspecting'],
            ['menunggu_pembayaran', 'waiting_payment'],
        ] as [$status, $expectedState]) {
            ServiceStatusLog::where('service_request_id', $order->id)->update(['is_active' => false]);
            ServiceStatusLog::create([
                'service_request_id' => $order->id,
                'status' => $status,
                'is_active' => true,
                'status_at' => now(),
            ]);

            $row = collect($this->actingAs($admin, 'web')->getJson('/admin/montir-sebaran')->json('data'))
                ->firstWhere('id', $mitra->id);
            $this->assertSame($expectedState, $row['operational_state']);
            $this->assertSame('MGN-20261206-0155', $row['active_order']['service_code']);
        }
    }
}
