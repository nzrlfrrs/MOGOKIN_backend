<?php

namespace Tests\Feature;

use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\CallFeePricingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CallFeePricingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        ServiceStatusLog::whereHas('serviceRequest', fn ($q) => $q->whereNotNull('mitra_id'))
            ->where('is_active', true)
            ->whereIn('status', ['diterima', 'menuju_lokasi', 'tiba', 'inspeksi', 'menunggu_pembayaran'])
            ->update(['status' => 'selesai']);
    }

    public function test_distance_call_fee_formula_boundaries_flat_24h(): void
    {
        $cfg = CallFeePricingService::defaultConfig();

        $this->assertSame(10000.0, CallFeePricingService::calculateForDistance(0.5, $cfg)['call_fee']);
        $this->assertSame(10000.0, CallFeePricingService::calculateForDistance(2.0, $cfg)['call_fee']);
        $this->assertSame(12500.0, CallFeePricingService::calculateForDistance(2.1, $cfg)['call_fee']);

        $res32 = CallFeePricingService::calculateForDistance(3.2, $cfg);
        $this->assertSame(2, $res32['extra_km']);
        $this->assertSame(15000.0, $res32['call_fee']);
        $this->assertTrue($res32['is_flat_24h']);

        $this->assertSame(17500.0, CallFeePricingService::calculateForDistance(5.0, $cfg)['call_fee']);
    }

    public function test_public_pricing_and_mitra_endpoints_expose_distance_call_fee(): void
    {
        $this->getJson('/api/pricing?distance_km=3.2')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.base_fee', 10000)
            ->assertJsonPath('data.base_distance_km', 2)
            ->assertJsonPath('data.per_km_rate', 2500)
            ->assertJsonPath('data.is_flat_24h', true)
            ->assertJsonPath('estimate.call_fee', 15000);

        $mitra = User::where('email', 'mitra@mogokin.id')->firstOrFail();
        $mitra->update([
            'latitude' => -6.9897,
            'longitude' => 110.4229,
            'emergency_24h' => true,
            'is_online' => false,
        ]);

        // Sekitar ~3.3 km dari bengkel -> Rp15.000, sementara is_online tetap false sesuai Keputusan 1A
        $res = $this->getJson('/api/mitra?lat=-7.0195&lng=110.4229')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('pricing.base_fee', 10000);

        $row = collect($res->json('data'))->firstWhere('id', $mitra->id);
        $this->assertNotNull($row);
        $this->assertFalse($row['is_online']);
        $this->assertTrue($row['emergency_24h']);
        $this->assertGreaterThan(2.0, $row['distance_km']);
        $this->assertGreaterThan(10000, $row['estimated_call_fee']);
        $this->assertArrayHasKey('has_qris', $row);
        $this->assertArrayHasKey('has_bank_account', $row);
    }

    public function test_admin_can_view_and_update_live_call_fee_pricing_and_non_admin_blocked(): void
    {
        $user = User::where('email', 'user@mogokin.id')->firstOrFail();
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();

        $this->actingAs($user, 'web')->get('/admin/tarif')->assertStatus(403);
        $this->actingAs($user, 'web')->put('/admin/tarif', [
            'base_fee' => 12000,
            'base_distance_km' => 2,
            'per_km_rate' => 3000,
        ])->assertStatus(403);

        $this->actingAs($admin, 'web')->get('/admin/tarif')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Pricing/Index')
                ->where('pricing.base_fee', 10000)
                ->where('pricing.per_km_rate', 2500)
            );

        $this->actingAs($admin, 'web')->put('/admin/tarif', [
            'base_fee' => 12000,
            'base_distance_km' => 3,
            'per_km_rate' => 3000,
        ])->assertRedirect();

        $this->getJson('/api/pricing?distance_km=4.2')
            ->assertOk()
            ->assertJsonPath('data.base_fee', 12000)
            ->assertJsonPath('data.base_distance_km', 3)
            ->assertJsonPath('data.per_km_rate', 3000)
            ->assertJsonPath('estimate.call_fee', 18000);

        $this->assertDatabaseHas('admin_activity_logs', [
            'action' => 'pricing.updated',
            'target_label' => 'Pengaturan Tarif Panggilan',
        ]);
    }

    public function test_accept_locks_distance_call_fee_and_store_inspection_overrides_client_tampering(): void
    {
        $user = User::where('email', 'user@mogokin.id')->firstOrFail();
        $mitra = User::where('email', 'mitra@mogokin.id')->firstOrFail();
        $vehicle = $user->vehicles()->first() ?? Vehicle::create([
            'user_id' => $user->id,
            'name' => 'Vario 160',
            'plate' => 'H 2424 XX',
            'color' => 'Hitam',
            'is_primary' => true,
        ]);

        // Bengkel di (-6.9897, 110.4229), TKP ~3.31 km jauhnya -> 2 km ekstra -> Rp15.000
        $mitra->update([
            'latitude' => -6.9897,
            'longitude' => 110.4229,
            'is_online' => true,
        ]);

        $order = ServiceRequest::create([
            'service_code' => 'MGN-20261206-0154',
            'user_id' => $user->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'mesin_mogok',
            'problem_description' => 'Mogok di Tembalang',
            'pickup_address' => 'Tembalang Semarang',
            'pickup_latitude' => -7.0195,
            'pickup_longitude' => 110.4229,
            'call_fee' => 10000,
            'service_fee' => 0,
            'total_amount' => 0,
        ]);
        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'mencari_montir',
            'is_active' => true,
            'status_at' => now(),
        ]);

        $expected = CallFeePricingService::calculateFromCoords(
            -6.9897,
            110.4229,
            -7.0195,
            110.4229
        );
        $this->assertSame(15000.0, (float) $expected['call_fee']);

        $this->actingAs($mitra, 'sanctum')
            ->postJson("/api/mitra/orders/{$order->id}/accept")
            ->assertOk()
            ->assertJsonPath('data.call_fee', '15000.00');

        $this->actingAs($mitra, 'sanctum')
            ->patchJson("/api/mitra/orders/{$order->id}/status", ['status' => 'menuju_lokasi'])
            ->assertOk();
        $this->actingAs($mitra, 'sanctum')
            ->patchJson("/api/mitra/orders/{$order->id}/status", ['status' => 'tiba'])
            ->assertOk();
        $this->actingAs($mitra, 'sanctum')
            ->patchJson("/api/mitra/orders/{$order->id}/status", ['status' => 'inspeksi'])
            ->assertOk();

        // Kirim call_fee palsu 1000 -> server tetap mengunci 15000
        $res = $this->actingAs($mitra, 'sanctum')
            ->postJson("/api/mitra/orders/{$order->id}/inspection", [
                'diagnosis' => 'Koil pengapian putus.',
                'call_fee' => 1000,
                'service_items' => [
                    ['item_name' => 'Ganti Koil', 'item_price' => 50000, 'quantity' => 1],
                ],
            ])
            ->assertOk();

        $this->assertEquals(15000, (float) $res->json('data.call_fee'));
        $this->assertEquals(65000, (float) $res->json('data.total_amount'));
    }
}
