<?php

namespace Tests\Feature;

use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Verification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MitraPublicListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_public_list_returns_verified_mitras_without_auth()
    {
        $response = $this->getJson('/api/mitra');

        $response
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        //Seeder membuat minimal satu mitra terverifikasi yang punya koordinat.
        $this->assertGreaterThan(0, User::where('role', 'mitra')->count());

        $data = $response->json('data');
        $this->assertNotEmpty($data);

        foreach ($data as $item) {
            $this->assertArrayHasKey('workshop_name', $item);
            $this->assertArrayHasKey('latitude', $item);
            $this->assertArrayHasKey('longitude', $item);
            $this->assertSame('approved', $item['verification_status']);
        }
    }

    public function test_public_list_respects_limit_parameter()
    {
        $response = $this->getJson('/api/mitra?limit=1');

        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data'));
    }

    public function test_public_list_exposes_mitra_profile_photo_or_null(): void
    {
        $mitraWithPhoto = User::where('email', 'mitra@mogokin.id')->firstOrFail();
        $mitraWithPhoto->update(['profile_photo' => 'profile_photos/mitra_test.jpg']);

        $mitraWithoutPhoto = User::create([
            'name' => 'Montir Tanpa Foto',
            'email' => 'mitra_nofoto@mogokin.id',
            'password' => Hash::make('password123'),
            'role' => 'mitra',
            'phone' => '081200009911',
            'workshop_name' => 'Bengkel Tanpa Foto',
            'workshop_address' => 'Jl. Majapahit No. 10, Semarang',
            'latitude' => -7.0011,
            'longitude' => 110.4411,
            'is_active' => true,
            'is_online' => true,
            'profile_photo' => null,
        ]);

        Verification::create([
            'user_id' => $mitraWithoutPhoto->id,
            'id_card_number' => '3374010101010099',
            'verification_status' => 'approved',
        ]);

        $response = $this->getJson('/api/mitra');
        $response->assertStatus(200);

        $items = collect($response->json('data'))->keyBy('id');
        $this->assertSame('profile_photos/mitra_test.jpg', $items[$mitraWithPhoto->id]['profile_photo'] ?? null);
        $this->assertArrayHasKey('profile_photo', $items[$mitraWithoutPhoto->id]);
        $this->assertNull($items[$mitraWithoutPhoto->id]['profile_photo']);
    }

    public function test_service_request_and_mitra_order_endpoints_expose_profile_photo(): void
    {
        $rider = User::where('email', 'user@mogokin.id')->firstOrFail();
        $rider->update(['profile_photo' => 'profile_photos/rider_99.jpg']);

        $mitra = User::where('email', 'mitra@mogokin.id')->firstOrFail();
        $mitra->update(['profile_photo' => 'profile_photos/mitra_99.jpg']);

        $vehicle = Vehicle::where('user_id', $rider->id)->firstOrFail();

        $order = ServiceRequest::create([
            'service_code' => 'MGN-20261130-9901',
            'user_id' => $rider->id,
            'mitra_id' => $mitra->id,
            'preferred_mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'problem_description' => 'Ban bocor test profile_photo',
            'pickup_address' => 'Jl. Prof. Soedarto, Semarang',
            'pickup_latitude' => -7.0521,
            'pickup_longitude' => 110.4357,
            'call_fee' => 10000,
        ]);

        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'diterima',
            'is_active' => true,
            'status_at' => now(),
        ]);

        $riderDetail = $this->actingAs($rider, 'sanctum')
            ->getJson("/api/service-requests/{$order->id}");

        $riderDetail
            ->assertStatus(200)
            ->assertJsonPath('data.user.profile_photo', 'profile_photos/rider_99.jpg')
            ->assertJsonPath('data.mitra.profile_photo', 'profile_photos/mitra_99.jpg')
            ->assertJsonPath('data.preferred_mitra.profile_photo', 'profile_photos/mitra_99.jpg');

        $mitraActive = $this->actingAs($mitra, 'sanctum')
            ->getJson('/api/mitra/orders/active');

        $mitraActive
            ->assertStatus(200)
            ->assertJsonPath('data.active_order.user.profile_photo', 'profile_photos/rider_99.jpg')
            ->assertJsonPath('data.active_order.mitra.profile_photo', 'profile_photos/mitra_99.jpg');
    }

    public function test_public_list_exposes_operational_hours_and_emergency_24h(): void
    {
        $mitra = User::where('email', 'mitra@mogokin.id')->firstOrFail();
        $schedule = [
            'senin' => ['is_open' => true, 'open' => '08:00', 'close' => '17:00'],
            'selasa' => ['is_open' => true, 'open' => '08:00', 'close' => '17:00'],
            'rabu' => ['is_open' => true, 'open' => '08:00', 'close' => '17:00'],
            'kamis' => ['is_open' => true, 'open' => '08:00', 'close' => '17:00'],
            'jumat' => ['is_open' => true, 'open' => '08:00', 'close' => '17:00'],
            'sabtu' => ['is_open' => true, 'open' => '09:00', 'close' => '15:00'],
            'minggu' => ['is_open' => false, 'open' => null, 'close' => null],
        ];
        $mitra->update([
            'operational_hours' => $schedule,
            'emergency_24h' => true,
        ]);

        $response = $this->getJson('/api/mitra');
        $response->assertStatus(200);

        $item = collect($response->json('data'))->firstWhere('id', $mitra->id);
        $this->assertNotNull($item);
        $this->assertSame($schedule, $item['operational_hours'] ?? null);
        $this->assertTrue($item['emergency_24h'] ?? false);
    }
}
