<?php

namespace Tests\Feature;

use App\Models\ServiceStatusLog;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_non_admin_cannot_access_notification_index()
    {
        $mitra = User::where('email', 'mitra@mogokin.id')->first();

        $response = $this->actingAs($mitra, 'web')->get('/admin/notifikasi');

        $response->assertStatus(403);
    }

    public function test_admin_sees_notification_summary_and_history()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();

        $response = $this->actingAs($admin, 'web')->get('/admin/notifikasi');

        $response->assertStatus(200);
        $response->assertSee('Pusat Notifikasi', false);
        $response->assertSee('Rekap Notifikasi', false);

        // Ada riwayat dari seeder, jadi tabel tidak kosong.
        $this->assertGreaterThan(0, ServiceStatusLog::count());
    }
}
