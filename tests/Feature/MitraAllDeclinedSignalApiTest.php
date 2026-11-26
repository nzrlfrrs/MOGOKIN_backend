<?php

namespace Tests\Feature;

use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Verification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MitraAllDeclinedSignalApiTest extends TestCase
{
    use RefreshDatabase;

    private function createVerifiedMitra(string $email, string $name, bool $online = true): User
    {
        $mitra = User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('password123'),
            'role' => 'mitra',
            'phone' => '081200001111',
            'workshop_name' => $name,
            'workshop_address' => 'Jl. Pandanaran, Semarang',
            'latitude' => -6.9895,
            'longitude' => 110.4225,
            'is_active' => true,
            'is_online' => $online,
        ]);

        Verification::create([
            'user_id' => $mitra->id,
            'id_card_number' => (string) random_int(3374010000000000, 3374019999999999),
            'id_card_photo' => 'verifications/ktp.jpg',
            'workshop_photo' => 'verifications/bengkel.jpg',
            'verification_status' => 'approved',
            'verified_at' => now(),
        ]);

        return $mitra;
    }

    private function createSearchingOrder(): array
    {
        $rider = User::create([
            'name' => 'Pengendara Cari',
            'email' => 'rider-decline@mogokin.id',
            'password' => Hash::make('password123'),
            'role' => 'user',
            'is_active' => true,
        ]);

        $vehicle = Vehicle::create([
            'user_id' => $rider->id,
            'name' => 'Honda Vario 160',
            'plate' => 'H 5555 DEC',
            'color' => 'Merah',
            'is_primary' => true,
        ]);

        $order = ServiceRequest::create([
            'service_code' => 'MGN-20261126-0555',
            'user_id' => $rider->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'problem_description' => 'Ban bocor di jalan',
            'pickup_address' => 'Jl. Pandanaran No. 58, Semarang',
            'pickup_latitude' => -6.9895,
            'pickup_longitude' => 110.4225,
            'call_fee' => 0,
            'service_fee' => 0,
            'total_amount' => 0,
        ]);

        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'mencari_montir',
            'is_active' => true,
            'status_at' => now(),
        ]);

        return [$rider, $order];
    }

    public function test_show_signals_all_mitras_declined_only_after_all_online_approved_mitras_decline(): void
    {
        [$rider, $order] = $this->createSearchingOrder();
        $mitra1 = $this->createVerifiedMitra('m1-dec@mogokin.id', 'Bengkel Satu', true);
        $mitra2 = $this->createVerifiedMitra('m2-dec@mogokin.id', 'Bengkel Dua', true);
        $this->createVerifiedMitra('m3-off@mogokin.id', 'Bengkel Offline', false);

        $riderToken = $rider->createToken('rider')->plainTextToken;
        $mitra1Token = $mitra1->createToken('m1')->plainTextToken;
        $mitra2Token = $mitra2->createToken('m2')->plainTextToken;

        // Awalnya belum ada yang menolak
        $this->withHeader('Authorization', 'Bearer ' . $riderToken)
            ->getJson("/api/service-requests/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.all_mitras_declined', false)
            ->assertJsonPath('data.last_decline_reason', null);

        // Mitra 1 menolak, masih ada Mitra 2 online -> all_mitras_declined masih false
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $mitra1Token)
            ->postJson("/api/mitra/orders/{$order->id}/decline", [
                'reason' => 'Sedang penuh di bengkel',
            ])
            ->assertOk()
            ->assertJsonPath('data.all_mitras_declined', false)
            ->assertJsonPath('data.last_decline_reason', 'Sedang penuh di bengkel');

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $riderToken)
            ->getJson("/api/service-requests/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.all_mitras_declined', false)
            ->assertJsonPath('data.last_decline_reason', 'Sedang penuh di bengkel');

        // Mitra 2 (mitra online terakhir) menolak -> all_mitras_declined jadi true
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $mitra2Token)
            ->postJson("/api/mitra/orders/{$order->id}/decline", [
                'reason' => 'Alat tambal sedang habis',
            ])
            ->assertOk()
            ->assertJsonPath('data.all_mitras_declined', true)
            ->assertJsonPath('data.last_decline_reason', 'Alat tambal sedang habis');

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $riderToken)
            ->getJson("/api/service-requests/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.all_mitras_declined', true)
            ->assertJsonPath('data.last_decline_reason', 'Alat tambal sedang habis');
    }
}
