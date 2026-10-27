<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminOverviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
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

        $response = $this->actingAs($admin, 'web')->get('/admin/overview');

        $response->assertStatus(200);

        // Verifikasi 6 Kartu Metrik
        $response->assertSee('Montir Siaga');
        $response->assertSee('Montir Terdaftar');
        $response->assertSee('Montir Menunggu Acc');
        $response->assertSee('Order (Hari Ini)');
        $response->assertSee('Volume (Hari Ini)');
        $response->assertSee('Komisi Platform 10%');

        // Nilai metrik dari seeder
        // Montir Siaga online = 2 (Budi Santoso & Agus Setiawan)
        $response->assertSee('2');

        $expectedMontirTerdaftar = User::where('role', 'mitra')->count();
        $expectedMontirMenungguAcc = User::where('role', 'mitra')
            ->whereHas('verifications', fn($q) => $q->where('verification_status', 'pending'))
            ->count();

        $this->assertEquals(5, $expectedMontirTerdaftar);
        $this->assertEquals(2, $expectedMontirMenungguAcc);

        $response->assertSee((string) $expectedMontirTerdaftar);
        $response->assertSee((string) $expectedMontirMenungguAcc);

        // Volume Transaksi Paid Hari ini = Rp 320.000 (Order 1: 40rb + Order 2: 280rb)
        $response->assertSee('320.000');
        // Fee Platform 10% = Rp 32.000 (Order 1: 4rb + Order 2: 28rb)
        $response->assertSee('32.000');
    }

    public function test_period_filter_works_on_overview()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();

        // Uji filter periode 7 hari
        $weekResponse = $this->actingAs($admin, 'web')->get('/admin/overview?period=week');
        $weekResponse->assertStatus(200);
        $weekResponse->assertSee('Order (7 Hari Terakhir)');

        // Uji filter periode bulan ini
        $monthResponse = $this->actingAs($admin, 'web')->get('/admin/overview?period=month');
        $monthResponse->assertStatus(200);
        $monthResponse->assertSee('Order (Bulan Ini)');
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
            ]);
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
}
