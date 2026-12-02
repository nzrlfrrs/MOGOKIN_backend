<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VehicleDeleteGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_vehicle_with_service_request_history_is_rejected_with_409(): void
    {
        $customer = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $mitra = User::factory()->create(['role' => 'mitra', 'is_active' => true]);
        $vehicle = Vehicle::create([
            'user_id' => $customer->id,
            'name' => 'Honda Vario 160',
            'plate' => 'H 4821 TGH',
            'color' => 'Hitam',
            'is_primary' => true,
        ]);

        $order = ServiceRequest::create([
            'service_code' => 'MGN-20261130-0001',
            'user_id' => $customer->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'problem_description' => 'Ban belakang bocor',
            'pickup_address' => 'Jl. Pandanaran Semarang',
            'pickup_latitude' => -6.9895,
            'pickup_longitude' => 110.4225,
            'call_fee' => 5000,
            'service_fee' => 25000,
            'total_amount' => 30000,
        ]);

        $payment = Payment::create([
            'service_request_id' => $order->id,
            'payment_method' => 'tunai',
            'payment_status' => 'paid',
            'amount' => 30000,
            'paid_at' => now(),
        ]);

        Sanctum::actingAs($customer);

        $this->deleteJson("/api/vehicles/{$vehicle->id}")
            ->assertStatus(409)
            ->assertJsonPath('success', false);

        $this->assertDatabaseHas('vehicles', ['id' => $vehicle->id]);
        $this->assertDatabaseHas('service_requests', ['id' => $order->id]);
        $this->assertDatabaseHas('payments', ['id' => $payment->id]);
    }

    public function test_deleting_primary_vehicle_without_orders_promotes_remaining_vehicle(): void
    {
        $customer = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $primary = Vehicle::create([
            'user_id' => $customer->id,
            'name' => 'Honda Beat',
            'plate' => 'H 1111 AA',
            'color' => 'Merah',
            'is_primary' => true,
        ]);
        $secondary = Vehicle::create([
            'user_id' => $customer->id,
            'name' => 'Yamaha NMAX',
            'plate' => 'H 2222 BB',
            'color' => 'Putih',
            'is_primary' => false,
        ]);

        Sanctum::actingAs($customer);

        $this->deleteJson("/api/vehicles/{$primary->id}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('vehicles', ['id' => $primary->id]);
        $this->assertTrue((bool) $secondary->fresh()->is_primary);
    }
}
