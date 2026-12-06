<?php

namespace Tests\Feature;

use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StatusLogNotesSanitizationTest extends TestCase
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

    public function test_mitra_status_transitions_persist_and_return_human_readable_notes(): void
    {
        $rider = User::where('email', 'user@mogokin.id')->firstOrFail();
        $mitra = User::where('email', 'mitra@mogokin.id')->firstOrFail();
        $mitra->update(['is_online' => true]);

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
            'service_code' => 'MGN-'.now()->format('Ymd').'-9001',
            'user_id' => $rider->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'mesin_mogok',
            'problem_description' => 'Motor tiba-tiba mati',
            'pickup_address' => 'Jalan Pandanaran No. 1, Semarang',
            'pickup_latitude' => -6.9901,
            'pickup_longitude' => 110.4229,
            'call_fee' => 10000,
            'service_fee' => 0,
            'total_amount' => 10000,
        ]);

        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'diterima',
            'is_active' => true,
            'status_at' => now(),
            'notes' => 'Pesanan diterima oleh montir.',
        ]);

        $token = $mitra->createToken('mitra_token')->plainTextToken;

        $expectedSteps = [
            'menuju_lokasi' => 'Status diperbarui menjadi Menuju Lokasi.',
            'tiba' => 'Status diperbarui menjadi Tiba di Lokasi.',
            'inspeksi' => 'Status diperbarui menjadi Inspeksi Kendaraan.',
        ];

        foreach ($expectedSteps as $nextStatus => $expectedNote) {
            $response = $this->withHeader('Authorization', 'Bearer '.$token)
                ->patchJson("/api/mitra/orders/{$order->id}/status", [
                    'status' => $nextStatus,
                ]);

            $response->assertOk()->assertJson(['success' => true]);

            $this->assertDatabaseHas('service_status_logs', [
                'service_request_id' => $order->id,
                'status' => $nextStatus,
                'notes' => $expectedNote,
            ]);
        }

        $detail = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson("/api/service-requests/{$order->id}");

        $detail->assertOk();
        $logs = collect($detail->json('data.status_logs'));
        foreach ($expectedSteps as $status => $expectedNote) {
            $matched = $logs->firstWhere('status', $status);
            $this->assertNotNull($matched);
            $this->assertSame($expectedNote, $matched['notes']);
            $this->assertStringNotContainsString('_', $matched['notes']);
        }
    }

    public function test_legacy_snake_case_rows_are_sanitized_in_model_api_and_admin_order_detail(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();
        $rider = User::where('email', 'user@mogokin.id')->firstOrFail();
        $mitra = User::where('email', 'mitra@mogokin.id')->firstOrFail();
        $vehicle = $rider->vehicles()->firstOrFail();

        $order = ServiceRequest::create([
            'service_code' => 'MGN-'.now()->format('Ymd').'-9002',
            'user_id' => $rider->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'problem_description' => 'Ban belakang bocor',
            'pickup_address' => 'Simpang Lima, Semarang',
            'pickup_latitude' => -6.9901,
            'pickup_longitude' => 110.4229,
            'call_fee' => 10000,
            'service_fee' => 0,
            'total_amount' => 10000,
        ]);

        $now = now();
        $legacyId = DB::table('service_status_logs')->insertGetId([
            'service_request_id' => $order->id,
            'status' => 'menuju_lokasi',
            'is_active' => false,
            'status_at' => $now,
            'notes' => 'Status diperbarui menjadi menuju_lokasi.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $proseId = DB::table('service_status_logs')->insertGetId([
            'service_request_id' => $order->id,
            'status' => 'menunggu_pembayaran',
            'is_active' => true,
            'status_at' => $now->copy()->addMinute(),
            'notes' => 'Inspeksi selesai dilakukan.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $legacyModel = ServiceStatusLog::findOrFail($legacyId);
        $proseModel = ServiceStatusLog::findOrFail($proseId);
        $this->assertSame('Status diperbarui menjadi Menuju Lokasi.', $legacyModel->notes);
        $this->assertSame('Inspeksi selesai dilakukan.', $proseModel->notes);

        $riderToken = $rider->createToken('rider_token')->plainTextToken;
        $apiResp = $this->withHeader('Authorization', 'Bearer '.$riderToken)
            ->getJson("/api/service-requests/{$order->id}");

        $apiResp->assertOk();
        $apiLogs = collect($apiResp->json('data.status_logs'));
        $this->assertSame('Status diperbarui menjadi Menuju Lokasi.', $apiLogs->firstWhere('id', $legacyId)['notes']);
        $this->assertSame('Inspeksi selesai dilakukan.', $apiLogs->firstWhere('id', $proseId)['notes']);

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'web')
            ->get("/admin/orders/{$order->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Orders/Show')
                ->where('order.status_logs.0.notes', 'Status diperbarui menjadi Menuju Lokasi.')
                ->where('order.status_logs.1.notes', 'Inspeksi selesai dilakukan.')
            );
    }
}
