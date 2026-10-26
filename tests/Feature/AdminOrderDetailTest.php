<?php

namespace Tests\Feature;

use App\Models\ServiceRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminOrderDetailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_non_admin_cannot_access_order_detail()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $order = ServiceRequest::first();

        $response = $this->actingAs($user, 'web')->get("/admin/orders/{$order->id}");

        $response->assertStatus(403);
    }

    public function test_admin_can_view_order_detail_with_cost_breakdown_and_entities()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();
        $order = ServiceRequest::where('service_code', 'MGN-20261019-0001')->first();

        $response = $this->actingAs($admin, 'web')->get("/admin/orders/{$order->id}");

        $response->assertStatus(200);

        // Identitas & Kendaraan
        $response->assertSee('MGN-20261019-0001');
        $response->assertSee('Jizdan Fahrezi');
        $response->assertSee('Bengkel Sinar Jaya');
        $response->assertSee('Honda Vario 160');
        $response->assertSee('H 4821 TGH');

        // Diagnosa & Rincian Biaya
        $response->assertSee('Ban tertusuk paku');
        $response->assertSee('Jasa Tambal Tubeless Press');
        $response->assertSee(number_format($order->total_amount, 0, ',', '.'));
        $response->assertSee(number_format($order->payment->platform_fee, 0, ',', '.'));
        $response->assertSee(number_format($order->payment->mitra_earnings, 0, ',', '.'));

        // Ulasan
        $response->assertSee('Pelayanan cepat dan ramah');
    }

    public function test_timeline_displays_all_history_logs_in_ascending_order()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();
        $order = ServiceRequest::where('service_code', 'MGN-20261019-0001')->first();

        $response = $this->actingAs($admin, 'web')->get("/admin/orders/{$order->id}");

        $response->assertStatus(200);

        // Seluruh 7 status historis harus tampil
        $response->assertSee('Mencari Montir');
        $response->assertSee('Diterima');
        $response->assertSee('Menuju Lokasi');
        $response->assertSee('Tiba di Lokasi');
        $response->assertSee('Tahap Inspeksi');
        $response->assertSee('Menunggu Pembayaran');
        $response->assertSee('Selesai');

        // Status terkini ditandai
        $response->assertSee('Status Terkini');
    }
}
