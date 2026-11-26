<?php

namespace Tests\Feature;

use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Verification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PreferredMitraOrderApiTest extends TestCase
{
    use RefreshDatabase;

    private function createCustomerWithVehicle(): array
    {
        $customer = User::factory()->create([
            'role' => 'user',
            'is_active' => true,
        ]);

        $vehicle = Vehicle::create([
            'user_id' => $customer->id,
            'name' => 'Honda Vario 160',
            'plate' => 'H 4821 TGH',
            'color' => 'Hitam',
            'year' => 2024,
        ]);

        return [$customer, $vehicle];
    }

    private function createMitra(
        string $name,
        string $workshopName,
        bool $approved = true,
        bool $isOnline = true,
        float $lat = -6.9900,
        float $lng = 110.4200,
    ): User {
        $mitra = User::factory()->create([
            'role' => 'mitra',
            'name' => $name,
            'workshop_name' => $workshopName,
            'workshop_address' => 'Jl. Pemuda No. 1, Semarang',
            'latitude' => $lat,
            'longitude' => $lng,
            'is_active' => true,
            'is_online' => $isOnline,
        ]);

        Verification::create([
            'user_id' => $mitra->id,
            'id_card_number' => (string) random_int(3374010000000000, 3374019999999999),
            'id_card_photo' => 'verifications/ktp.jpg',
            'workshop_photo' => 'verifications/bengkel.jpg',
            'verification_status' => $approved ? 'approved' : 'pending',
            'verified_at' => $approved ? now() : null,
        ]);

        return $mitra;
    }

    public function test_preferred_mitra_gets_exclusive_priority_during_window_and_other_mitra_blocked(): void
    {
        Cache::flush();
        [$customer, $vehicle] = $this->createCustomerWithVehicle();
        $preferredMitra = $this->createMitra('Montir Pilihan', 'Bengkel Pilihan Jaya');
        $otherMitra = $this->createMitra('Montir Lain', 'Bengkel Lain', true, true, -6.9901, 110.4201);

        Sanctum::actingAs($customer);
        $createRes = $this->postJson('/api/service-requests', [
            'vehicle_id' => $vehicle->id,
            'preferred_mitra_id' => $preferredMitra->id,
            'problem_type' => 'ban_bocor',
            'problem_description' => 'Ban belakang bocor',
            'pickup_address' => 'Simpang Lima Semarang',
            'pickup_latitude' => -6.9902,
            'pickup_longitude' => 110.4202,
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.preferred_mitra_id', $preferredMitra->id)
            ->assertJsonPath('data.preferred_mitra.workshop_name', 'Bengkel Pilihan Jaya');

        $orderId = $createRes->json('data.id');

        // Preferred mitra melihat pesanan dan ditandai is_preferred_for_me=true
        Sanctum::actingAs($preferredMitra);
        $preferredNearby = $this->getJson('/api/mitra/orders/nearby');
        $preferredNearby->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $orderId)
            ->assertJsonPath('data.0.is_preferred_for_me', true);

        // Mitra lain tidak melihat pesanan selama jendela eksklusif 45 detik
        Sanctum::actingAs($otherMitra);
        $otherNearby = $this->getJson('/api/mitra/orders/nearby');
        $otherNearby->assertStatus(200)
            ->assertJsonCount(0, 'data');

        // Mitra lain juga ditolak 409 bila mencoba langsung POST accept
        $otherAccept = $this->postJson("/api/mitra/orders/{$orderId}/accept");
        $otherAccept->assertStatus(409);

        // Preferred mitra dapat menerima pesanan dengan sukses
        Sanctum::actingAs($preferredMitra);
        $preferredAccept = $this->postJson("/api/mitra/orders/{$orderId}/accept");
        $preferredAccept->assertStatus(200)
            ->assertJsonPath('data.mitra_id', $preferredMitra->id);
    }

    public function test_preferred_mitra_decline_triggers_immediate_broadcast_fallback(): void
    {
        Cache::flush();
        [$customer, $vehicle] = $this->createCustomerWithVehicle();
        $preferredMitra = $this->createMitra('Montir Pilihan', 'Bengkel Pilihan Jaya');
        $otherMitra = $this->createMitra('Montir Cadangan', 'Bengkel Cadangan', true, true, -6.9901, 110.4201);

        Sanctum::actingAs($customer);
        $orderId = $this->postJson('/api/service-requests', [
            'vehicle_id' => $vehicle->id,
            'preferred_mitra_id' => $preferredMitra->id,
            'problem_type' => 'aki_mati',
            'pickup_address' => 'Simpang Lima Semarang',
            'pickup_latitude' => -6.9902,
            'pickup_longitude' => 110.4202,
        ])->assertStatus(201)->json('data.id');

        // Preferred mitra menolak -> langsung fallback ke broadcast
        Sanctum::actingAs($preferredMitra);
        $this->postJson("/api/mitra/orders/{$orderId}/decline", [
            'reason' => 'Antrean bengkel sedang penuh',
        ])->assertStatus(200);

        // Detail order pelanggan melaporkan is_broadcast_fallback=true
        Sanctum::actingAs($customer);
        $this->getJson("/api/service-requests/{$orderId}")
            ->assertStatus(200)
            ->assertJsonPath('data.is_broadcast_fallback', true)
            ->assertJsonPath('data.all_mitras_declined', false);

        // Mitra lain langsung melihat di radar dan dapat menerima order
        Sanctum::actingAs($otherMitra);
        $this->getJson('/api/mitra/orders/nearby')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $orderId);

        $this->postJson("/api/mitra/orders/{$orderId}/accept")
            ->assertStatus(200)
            ->assertJsonPath('data.mitra_id', $otherMitra->id);
    }

    public function test_preferred_mitra_window_timeout_falls_back_to_broadcast(): void
    {
        Cache::flush();
        Carbon::setTestNow(now());
        try {
            [$customer, $vehicle] = $this->createCustomerWithVehicle();
            $preferredMitra = $this->createMitra('Montir Pilihan', 'Bengkel Pilihan Jaya');
            $otherMitra = $this->createMitra('Montir Cadangan', 'Bengkel Cadangan', true, true, -6.9901, 110.4201);

            Sanctum::actingAs($customer);
            $orderId = $this->postJson('/api/service-requests', [
                'vehicle_id' => $vehicle->id,
                'preferred_mitra_id' => $preferredMitra->id,
                'problem_type' => 'mesin_mogok',
                'pickup_address' => 'Simpang Lima Semarang',
                'pickup_latitude' => -6.9902,
                'pickup_longitude' => 110.4202,
            ])->assertStatus(201)->json('data.id');

            // Setelah melewati jendela prioritas (45 detik)
            Carbon::setTestNow(now()->addSeconds(ServiceRequest::PREFERRED_MITRA_EXCLUSIVE_SECONDS + 1));

            Sanctum::actingAs($otherMitra);
            $this->getJson('/api/mitra/orders/nearby')
                ->assertStatus(200)
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $orderId);

            $this->postJson("/api/mitra/orders/{$orderId}/accept")
                ->assertStatus(200)
                ->assertJsonPath('data.mitra_id', $otherMitra->id);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_unverified_or_non_mitra_preferred_mitra_id_is_rejected_with_422(): void
    {
        [$customer, $vehicle] = $this->createCustomerWithVehicle();
        $unverifiedMitra = $this->createMitra('Montir Pending', 'Bengkel Pending', approved: false);
        $otherCustomer = User::factory()->create(['role' => 'user', 'is_active' => true]);

        Sanctum::actingAs($customer);

        $this->postJson('/api/service-requests', [
            'vehicle_id' => $vehicle->id,
            'preferred_mitra_id' => $unverifiedMitra->id,
            'problem_type' => 'ban_bocor',
            'pickup_address' => 'Semarang',
            'pickup_latitude' => -6.99,
            'pickup_longitude' => 110.42,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['preferred_mitra_id']);

        $this->postJson('/api/service-requests', [
            'vehicle_id' => $vehicle->id,
            'preferred_mitra_id' => $otherCustomer->id,
            'problem_type' => 'ban_bocor',
            'pickup_address' => 'Semarang',
            'pickup_latitude' => -6.99,
            'pickup_longitude' => 110.42,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['preferred_mitra_id']);
    }
}
