<?php

namespace Tests\Feature;

use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Verification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WorkflowHardeningGuardsTest extends TestCase
{
    use RefreshDatabase;

    public function test_mitra_locked_for_overdue_commission_can_login_and_read_profile_while_manual_suspend_is_blocked(): void
    {
        $overdueMitra = User::factory()->create([
            'role' => 'mitra',
            'email' => 'overdue-mitra@mogokin.test',
            'password' => Hash::make('password123'),
            'is_active' => false,
            'suspend_reason' => 'Tunggakan komisi bulanan',
        ]);

        $loginRes = $this->postJson('/api/login', [
            'email' => 'overdue-mitra@mogokin.test',
            'password' => 'password123',
        ])->assertOk();

        $token = $loginRes->json('data.token');
        $this->assertNotEmpty($token);

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/profile')
            ->assertOk();

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/mitra/earnings')
            ->assertForbidden();

        $manualSuspended = User::factory()->create([
            'role' => 'mitra',
            'email' => 'manual-suspend@mogokin.test',
            'password' => Hash::make('password123'),
            'is_active' => false,
            'suspend_reason' => 'Pelanggaran SOP',
        ]);

        $this->postJson('/api/login', [
            'email' => $manualSuspended->email,
            'password' => 'password123',
        ])->assertForbidden();
    }

    public function test_unverified_mitra_cannot_go_online_but_can_go_offline(): void
    {
        $pendingMitra = User::factory()->create([
            'role' => 'mitra',
            'is_active' => true,
            'is_online' => false,
        ]);

        Verification::create([
            'user_id' => $pendingMitra->id,
            'id_card_number' => '3374019999888877',
            'id_card_photo' => 'verifications/ktp.jpg',
            'workshop_photo' => 'verifications/workshop.jpg',
            'verification_status' => 'pending',
        ]);

        Sanctum::actingAs($pendingMitra);

        $this->patchJson('/api/mitra/status', ['is_online' => true])
            ->assertForbidden()
            ->assertJsonPath('code', 'mitra_unverified');

        $this->patchJson('/api/mitra/status', ['is_online' => false])
            ->assertOk()
            ->assertJsonPath('data.is_online', false);
    }

    public function test_chat_messages_are_rejected_for_non_active_order_statuses(): void
    {
        $customer = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $mitra = User::factory()->create(['role' => 'mitra', 'is_active' => true]);
        $vehicle = Vehicle::create([
            'user_id' => $customer->id,
            'name' => 'Yamaha NMAX',
            'plate' => 'H 7777 XY',
            'color' => 'Putih',
            'is_primary' => true,
        ]);

        $order = ServiceRequest::create([
            'service_code' => 'MGN-20261126-7777',
            'user_id' => $customer->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'problem_description' => 'Ban bocor',
            'pickup_address' => 'Jl. Pandanaran',
            'pickup_latitude' => -6.98,
            'pickup_longitude' => 110.41,
            'call_fee' => 5000,
            'service_fee' => 25000,
            'total_amount' => 30000,
        ]);

        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'selesai',
            'is_active' => true,
            'status_at' => now(),
            'notes' => 'Pesanan selesai',
        ]);

        Sanctum::actingAs($customer);

        $this->postJson("/api/service-requests/{$order->id}/messages", [
            'body' => 'Halo masih bisa chat?',
        ])->assertStatus(422);

        $this->getJson("/api/service-requests/{$order->id}/messages")
            ->assertOk();
    }
}
