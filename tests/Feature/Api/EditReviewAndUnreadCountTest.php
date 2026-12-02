<?php

namespace Tests\Feature\Api;

use App\Models\OrderMessage;
use App\Models\Review;
use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class EditReviewAndUnreadCountTest extends TestCase
{
    use RefreshDatabase;

    private function createOrderFixture(string $status = 'selesai', ?\Carbon\Carbon $statusAt = null): array
    {
        $user = User::create([
            'name' => 'Pengendara Uji',
            'email' => 'rider.editreview@mogokin.id',
            'password' => Hash::make('password123'),
            'role' => 'user',
            'is_active' => true,
        ]);

        $mitra = User::create([
            'name' => 'Montir Uji',
            'email' => 'mitra.editreview@mogokin.id',
            'password' => Hash::make('password123'),
            'role' => 'mitra',
            'workshop_name' => 'Bengkel Uji',
            'is_active' => true,
            'is_online' => true,
        ]);

        $vehicle = Vehicle::create([
            'user_id' => $user->id,
            'name' => 'Honda Vario 160',
            'plate' => 'H 1234 AB',
            'color' => 'Hitam',
            'is_primary' => true,
        ]);

        $order = ServiceRequest::create([
            'service_code' => 'MGN-20261203-9001',
            'user_id' => $user->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'problem_description' => 'Ban belakang bocor',
            'pickup_address' => 'Jl. Pandanaran No. 1, Semarang',
            'pickup_latitude' => -6.9825,
            'pickup_longitude' => 110.4150,
            'call_fee' => 10000,
            'service_fee' => 25000,
            'total_amount' => 35000,
        ]);

        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => $status,
            'is_active' => true,
            'status_at' => $statusAt ?? now(),
            'notes' => 'Status uji',
        ]);

        return [$user, $mitra, $order];
    }

    public function test_user_can_edit_review_within_24_hours(): void
    {
        [$user, , $order] = $this->createOrderFixture('selesai', now()->subHours(2));

        Review::create([
            'service_request_id' => $order->id,
            'user_id' => $user->id,
            'rating' => 4,
            'comment' => 'Bagus',
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->putJson("/api/service-requests/{$order->id}/review", [
                'rating' => 5,
                'comment' => 'Cepat Tanggap - Mantap sekali!',
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.rating', 5)
            ->assertJsonPath('data.comment', 'Cepat Tanggap - Mantap sekali!');
    }

    public function test_user_cannot_edit_review_after_24_hours(): void
    {
        [$user, , $order] = $this->createOrderFixture('selesai', now()->subHours(25));

        Review::create([
            'service_request_id' => $order->id,
            'user_id' => $user->id,
            'rating' => 4,
            'comment' => 'Bagus',
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->putJson("/api/service-requests/{$order->id}/review", [
                'rating' => 5,
                'comment' => 'Sudah lewat batas waktu',
            ]);

        $response->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_order_detail_returns_two_way_unread_messages_count(): void
    {
        [$user, $mitra, $order] = $this->createOrderFixture('menuju_lokasi', now());

        // Mitra mengirim 2 pesan ke User
        OrderMessage::create([
            'service_request_id' => $order->id,
            'sender_id' => $mitra->id,
            'body' => 'Saya sedang menuju lokasi.',
            'read_at' => null,
        ]);
        OrderMessage::create([
            'service_request_id' => $order->id,
            'sender_id' => $mitra->id,
            'body' => 'Estimasi 5 menit lagi sampai.',
            'read_at' => null,
        ]);

        // User melihat unread_messages_count = 2, Mitra melihat 0
        $this->actingAs($user, 'sanctum')
            ->getJson("/api/service-requests/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.unread_messages_count', 2);

        $this->actingAs($mitra, 'sanctum')
            ->getJson("/api/service-requests/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.unread_messages_count', 0);

        // User membuka chat -> pesan dari Mitra otomatis terbaca
        $this->actingAs($user, 'sanctum')
            ->getJson("/api/service-requests/{$order->id}/messages")
            ->assertOk();

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/service-requests/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.unread_messages_count', 0);

        // User membalas -> Mitra kini melihat unread_messages_count = 1
        OrderMessage::create([
            'service_request_id' => $order->id,
            'sender_id' => $user->id,
            'body' => 'Siap bang, saya tunggu di depan warung.',
            'read_at' => null,
        ]);

        $this->actingAs($mitra, 'sanctum')
            ->getJson("/api/service-requests/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.unread_messages_count', 1);
    }
}
