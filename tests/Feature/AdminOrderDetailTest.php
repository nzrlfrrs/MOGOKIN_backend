<?php

namespace Tests\Feature;

use App\Models\ServiceRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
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

        $response->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Orders/Show')
                ->where('order.service_code', 'MGN-20261019-0001')
                ->where('order.user.name', 'Jizdan Fahrezi')
                ->where('order.mitra.workshop_name', 'Bengkel Sinar Jaya')
                ->where('order.vehicle.name', 'Honda Vario 160')
                ->where('order.vehicle.plate', 'H 4821 TGH')
                ->where('order.problem_description', 'Ban belakang bocor kena paku di dekat simpang lima')
                ->where('order.diagnosis', 'Ban tertusuk paku ukuran 5cm, dilakukan tambal tubeless press silikon')
                ->where('order.total_amount', (int) $order->total_amount)
                ->where('order.payment.platform_fee', (int) $order->payment->platform_fee)
                ->where('order.payment.mitra_earnings', (int) $order->payment->mitra_earnings)
                ->where('order.review.comment', 'Pelayanan cepat dan ramah, montir datang tepat waktu!')
            );
    }

    public function test_timeline_displays_all_history_logs_in_ascending_order()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();
        $order = ServiceRequest::where('service_code', 'MGN-20261019-0001')->first();

        $response = $this->actingAs($admin, 'web')->get("/admin/orders/{$order->id}");

        $response->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Orders/Show')
                ->has('order.status_logs', 7)
                ->where('order.status_logs.0.status_label', 'Mencari Montir')
                ->where('order.status_logs.1.status_label', 'Diterima')
                ->where('order.status_logs.2.status_label', 'Menuju Lokasi')
                ->where('order.status_logs.3.status_label', 'Tiba di Lokasi')
                ->where('order.status_logs.4.status_label', 'Tahap Inspeksi')
                ->where('order.status_logs.5.status_label', 'Menunggu Pembayaran')
                ->where('order.status_logs.6.status_label', 'Selesai')
                ->where('order.status_logs.6.is_active', true)
            );
    }
}
