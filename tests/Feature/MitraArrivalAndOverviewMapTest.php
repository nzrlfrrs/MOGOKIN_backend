<?php

namespace Tests\Feature;

use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MitraArrivalAndOverviewMapTest extends TestCase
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

    private function createAssignedOrder(User $rider, User $mitra, string $status, float $tkpLat, float $tkpLng): ServiceRequest
    {
        $vehicle = $rider->vehicles()->first() ?? Vehicle::create([
            'user_id' => $rider->id,
            'plate_number' => 'H 2212 BH',
            'brand' => 'Honda',
            'model' => 'Vario 125',
            'year' => 2022,
            'color' => 'Hitam',
            'is_default' => true,
        ]);

        $order = ServiceRequest::create([
            'service_code' => 'MGN-'.now()->format('Ymd').'-'.random_int(1000, 9999),
            'user_id' => $rider->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'mesin_mogok',
            'problem_description' => 'Mesin mati mendadak',
            'pickup_address' => 'Jalan Mulawarman Raya, Banyumanik',
            'pickup_latitude' => $tkpLat,
            'pickup_longitude' => $tkpLng,
            'call_fee' => 10000,
            'service_fee' => 0,
            'total_amount' => 10000,
        ]);

        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => $status,
            'is_active' => true,
            'status_at' => now(),
            'notes' => "Status {$status}",
        ]);

        return $order;
    }

    public function test_mitra_tiba_within_150m_snaps_mitra_coordinates_to_tkp(): void
    {
        $rider = User::where('email', 'user@mogokin.id')->firstOrFail();
        $mitra = User::where('email', 'mitra@mogokin.id')->firstOrFail();
        $mitra->update([
            'is_online' => true,
            'latitude' => -7.051000,
            'longitude' => 110.431000,
        ]);

        $tkpLat = -7.055000;
        $tkpLng = 110.435000;
        $order = $this->createAssignedOrder($rider, $mitra, 'menuju_lokasi', $tkpLat, $tkpLng);
        $token = $mitra->createToken('mitra_token')->plainTextToken;

        // Kirim GPS ~55 meter dari TKP saat menandai tiba
        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson("/api/mitra/orders/{$order->id}/status", [
                'status' => 'tiba',
                'latitude' => -7.055400,
                'longitude' => 110.435300,
            ]);

        $response->assertStatus(200)->assertJson(['success' => true]);

        $mitra->refresh();
        $this->assertEqualsWithDelta($tkpLat, (float) $mitra->latitude, 0.00001);
        $this->assertEqualsWithDelta($tkpLng, (float) $mitra->longitude, 0.00001);
    }

    public function test_mitra_tiba_beyond_150m_preserves_reported_coordinates_without_forced_snap(): void
    {
        $rider = User::where('email', 'user@mogokin.id')->firstOrFail();
        $mitra = User::where('email', 'mitra@mogokin.id')->firstOrFail();
        $mitra->update([
            'is_online' => true,
            'latitude' => -7.040000,
            'longitude' => 110.420000,
        ]);

        $tkpLat = -7.055000;
        $tkpLng = 110.435000;
        $order = $this->createAssignedOrder($rider, $mitra, 'menuju_lokasi', $tkpLat, $tkpLng);
        $token = $mitra->createToken('mitra_token')->plainTextToken;

        // ~600m dari TKP (> 0.15 km) -> tetap pakai GPS aktual yg dilaporkan
        $reportedLat = -7.060400;
        $reportedLng = 110.435000;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson("/api/mitra/orders/{$order->id}/status", [
                'status' => 'tiba',
                'latitude' => $reportedLat,
                'longitude' => $reportedLng,
            ]);

        $response->assertStatus(200)->assertJson(['success' => true]);

        $mitra->refresh();
        $this->assertEqualsWithDelta($reportedLat, (float) $mitra->latitude, 0.00001);
        $this->assertEqualsWithDelta($reportedLng, (float) $mitra->longitude, 0.00001);
    }

    public function test_mitra_status_update_updates_live_coords_and_ignores_zero_coords(): void
    {
        $rider = User::where('email', 'user@mogokin.id')->firstOrFail();
        $mitra = User::where('email', 'mitra@mogokin.id')->firstOrFail();
        $initialLat = -7.020000;
        $initialLng = 110.410000;
        $mitra->update([
            'is_online' => true,
            'latitude' => $initialLat,
            'longitude' => $initialLng,
        ]);

        $order = $this->createAssignedOrder($rider, $mitra, 'diterima', -7.055000, 110.435000);
        $token = $mitra->createToken('mitra_token')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson("/api/mitra/orders/{$order->id}/status", [
                'status' => 'menuju_lokasi',
                'latitude' => 0,
                'longitude' => 0,
            ])
            ->assertStatus(200);

        $mitra->refresh();
        $this->assertEqualsWithDelta($initialLat, (float) $mitra->latitude, 0.00001);
        $this->assertEqualsWithDelta($initialLng, (float) $mitra->longitude, 0.00001);
    }

    public function test_montir_sebaran_includes_mitra_id_and_active_order_pickup_coordinates(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();
        $rider = User::where('email', 'user@mogokin.id')->firstOrFail();
        $mitra = User::where('email', 'mitra@mogokin.id')->firstOrFail();
        $mitra->update([
            'is_online' => true,
            'latitude' => -7.051000,
            'longitude' => 110.432000,
        ]);

        $tkpLat = -7.058800;
        $tkpLng = 110.439900;
        $order = $this->createAssignedOrder($rider, $mitra, 'menuju_lokasi', $tkpLat, $tkpLng);

        $response = $this->actingAs($admin, 'web')->getJson('/admin/montir-sebaran');
        $response->assertStatus(200)->assertJson(['success' => true]);

        $activeOrderRow = collect($response->json('active_orders'))
            ->firstWhere('id', $order->id);
        $this->assertNotNull($activeOrderRow);
        $this->assertSame($mitra->id, $activeOrderRow['mitra_id']);

        $mitraRow = collect($response->json('data'))->firstWhere('id', $mitra->id);
        $this->assertNotNull($mitraRow);
        $this->assertIsArray($mitraRow['active_order']);
        $this->assertSame($order->id, $mitraRow['active_order']['id']);
        $this->assertEqualsWithDelta($tkpLat, (float) $mitraRow['active_order']['pickup_latitude'], 0.00001);
        $this->assertEqualsWithDelta($tkpLng, (float) $mitraRow['active_order']['pickup_longitude'], 0.00001);
    }
}
