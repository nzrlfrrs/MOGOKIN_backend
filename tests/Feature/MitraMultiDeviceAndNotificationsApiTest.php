<?php

namespace Tests\Feature;

use App\Models\MitraCommissionInvoice;
use App\Models\OrderMessage;
use App\Models\Payment;
use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Verification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MitraMultiDeviceAndNotificationsApiTest extends TestCase
{
    use RefreshDatabase;

    private function createMitra(bool $approved = true, bool $online = true): User
    {
        $mitra = User::create([
            'name' => 'Bengkel Sinar Jaya',
            'email' => 'mitra-multi@mogokin.id',
            'password' => Hash::make('password123'),
            'role' => 'mitra',
            'phone' => '081234567890',
            'workshop_name' => 'Bengkel Sinar Jaya',
            'workshop_address' => 'Jl. Pandanaran No. 12, Semarang',
            'latitude' => -6.9895,
            'longitude' => 110.4225,
            'is_active' => true,
            'is_online' => $online,
        ]);

        Verification::create([
            'user_id' => $mitra->id,
            'id_card_number' => '3374011234567890',
            'id_card_photo' => 'verifications/ktp.jpg',
            'workshop_photo' => 'verifications/bengkel.jpg',
            'verification_status' => $approved ? 'approved' : 'pending',
            'verified_at' => $approved ? now()->subMinutes(5) : null,
        ]);

        return $mitra;
    }

    private function createRiderWithVehicle(): array
    {
        $rider = User::create([
            'name' => 'Jizdan',
            'email' => 'rider-multi@mogokin.id',
            'password' => Hash::make('password123'),
            'role' => 'user',
            'phone' => '081299998888',
            'is_active' => true,
        ]);

        $vehicle = Vehicle::create([
            'user_id' => $rider->id,
            'name' => 'Honda Vario 160',
            'plate' => 'H 4821 TGH',
            'color' => 'Hitam',
            'is_primary' => true,
        ]);

        return [$rider, $vehicle];
    }

    public function test_login_supports_up_to_three_devices_and_revokes_oldest_fifo(): void
    {
        $mitra = $this->createMitra();

        $t1 = $this->postJson('/api/login', [
            'email' => $mitra->email,
            'password' => 'password123',
            'device_name' => 'Redmi Note 12',
        ])->assertOk()->json('data.token');

        $t2 = $this->postJson('/api/login', [
            'email' => $mitra->email,
            'password' => 'password123',
            'device_name' => 'Infinix X690B',
        ])->assertOk()->json('data.token');

        $t3 = $this->postJson('/api/login', [
            'email' => $mitra->email,
            'password' => 'password123',
            'device_name' => 'Poco F5',
        ])->assertOk()->json('data.token');

        $this->assertSame(3, $mitra->tokens()->count());

        // Semua 3 perangkat tetap valid secara bersamaan
        foreach ([$t1, $t2, $t3] as $token) {
            $this->app['auth']->forgetGuards();
            $this->withHeader('Authorization', 'Bearer ' . $token)
                ->getJson('/api/profile')
                ->assertOk()
                ->assertJsonPath('data.email', $mitra->email);
        }

        // Perangkat ke-4 login -> perangkat paling lama (t1) dicabut otomatis (FIFO)
        $t4 = $this->postJson('/api/login', [
            'email' => $mitra->email,
            'password' => 'password123',
            'device_name' => 'Samsung A55',
        ])->assertOk()->json('data.token');

        $this->assertSame(3, $mitra->tokens()->count());

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $t1)
            ->getJson('/api/profile')
            ->assertUnauthorized();

        foreach ([$t2, $t3, $t4] as $token) {
            $this->app['auth']->forgetGuards();
            $this->withHeader('Authorization', 'Bearer ' . $token)
                ->getJson('/api/profile')
                ->assertOk();
        }
    }

    public function test_verify_otp_also_enforces_three_device_fifo_limit(): void
    {
        $mitra = $this->createMitra();

        $t1 = $this->postJson('/api/login', [
            'email' => $mitra->email,
            'password' => 'password123',
        ])->assertOk()->json('data.token');
        $this->postJson('/api/login', [
            'email' => $mitra->email,
            'password' => 'password123',
        ])->assertOk();
        $this->postJson('/api/login', [
            'email' => $mitra->email,
            'password' => 'password123',
        ])->assertOk();

        Cache::put('otp_' . $mitra->email, [
            'code' => '654321',
            'attempts' => 0,
        ], now()->addMinutes(5));

        $tOtp = $this->postJson('/api/otp/verify', [
            'email' => $mitra->email,
            'code' => '654321',
        ])->assertOk()->json('data.token');

        $this->assertSame(3, $mitra->tokens()->count());

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $t1)
            ->getJson('/api/profile')
            ->assertUnauthorized();

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $tOtp)
            ->getJson('/api/profile')
            ->assertOk();
    }

    public function test_profile_and_active_endpoint_sync_mitra_online_status_and_active_order_across_devices(): void
    {
        $mitra = $this->createMitra(true, true);
        [$rider, $vehicle] = $this->createRiderWithVehicle();

        $device1 = $this->postJson('/api/login', [
            'email' => $mitra->email,
            'password' => 'password123',
        ])->assertOk()->json('data.token');

        $device2 = $this->postJson('/api/login', [
            'email' => $mitra->email,
            'password' => 'password123',
        ])->assertOk()->json('data.token');

        // Awalnya belum ada order aktif
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $device2)
            ->getJson('/api/mitra/orders/active')
            ->assertOk()
            ->assertJsonPath('data.is_online', true)
            ->assertJsonPath('data.active_order', null);

        // Buat order darurat lalu perangkat 1 menerima order
        $order = ServiceRequest::create([
            'service_code' => 'MGN-20261125-0101',
            'user_id' => $rider->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'problem_description' => 'Ban belakang bocor di jalan',
            'pickup_address' => 'Jl. Pandanaran No. 58, Semarang',
            'pickup_latitude' => -6.9895,
            'pickup_longitude' => 110.4225,
            'call_fee' => 15000,
            'service_fee' => 0,
            'total_amount' => 15000,
        ]);

        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'mencari_montir',
            'is_active' => true,
            'status_at' => now(),
        ]);

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $device1)
            ->postJson("/api/mitra/orders/{$order->id}/accept")
            ->assertOk();

        // Perangkat 1 juga ubah status daring -> luring
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $device1)
            ->patchJson('/api/mitra/status', ['is_online' => false])
            ->assertOk();

        // Perangkat 2 langsung melihat status luring terbaru & order aktif lewat /api/mitra/orders/active dan /api/profile
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $device2)
            ->getJson('/api/mitra/orders/active')
            ->assertOk()
            ->assertJsonPath('data.is_online', false)
            ->assertJsonPath('data.active_order.id', $order->id)
            ->assertJsonPath('data.active_order.service_code', 'MGN-20261125-0101');

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $device2)
            ->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('data.is_online', false)
            ->assertJsonPath('data.active_order.id', $order->id);

        // Role pengendara ditolak pada /api/mitra/orders/active
        $riderToken = $rider->createToken('rider')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $riderToken)
            ->getJson('/api/mitra/orders/active')
            ->assertForbidden();
    }

    public function test_mitra_notifications_list_and_mark_read_flow(): void
    {
        $mitra = $this->createMitra(true, true);
        [$rider, $vehicle] = $this->createRiderWithVehicle();
        $mitraToken = $mitra->createToken('mitra_device')->plainTextToken;

        // 1) Order terbuka (order_incoming)
        $incomingOrder = ServiceRequest::create([
            'service_code' => 'MGN-20261125-0201',
            'user_id' => $rider->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'aki_mati',
            'problem_description' => 'Aki drop tidak bisa distarter',
            'pickup_address' => 'Jl. Pemuda No. 10, Semarang',
            'pickup_latitude' => -6.985,
            'pickup_longitude' => 110.415,
            'call_fee' => 15000,
            'service_fee' => 0,
            'total_amount' => 15000,
        ]);
        ServiceStatusLog::create([
            'service_request_id' => $incomingOrder->id,
            'status' => 'mencari_montir',
            'is_active' => true,
            'status_at' => now()->subMinute(),
        ]);

        // 2) Order lunas (payment_received)
        $paidOrder = ServiceRequest::create([
            'service_code' => 'MGN-20261125-0202',
            'user_id' => $rider->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'problem_description' => 'Tambal ban tubeless',
            'pickup_address' => 'Jl. Pandanaran, Semarang',
            'pickup_latitude' => -6.9895,
            'pickup_longitude' => 110.4225,
            'call_fee' => 15000,
            'service_fee' => 35000,
            'total_amount' => 50000,
        ]);
        Payment::create([
            'service_request_id' => $paidOrder->id,
            'amount' => 50000,
            'platform_fee' => 5000,
            'mitra_earnings' => 45000,
            'payment_method' => 'qris',
            'payment_status' => 'paid',
            'paid_at' => now()->subSeconds(30),
        ]);

        $response = $this->withHeader('Authorization', 'Bearer ' . $mitraToken)
            ->getJson('/api/mitra/notifications')
            ->assertOk()
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'unread_count',
                    'read_at',
                    'notifications' => [
                        '*' => ['id', 'type', 'title', 'body', 'is_read', 'created_at'],
                    ],
                ],
            ]);

        $notifications = $response->json('data.notifications');
        $types = collect($notifications)->pluck('type')->all();
        $this->assertContains('order_incoming', $types);
        $this->assertContains('payment_received', $types);
        $this->assertContains('verification_status', $types);
        $this->assertGreaterThanOrEqual(3, $response->json('data.unread_count'));

        // Tandai semua sudah terbaca
        $this->withHeader('Authorization', 'Bearer ' . $mitraToken)
            ->patchJson('/api/mitra/notifications/read')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0);

        $this->withHeader('Authorization', 'Bearer ' . $mitraToken)
            ->getJson('/api/mitra/notifications')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0);

        // Pengendara tidak boleh akses endpoint notifikasi mitra
        $riderToken = $rider->createToken('rider')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $riderToken)
            ->getJson('/api/mitra/notifications')
            ->assertForbidden();
        $this->withHeader('Authorization', 'Bearer ' . $riderToken)
            ->patchJson('/api/mitra/notifications/read')
            ->assertForbidden();
    }

    public function test_notifications_format_transfer_bank_cleanly_group_chats_and_expose_deeplink_metadata(): void
    {
        $mitra = $this->createMitra(true, true);
        [$rider, $vehicle] = $this->createRiderWithVehicle();
        $mitraToken = $mitra->createToken('mitra_device')->plainTextToken;
        $riderToken = $rider->createToken('rider_device')->plainTextToken;

        $order = ServiceRequest::create([
            'service_code' => 'MGN-20261206-0301',
            'user_id' => $rider->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'problem_description' => 'Ban belakang bocor.',
            'pickup_address' => 'Jl. Pandanaran, Semarang',
            'pickup_latitude' => -6.9895,
            'pickup_longitude' => 110.4225,
            'call_fee' => 10000,
            'service_fee' => 25000,
            'total_amount' => 35000,
        ]);

        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'selesai',
            'is_active' => true,
            'status_at' => now()->subSeconds(40),
            'notes' => 'Pembayaran lunas via TRANSFER_BANK. Pesanan servis selesai.',
        ]);

        Payment::create([
            'service_request_id' => $order->id,
            'amount' => 35000,
            'platform_fee' => 3500,
            'mitra_earnings' => 31500,
            'payment_method' => 'transfer_bank',
            'payment_status' => 'paid',
            'paid_at' => now()->subSeconds(30),
        ]);

        // 2 pesan belum dibaca per order harus dikelompokkan jadi tepat 1 entri per role
        OrderMessage::create([
            'service_request_id' => $order->id,
            'sender_id' => $mitra->id,
            'body' => 'Halo kak, saya sudah berangkat.',
            'read_at' => null,
            'created_at' => now()->subSeconds(20),
        ]);
        OrderMessage::create([
            'service_request_id' => $order->id,
            'sender_id' => $mitra->id,
            'body' => 'Mohon share patokan gang ya.',
            'read_at' => null,
            'created_at' => now()->subSeconds(10),
        ]);
        OrderMessage::create([
            'service_request_id' => $order->id,
            'sender_id' => $rider->id,
            'body' => 'Siap mas, sebelah warung biru.',
            'read_at' => null,
            'created_at' => now()->subSeconds(8),
        ]);
        OrderMessage::create([
            'service_request_id' => $order->id,
            'sender_id' => $rider->id,
            'body' => 'Saya sudah tunggu di depan.',
            'read_at' => null,
            'created_at' => now()->subSeconds(5),
        ]);

        $invoice = MitraCommissionInvoice::create([
            'mitra_id' => $mitra->id,
            'period_month' => '2026-12',
            'total_orders' => 1,
            'total_revenue' => 35000,
            'commission_amount' => 3500,
            'due_date' => now()->addDays(5)->toDateString(),
            'status' => MitraCommissionInvoice::STATUS_UNPAID,
        ]);

        // Cek feed Mitra
        $mitraResp = $this->withHeader('Authorization', 'Bearer ' . $mitraToken)
            ->getJson('/api/mitra/notifications')
            ->assertOk();

        $mitraItems = collect($mitraResp->json('data.notifications'));
        $mitraPayment = $mitraItems->firstWhere('type', 'payment_received');
        $this->assertNotNull($mitraPayment);
        $this->assertStringContainsString('Transfer Bank', $mitraPayment['body']);
        $this->assertStringNotContainsString('TRANSFER_BANK', $mitraPayment['body']);
        $this->assertSame('selesai', $mitraPayment['order_status']);

        $mitraChats = $mitraItems->where('type', 'chat_message')->values();
        $this->assertCount(1, $mitraChats);
        $this->assertStringContainsString('(2 pesan baru)', $mitraChats[0]['body']);
        $this->assertSame('selesai', $mitraChats[0]['order_status']);

        $mitraComm = $mitraItems->firstWhere('type', 'commission_warning');
        $this->assertSame((string) $invoice->id, $mitraComm['invoice_id']);

        // Cek feed User
        $this->app['auth']->forgetGuards();
        $userResp = $this->withHeader('Authorization', 'Bearer ' . $riderToken)
            ->getJson('/api/notifications')
            ->assertOk();

        $userItems = collect($userResp->json('data.notifications'));
        $userPayment = $userItems->firstWhere('type', 'payment_confirmed');
        $this->assertNotNull($userPayment);
        $this->assertStringContainsString('Transfer Bank', $userPayment['body']);
        $this->assertStringNotContainsString('TRANSFER_BANK', $userPayment['body']);
        $this->assertSame('selesai', $userPayment['order_status']);

        $userStatus = $userItems->firstWhere('type', 'order_status');
        $this->assertStringNotContainsString('TRANSFER_BANK', $userStatus['body']);

        $userChats = $userItems->where('type', 'chat_message')->values();
        $this->assertCount(1, $userChats);
        $this->assertStringContainsString('(2 pesan baru)', $userChats[0]['body']);
        $this->assertSame('selesai', $userChats[0]['order_status']);
    }
}
