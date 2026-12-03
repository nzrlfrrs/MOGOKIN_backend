<?php

namespace Tests\Feature\Api;

use App\Models\MitraCommissionInvoice;
use App\Models\OrderMessage;
use App\Models\Review;
use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Verification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MitraOverdueAndActiveOrderTest extends TestCase
{
    use RefreshDatabase;

    private function createVerifiedMitra(): User
    {
        $mitra = User::create([
            'name' => 'Montir Overdue',
            'email' => 'mitra.overdue@mogokin.id',
            'phone' => '081299990001',
            'password' => Hash::make('password123'),
            'role' => 'mitra',
            'workshop_name' => 'Bengkel Jaya',
            'workshop_address' => 'Jl. Pemuda No. 10, Semarang',
            'latitude' => -6.9825,
            'longitude' => 110.4150,
            'profile_photo' => 'profiles/mitra-overdue.jpg',
            'is_active' => true,
            'is_online' => true,
        ]);

        Verification::create([
            'user_id' => $mitra->id,
            'id_card_number' => '3374012345670001',
            'id_card_photo' => 'verifications/ktp.jpg',
            'workshop_photo' => 'verifications/workshop.jpg',
            'verification_status' => 'approved',
        ]);

        return $mitra;
    }

    private function createCustomerWithVehicle(): array
    {
        $customer = User::create([
            'name' => 'Pengendara Uji',
            'email' => 'user.overdue@mogokin.id',
            'phone' => '081299990002',
            'password' => Hash::make('password123'),
            'role' => 'user',
            'profile_photo' => 'profiles/user-overdue.jpg',
            'is_active' => true,
        ]);

        $vehicle = Vehicle::create([
            'user_id' => $customer->id,
            'name' => 'Honda Beat',
            'plate' => 'H 5678 CD',
            'color' => 'Merah',
            'is_primary' => true,
        ]);

        return [$customer, $vehicle];
    }

    public function test_overdue_mitra_is_blocked_from_nearby_accept_and_decline(): void
    {
        $mitra = $this->createVerifiedMitra();
        [$customer, $vehicle] = $this->createCustomerWithVehicle();

        MitraCommissionInvoice::create([
            'mitra_id' => $mitra->id,
            'period_month' => now('Asia/Jakarta')->subMonth()->format('Y-m'),
            'total_orders' => 5,
            'total_revenue' => 250000,
            'commission_amount' => 25000,
            'due_date' => now('Asia/Jakarta')->subDays(3)->toDateString(),
            'status' => MitraCommissionInvoice::STATUS_OVERDUE,
        ]);

        $order = ServiceRequest::create([
            'service_code' => 'MGN-20261203-1311',
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'problem_description' => 'Ban depan kempes',
            'pickup_address' => 'Jl. Pandanaran No. 5, Semarang',
            'pickup_latitude' => -6.9830,
            'pickup_longitude' => 110.4155,
            'call_fee' => 10000,
            'service_fee' => 0,
            'total_amount' => 10000,
        ]);

        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'mencari_montir',
            'is_active' => true,
            'status_at' => now(),
        ]);

        $this->actingAs($mitra, 'sanctum')
            ->getJson('/api/mitra/orders/nearby?latitude=-6.9825&longitude=110.4150')
            ->assertStatus(403)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'commission_overdue');

        $this->actingAs($mitra, 'sanctum')
            ->postJson("/api/mitra/orders/{$order->id}/accept")
            ->assertStatus(403)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'commission_overdue');

        $this->actingAs($mitra, 'sanctum')
            ->postJson("/api/mitra/orders/{$order->id}/decline", [
                'reason' => 'Sedang penuh',
            ])
            ->assertStatus(403)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'commission_overdue');
    }

    public function test_mitra_active_and_auth_me_return_unread_count_desc_logs_and_profile_photos(): void
    {
        $mitra = $this->createVerifiedMitra();
        [$customer, $vehicle] = $this->createCustomerWithVehicle();

        $order = ServiceRequest::create([
            'service_code' => 'MGN-20261203-1312',
            'user_id' => $customer->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'mogok_mesin',
            'problem_description' => 'Mesin mati mendadak',
            'pickup_address' => 'Jl. Ahmad Yani No. 20, Semarang',
            'pickup_latitude' => -6.9840,
            'pickup_longitude' => 110.4160,
            'call_fee' => 10000,
            'service_fee' => 0,
            'total_amount' => 10000,
        ]);

        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'diterima',
            'is_active' => false,
            'status_at' => now()->subMinutes(10),
        ]);

        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'menuju_lokasi',
            'is_active' => true,
            'status_at' => now()->subMinutes(2),
        ]);

        OrderMessage::create([
            'service_request_id' => $order->id,
            'sender_id' => $customer->id,
            'body' => 'Halo mas, posisi saya di dekat minimarket.',
            'read_at' => null,
        ]);

        OrderMessage::create([
            'service_request_id' => $order->id,
            'sender_id' => $customer->id,
            'body' => 'Motor warna merah ya.',
            'read_at' => null,
        ]);

        OrderMessage::create([
            'service_request_id' => $order->id,
            'sender_id' => $customer->id,
            'body' => 'Pesan lama yang sudah dibaca.',
            'read_at' => now()->subMinutes(5),
        ]);

        OrderMessage::create([
            'service_request_id' => $order->id,
            'sender_id' => $mitra->id,
            'body' => 'Baik, saya meluncur.',
            'read_at' => null,
        ]);

        $this->actingAs($mitra, 'sanctum')
            ->getJson('/api/mitra/orders/active')
            ->assertOk()
            ->assertJsonPath('data.active_order.id', $order->id)
            ->assertJsonPath('data.active_order.unread_messages_count', 2)
            ->assertJsonPath('data.active_order.status_logs.0.status', 'menuju_lokasi')
            ->assertJsonPath('data.active_order.status_logs.1.status', 'diterima')
            ->assertJsonPath('data.active_order.user.profile_photo', 'profiles/user-overdue.jpg')
            ->assertJsonPath('data.active_order.mitra.profile_photo', 'profiles/mitra-overdue.jpg');

        $this->actingAs($mitra, 'sanctum')
            ->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('data.active_order.id', $order->id)
            ->assertJsonPath('data.active_order.unread_messages_count', 2)
            ->assertJsonPath('data.active_order.status_logs.0.status', 'menuju_lokasi')
            ->assertJsonPath('data.active_order.status_logs.1.status', 'diterima')
            ->assertJsonPath('data.active_order.user.profile_photo', 'profiles/user-overdue.jpg')
            ->assertJsonPath('data.active_order.mitra.profile_photo', 'profiles/mitra-overdue.jpg');
    }

    public function test_public_mitra_list_excludes_overdue_mitra_and_aggregates_ratings(): void
    {
        $overdueMitra = $this->createVerifiedMitra();
        [$customer, $vehicle] = $this->createCustomerWithVehicle();

        MitraCommissionInvoice::create([
            'mitra_id' => $overdueMitra->id,
            'period_month' => now('Asia/Jakarta')->subMonth()->format('Y-m'),
            'total_orders' => 3,
            'total_revenue' => 150000,
            'commission_amount' => 15000,
            'due_date' => now('Asia/Jakarta')->subDays(2)->toDateString(),
            'status' => MitraCommissionInvoice::STATUS_OVERDUE,
        ]);

        $cleanMitra = User::create([
            'name' => 'Montir Lancar',
            'email' => 'mitra.clean@mogokin.id',
            'phone' => '081299990009',
            'password' => Hash::make('password123'),
            'role' => 'mitra',
            'workshop_name' => 'Bengkel Lancar',
            'workshop_address' => 'Jl. Majapahit No. 8, Semarang',
            'latitude' => -6.9900,
            'longitude' => 110.4300,
            'is_active' => true,
            'is_online' => true,
        ]);

        Verification::create([
            'user_id' => $cleanMitra->id,
            'id_card_number' => '3374012345670009',
            'id_card_photo' => 'verifications/ktp2.jpg',
            'workshop_photo' => 'verifications/workshop2.jpg',
            'verification_status' => 'approved',
        ]);

        $finishedOrder = ServiceRequest::create([
            'service_code' => 'MGN-20261203-1391',
            'user_id' => $customer->id,
            'mitra_id' => $cleanMitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'problem_description' => 'Tambal ban',
            'pickup_address' => 'Jl. Majapahit No. 1, Semarang',
            'pickup_latitude' => -6.9901,
            'pickup_longitude' => 110.4301,
            'call_fee' => 10000,
            'service_fee' => 20000,
            'total_amount' => 30000,
        ]);

        Review::create([
            'service_request_id' => $finishedOrder->id,
            'user_id' => $customer->id,
            'rating' => 5,
            'comment' => 'Mantap dan cepat',
        ]);

        $response = $this->getJson('/api/mitra?lat=-6.9900&lng=110.4300');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $cleanMitra->id)
            ->assertJsonPath('data.0.rating_count', 1)
            ->assertJsonPath('data.0.rating', 5);
    }

    public function test_store_service_request_rejects_overdue_preferred_mitra(): void
    {
        $overdueMitra = $this->createVerifiedMitra();
        [$customer, $vehicle] = $this->createCustomerWithVehicle();

        MitraCommissionInvoice::create([
            'mitra_id' => $overdueMitra->id,
            'period_month' => now('Asia/Jakarta')->subMonth()->format('Y-m'),
            'total_orders' => 2,
            'total_revenue' => 100000,
            'commission_amount' => 10000,
            'due_date' => now('Asia/Jakarta')->subDays(4)->toDateString(),
            'status' => MitraCommissionInvoice::STATUS_OVERDUE,
        ]);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/service-requests', [
                'vehicle_id' => $vehicle->id,
                'preferred_mitra_id' => $overdueMitra->id,
                'problem_type' => 'ban_bocor',
                'problem_description' => 'Ban belakang bocor',
                'pickup_address' => 'Jl. Pemuda No. 12, Semarang',
                'pickup_latitude' => -6.9825,
                'pickup_longitude' => 110.4150,
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['preferred_mitra_id']);
    }
}
