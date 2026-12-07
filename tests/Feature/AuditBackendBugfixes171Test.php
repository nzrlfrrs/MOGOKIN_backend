<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\MitraCommissionInvoice;
use App\Models\Payment;
use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Verification;
use App\Services\CallFeePricingService;
use App\Services\CommissionBillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuditBackendBugfixes171Test extends TestCase
{
    use RefreshDatabase;

    private function createApprovedMitra(array $overrides = []): User
    {
        $mitra = User::factory()->create(array_merge([
            'role' => 'mitra',
            'is_active' => true,
            'is_online' => true,
            'latitude' => -6.9900,
            'longitude' => 110.4200,
            'password' => Hash::make('password123'),
        ], $overrides));

        Verification::create([
            'user_id' => $mitra->id,
            'id_card_number' => '337401' . str_pad((string) $mitra->id, 10, '0', STR_PAD_LEFT),
            'verification_status' => 'approved',
            'verified_at' => now(),
        ]);

        return $mitra;
    }

    public function test_store_inspection_rejects_zero_total_amount_to_prevent_order_deadlock(): void
    {
        $mitra = $this->createApprovedMitra();
        $rider = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $vehicle = Vehicle::create([
            'user_id' => $rider->id,
            'name' => 'Honda Vario 125',
            'plate' => 'H 1711 AB',
        ]);

        AppSetting::updateOrCreate(['key' => CallFeePricingService::KEY_BASE_FEE], ['value' => '0']);
        AppSetting::updateOrCreate(['key' => CallFeePricingService::KEY_PER_KM_RATE], ['value' => '0']);
        Cache::forget(CallFeePricingService::CACHE_KEY);

        $order = ServiceRequest::create([
            'service_code' => 'MGN-20261207-0171',
            'user_id' => $rider->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'problem_description' => 'Ban bocor',
            'pickup_address' => 'Jl. Pandanaran',
            'pickup_latitude' => -6.9900,
            'pickup_longitude' => 110.4200,
            'call_fee' => 0,
            'service_fee' => 0,
            'total_amount' => 0,
        ]);

        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'inspeksi',
            'is_active' => true,
            'status_at' => now(),
        ]);

        $response = $this->actingAs($mitra, 'sanctum')
            ->postJson("/api/mitra/orders/{$order->id}/inspection", [
                'diagnosis' => 'Cek ringan',
                'service_items' => [
                    ['item_name' => 'Cek gratis', 'item_price' => 0, 'quantity' => 1],
                ],
            ]);

        $response->assertStatus(422);
        $this->assertSame('inspeksi', $order->fresh()->activeStatusLog?->status);
    }

    public function test_commission_overdue_and_reject_do_not_overwrite_manual_admin_suspend_reason(): void
    {
        $manualReason = 'Pelanggaran berat: penipuan tarif';
        $mitra = $this->createApprovedMitra([
            'is_active' => false,
            'is_online' => false,
            'suspend_reason' => $manualReason,
            'suspended_by' => 'Admin Utama',
            'suspended_at' => now()->subDay(),
        ]);

        $invoice = MitraCommissionInvoice::create([
            'mitra_id' => $mitra->id,
            'period_month' => '2026-11',
            'total_orders' => 2,
            'total_revenue' => 200000,
            'commission_amount' => 20000,
            'due_date' => now('Asia/Jakarta')->subDays(2)->toDateString(),
            'status' => MitraCommissionInvoice::STATUS_UNPAID,
        ]);

        $billing = app(CommissionBillingService::class);
        $billing->enforceOverdue(now('Asia/Jakarta'));

        $mitra->refresh();
        $this->assertFalse($mitra->is_active);
        $this->assertSame($manualReason, $mitra->suspend_reason);
        $this->assertSame('Admin Utama', $mitra->suspended_by);

        // Reject pada invoice past-due juga tidak boleh menimpa alasan suspend manual Admin
        $invoice->update(['status' => MitraCommissionInvoice::STATUS_PENDING_REVIEW]);
        $billing->rejectPayment($invoice, 'Bukti buram');

        $mitra->refresh();
        $this->assertFalse($mitra->is_active);
        $this->assertSame($manualReason, $mitra->suspend_reason);

        // Approve pelunasan komisi tidak boleh mengaktifkan kembali akun yang disuspend manual Admin
        $admin = User::factory()->create(['role' => 'admin']);
        $billing->approvePayment($invoice->fresh(), $admin->id);

        $mitra->refresh();
        $this->assertFalse($mitra->is_active);
        $this->assertSame($manualReason, $mitra->suspend_reason);
    }

    public function test_logout_and_fifo_eviction_sync_user_fcm_token(): void
    {
        $user = User::factory()->create([
            'role' => 'user',
            'is_active' => true,
            'password' => Hash::make('password123'),
        ]);

        $login1 = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password123',
            'device_name' => 'device_1',
        ])->assertOk();
        $token1 = $login1->json('data.token');

        $this->withHeader('Authorization', "Bearer {$token1}")
            ->patchJson('/api/fcm-token', ['fcm_token' => 'fcm-token-dev-1'])
            ->assertOk();

        $this->assertSame('fcm-token-dev-1', $user->fresh()->fcm_token);

        // Logout satu-satunya perangkat -> users.fcm_token harus dibersihkan menjadi null
        $this->withHeader('Authorization', "Bearer {$token1}")
            ->postJson('/api/logout')
            ->assertOk();

        $this->assertNull($user->fresh()->fcm_token);

        // Login 3 perangkat lalu login perangkat ke-4 (FIFO eviction device_a)
        $tokens = [];
        for ($i = 1; $i <= 3; $i++) {
            $res = $this->postJson('/api/login', [
                'email' => $user->email,
                'password' => 'password123',
                'device_name' => "dev_{$i}",
            ])->assertOk();
            $tokens[$i] = $res->json('data.token');
        }
        // Set fcm_token hanya pada dev_1 (yang akan ter-evict saat login ke-4)
        $this->withHeader('Authorization', "Bearer {$tokens[1]}")
            ->patchJson('/api/fcm-token', ['fcm_token' => 'fcm-token-old-evicted'])
            ->assertOk();
        $this->assertSame('fcm-token-old-evicted', $user->fresh()->fcm_token);

        // Login perangkat ke-4 -> dev_1 ter-evict, users.fcm_token tidak boleh lagi berisi token dev_1
        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password123',
            'device_name' => 'dev_4',
        ])->assertOk();

        $this->assertNotSame('fcm-token-old-evicted', $user->fresh()->fcm_token);
    }

    public function test_mitra_notifications_filters_offline_far_and_includes_pending_confirmation_payment(): void
    {
        $mitra = $this->createApprovedMitra([
            'is_online' => true,
            'latitude' => -6.9900,
            'longitude' => 110.4200,
        ]);
        $rider = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $vehicle = Vehicle::create([
            'user_id' => $rider->id,
            'name' => 'Yamaha NMAX',
            'plate' => 'H 1712 CD',
        ]);

        // Order jauh (>15 km dari Semarang, mis. Solo) -> tidak boleh muncul di feed mitra
        $farOrder = ServiceRequest::create([
            'service_code' => 'MGN-20261207-FAR1',
            'user_id' => $rider->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'problem_description' => 'Ban bocor jauh',
            'pickup_address' => 'Surakarta',
            'pickup_latitude' => -7.5666,
            'pickup_longitude' => 110.8167,
            'call_fee' => 10000,
            'service_fee' => 0,
            'total_amount' => 10000,
        ]);
        ServiceStatusLog::create([
            'service_request_id' => $farOrder->id,
            'status' => 'mencari_montir',
            'is_active' => true,
            'status_at' => now(),
        ]);

        // Order dekat (<2 km) -> muncul saat online, hilang saat offline
        $nearOrder = ServiceRequest::create([
            'service_code' => 'MGN-20261207-NR01',
            'user_id' => $rider->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'aki_mati',
            'problem_description' => 'Aki drop dekat',
            'pickup_address' => 'Simpang Lima',
            'pickup_latitude' => -6.9905,
            'pickup_longitude' => 110.4220,
            'call_fee' => 10000,
            'service_fee' => 0,
            'total_amount' => 10000,
        ]);
        ServiceStatusLog::create([
            'service_request_id' => $nearOrder->id,
            'status' => 'mencari_montir',
            'is_active' => true,
            'status_at' => now(),
        ]);

        // Pembayaran pending_confirmation milik mitra -> harus muncul di feed
        $assignedOrder = ServiceRequest::create([
            'service_code' => 'MGN-20261207-PAY1',
            'user_id' => $rider->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'mesin_mogok',
            'problem_description' => 'Mogok',
            'pickup_address' => 'Tembalang',
            'pickup_latitude' => -7.0500,
            'pickup_longitude' => 110.4350,
            'call_fee' => 10000,
            'service_fee' => 40000,
            'total_amount' => 50000,
        ]);
        ServiceStatusLog::create([
            'service_request_id' => $assignedOrder->id,
            'status' => 'menunggu_pembayaran',
            'is_active' => true,
            'status_at' => now(),
        ]);
        Payment::create([
            'service_request_id' => $assignedOrder->id,
            'amount' => 50000,
            'platform_fee' => 5000,
            'mitra_earnings' => 45000,
            'payment_method' => 'transfer_bank',
            'payment_status' => 'pending_confirmation',
        ]);

        $onlineRes = $this->actingAs($mitra, 'sanctum')
            ->getJson('/api/mitra/notifications')
            ->assertOk();
        $ids = collect($onlineRes->json('data.notifications'))->pluck('id')->all();

        $this->assertContains("order_incoming_{$nearOrder->id}", $ids);
        $this->assertNotContains("order_incoming_{$farOrder->id}", $ids);
        $this->assertTrue(
            collect($onlineRes->json('data.notifications'))->contains('type', 'payment_submitted')
        );

        // Saat mitra offline, order_incoming tidak boleh muncul lagi
        $mitra->update(['is_online' => false]);
        $offlineRes = $this->actingAs($mitra, 'sanctum')
            ->getJson('/api/mitra/notifications')
            ->assertOk();
        $offlineIds = collect($offlineRes->json('data.notifications'))->pluck('id')->all();
        $this->assertNotContains("order_incoming_{$nearOrder->id}", $offlineIds);
    }
}
