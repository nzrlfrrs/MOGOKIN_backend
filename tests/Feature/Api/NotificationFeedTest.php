<?php

namespace Tests\Feature\Api;

use App\Models\MitraCommissionInvoice;
use App\Models\OrderMessage;
use App\Models\Payment;
use App\Models\Review;
use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class NotificationFeedTest extends TestCase
{
    use RefreshDatabase;

    private function createActorsAndVehicle(): array
    {
        $user = User::create([
            'name' => 'Raka Pengendara',
            'email' => 'user.notif@mogokin.id',
            'phone' => '081230001111',
            'password' => Hash::make('password123'),
            'role' => 'user',
            'is_active' => true,
        ]);

        $mitra = User::create([
            'name' => 'Budi Montir',
            'email' => 'mitra.notif@mogokin.id',
            'phone' => '081230002222',
            'password' => Hash::make('password123'),
            'role' => 'mitra',
            'workshop_name' => 'Bengkel Maju Jaya',
            'is_active' => true,
            'is_online' => true,
        ]);

        $vehicle = Vehicle::create([
            'user_id' => $user->id,
            'name' => 'Yamaha NMAX',
            'plate' => 'H 8899 XY',
            'color' => 'Putih',
            'is_primary' => true,
        ]);

        return [$user, $mitra, $vehicle];
    }

    public function test_user_notifications_requires_user_role_and_returns_sorted_feed_with_read_actions(): void
    {
        [$user, $mitra, $vehicle] = $this->createActorsAndVehicle();

        $this->actingAs($mitra, 'sanctum')
            ->getJson('/api/notifications')
            ->assertStatus(403);

        $order = ServiceRequest::create([
            'service_code' => 'MGN-20261204-0801',
            'user_id' => $user->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'problem_description' => 'Ban belakang bocor',
            'pickup_address' => 'Jl. Pemuda No. 1, Semarang',
            'pickup_latitude' => -6.9825,
            'pickup_longitude' => 110.4150,
            'call_fee' => 10000,
            'service_fee' => 25000,
            'total_amount' => 35000,
        ]);

        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'selesai',
            'is_active' => true,
            'status_at' => now()->subMinutes(10),
            'notes' => 'Pesanan selesai ditangani.',
        ]);

        Payment::create([
            'service_request_id' => $order->id,
            'amount' => 35000,
            'platform_fee' => 3500,
            'mitra_earnings' => 31500,
            'payment_method' => 'qris',
            'payment_status' => 'paid',
            'paid_at' => now()->subMinutes(5),
        ]);

        OrderMessage::create([
            'service_request_id' => $order->id,
            'sender_id' => $mitra->id,
            'body' => 'Terima kasih sudah menggunakan layanan kami.',
            'read_at' => null,
            'created_at' => now()->subMinute(),
        ]);

        $res = $this->actingAs($user, 'sanctum')
            ->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('success', true);

        $notifications = $res->json('data.notifications');
        $types = collect($notifications)->pluck('type')->all();

        $this->assertContains('order_status', $types);
        $this->assertContains('payment_confirmed', $types);
        $this->assertContains('review_prompt', $types);
        $this->assertContains('chat_message', $types);
        $this->assertSame('chat_message', $notifications[0]['type']);
        $this->assertSame((string) $order->id, $notifications[0]['order_id']);
        $this->assertSame('order', $notifications[0]['category']);
        $this->assertTrue($notifications[0]['is_unread']);

        $initialUnread = (int) $res->json('data.unread_count');
        $this->assertSame(count($notifications), $initialUnread);

        $firstId = $notifications[0]['id'];
        $this->actingAs($user, 'sanctum')
            ->patchJson("/api/notifications/{$firstId}/read")
            ->assertOk()
            ->assertJsonPath('data.unread_count', $initialUnread - 1);

        $this->actingAs($user, 'sanctum')
            ->patchJson('/api/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0);
    }

    public function test_mitra_notifications_includes_review_received_and_commission_items(): void
    {
        [$user, $mitra, $vehicle] = $this->createActorsAndVehicle();

        $order = ServiceRequest::create([
            'service_code' => 'MGN-20261204-0802',
            'user_id' => $user->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'aki_mati',
            'problem_description' => 'Aki soak',
            'pickup_address' => 'Jl. Pandanaran No. 9, Semarang',
            'pickup_latitude' => -6.9830,
            'pickup_longitude' => 110.4155,
            'call_fee' => 10000,
            'service_fee' => 50000,
            'total_amount' => 60000,
        ]);

        Review::create([
            'service_request_id' => $order->id,
            'user_id' => $user->id,
            'rating' => 5,
            'comment' => 'Montir sangat ramah dan cepat!',
        ]);

        MitraCommissionInvoice::create([
            'mitra_id' => $mitra->id,
            'period_month' => '2026-10',
            'total_orders' => 10,
            'total_revenue' => 500000,
            'commission_amount' => 50000,
            'due_date' => now('Asia/Jakarta')->subMonth()->toDateString(),
            'status' => MitraCommissionInvoice::STATUS_PAID,
            'paid_at' => now()->subDays(2),
        ]);

        MitraCommissionInvoice::create([
            'mitra_id' => $mitra->id,
            'period_month' => '2026-11',
            'total_orders' => 8,
            'total_revenue' => 400000,
            'commission_amount' => 40000,
            'due_date' => now('Asia/Jakarta')->addDays(5)->toDateString(),
            'status' => MitraCommissionInvoice::STATUS_UNPAID,
        ]);

        $res = $this->actingAs($mitra, 'sanctum')
            ->getJson('/api/mitra/notifications')
            ->assertOk()
            ->assertJsonPath('success', true);

        $notifications = collect($res->json('data.notifications'));

        $reviewItem = $notifications->firstWhere('type', 'review_received');
        $this->assertNotNull($reviewItem);
        $this->assertSame('account', $reviewItem['category']);
        $this->assertSame((string) $order->id, $reviewItem['order_id']);
        $this->assertStringContainsString('5', $reviewItem['title']);

        $settledItem = $notifications->firstWhere('type', 'commission_settled');
        $this->assertNotNull($settledItem);
        $this->assertSame('finance', $settledItem['category']);

        $warningItem = $notifications->firstWhere('type', 'commission_warning');
        $this->assertNotNull($warningItem);
        $this->assertSame('finance', $warningItem['category']);
    }
}
