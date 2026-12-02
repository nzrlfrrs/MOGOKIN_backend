<?php

namespace Tests\Feature;

use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Verification;
use App\Services\FcmFake;
use App\Services\FcmService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DeclineRadiusAndFallbackFcmTest extends TestCase
{
    use RefreshDatabase;

    private function createVerifiedOnlineMitra(
        string $name,
        string $email,
        float $lat,
        float $lng,
        ?string $fcmToken = null
    ): User {
        $mitra = User::factory()->create([
            'name' => $name,
            'email' => $email,
            'role' => 'mitra',
            'is_active' => true,
            'is_online' => true,
            'latitude' => $lat,
            'longitude' => $lng,
            'fcm_token' => $fcmToken,
        ]);

        Verification::create([
            'user_id' => $mitra->id,
            'id_card_number' => '3374' . str_pad((string) $mitra->id, 12, '0', STR_PAD_LEFT),
            'verification_status' => 'approved',
        ]);

        return $mitra;
    }

    public function test_decline_sets_all_mitras_declined_true_when_only_far_mitras_outside_15km_remain(): void
    {
        $customer = User::factory()->create(['role' => 'user']);
        $nearMitra = $this->createVerifiedOnlineMitra('Mitra Semarang', 'near@mogokin.id', -6.9900, 110.4200);
        $this->createVerifiedOnlineMitra('Mitra Jakarta', 'far@mogokin.id', -6.2088, 106.8456);

        $vehicle = Vehicle::create([
            'user_id' => $customer->id,
            'name' => 'Honda Vario 160',
            'plate' => 'H 1119 AA',
            'color' => 'Hitam',
            'is_primary' => true,
        ]);

        $order = ServiceRequest::create([
            'service_code' => 'MGN-20261202-0119',
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'pickup_address' => 'Jl. Pandanaran, Semarang',
            'pickup_latitude' => -6.9895,
            'pickup_longitude' => 110.4225,
        ]);
        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'mencari_montir',
            'is_active' => true,
            'status_at' => now(),
        ]);

        Sanctum::actingAs($nearMitra);

        $this->postJson("/api/mitra/orders/{$order->id}/decline", [
            'reason' => 'Bengkel penuh',
        ])
            ->assertStatus(200)
            ->assertJsonPath('data.all_mitras_declined', true)
            ->assertJsonPath('data.last_decline_reason', 'Bengkel penuh');
    }

    public function test_preferred_mitra_decline_triggers_fallback_fcm_only_to_nearby_mitras_within_15km(): void
    {
        $fcmFake = new FcmFake();
        $this->app->instance(FcmService::class, $fcmFake);

        $customer = User::factory()->create(['role' => 'user']);
        $preferredMitra = $this->createVerifiedOnlineMitra('Mitra Pilihan', 'pref@mogokin.id', -6.9900, 110.4200, 'tok-pref');
        $nearbyBackup = $this->createVerifiedOnlineMitra('Mitra Cadangan Dekat', 'near2@mogokin.id', -6.9950, 110.4300, 'tok-near');
        $farMitra = $this->createVerifiedOnlineMitra('Mitra Jauh', 'far2@mogokin.id', -6.2088, 106.8456, 'tok-far');

        $vehicle = Vehicle::create([
            'user_id' => $customer->id,
            'name' => 'Yamaha NMAX',
            'plate' => 'H 2119 BB',
            'color' => 'Biru',
            'is_primary' => true,
        ]);

        $order = ServiceRequest::create([
            'service_code' => 'MGN-20261202-0120',
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'preferred_mitra_id' => $preferredMitra->id,
            'problem_type' => 'aki_mati',
            'pickup_address' => 'Simpang Lima, Semarang',
            'pickup_latitude' => -6.9904,
            'pickup_longitude' => 110.4229,
        ]);
        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'mencari_montir',
            'is_active' => true,
            'status_at' => now(),
        ]);

        Sanctum::actingAs($preferredMitra);

        $this->postJson("/api/mitra/orders/{$order->id}/decline", [
            'reason' => 'Sedang tutup',
        ])
            ->assertStatus(200)
            ->assertJsonPath('data.all_mitras_declined', false);

        $fcmFake->assertSentTo(
            $nearbyBackup,
            fn ($title, $body, $data) => ($data['type'] ?? null) === 'incoming_order'
                && ($data['service_request_id'] ?? null) === (string) $order->id
        );
        $fcmFake->assertNotSentTo($preferredMitra);
        $fcmFake->assertNotSentTo($farMitra);
    }
}
