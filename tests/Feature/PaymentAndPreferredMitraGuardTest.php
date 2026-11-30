<?php

namespace Tests\Feature;

use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Verification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PaymentAndPreferredMitraGuardTest extends TestCase
{
    use RefreshDatabase;

    private function fakePng(string $name = 'proof.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==')
        );
    }

    public function test_qris_and_transfer_bank_rejected_with_422_and_orphan_proof_cleaned_when_mitra_method_missing(): void
    {
        Storage::fake('public');

        $customer = User::factory()->create(['role' => 'user']);
        $mitra = User::factory()->create([
            'role' => 'mitra',
            'is_active' => true,
            'is_online' => true,
            'qris_image' => null,
            'bank_account_number' => null,
        ]);
        $vehicle = Vehicle::create([
            'user_id' => $customer->id,
            'name' => 'Honda Vario 160',
            'plate' => 'H 1234 XY',
            'color' => 'Hitam',
            'is_primary' => true,
        ]);
        $order = ServiceRequest::create([
            'service_code' => 'MGN-20261130-0090',
            'user_id' => $customer->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'pickup_address' => 'Jl. Pemuda No. 1',
            'pickup_latitude' => -6.99,
            'pickup_longitude' => 110.42,
            'call_fee' => 10000,
            'service_fee' => 30000,
            'total_amount' => 40000,
        ]);
        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'menunggu_pembayaran',
            'is_active' => true,
            'status_at' => now(),
        ]);

        Sanctum::actingAs($customer);

        $this->post("/api/service-requests/{$order->id}/payment", [
            'payment_method' => 'qris',
            'payment_proof' => $this->fakePng('qris.png'),
        ])->assertStatus(422);

        $this->assertEmpty(Storage::disk('public')->files('payment_proofs'));

        $this->post("/api/service-requests/{$order->id}/payment", [
            'payment_method' => 'transfer_bank',
            'payment_proof' => $this->fakePng('transfer.png'),
        ])->assertStatus(422);

        $this->assertEmpty(Storage::disk('public')->files('payment_proofs'));

        $this->post('/api/service-requests/999999/payment', [
            'payment_method' => 'qris',
            'payment_proof' => $this->fakePng('missing_order.png'),
        ])->assertStatus(404);

        $this->assertEmpty(Storage::disk('public')->files('payment_proofs'));
    }

    public function test_offline_preferred_mitra_id_is_rejected_with_422(): void
    {
        Storage::fake('public');

        $customer = User::factory()->create(['role' => 'user']);
        $offlineMitra = User::factory()->create([
            'role' => 'mitra',
            'is_active' => true,
            'is_online' => false,
        ]);
        Verification::create([
            'user_id' => $offlineMitra->id,
            'id_card_number' => '3374010101900001',
            'verification_status' => 'approved',
        ]);
        $vehicle = Vehicle::create([
            'user_id' => $customer->id,
            'name' => 'Yamaha NMAX',
            'plate' => 'H 9091 ZZ',
            'color' => 'Putih',
            'is_primary' => true,
        ]);

        Sanctum::actingAs($customer);

        $this->postJson('/api/service-requests', [
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'aki_mati',
            'pickup_address' => 'Jl. Pandanaran No. 5',
            'pickup_latitude' => -6.99,
            'pickup_longitude' => 110.42,
            'preferred_mitra_id' => $offlineMitra->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['preferred_mitra_id']);

        $this->assertDatabaseCount('service_requests', 0);
    }
}
