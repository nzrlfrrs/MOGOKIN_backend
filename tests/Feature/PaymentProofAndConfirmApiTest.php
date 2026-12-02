<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Verification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaymentProofAndConfirmApiTest extends TestCase
{
    use RefreshDatabase;

    private function createOrderFixture(): array
    {
        $rider = User::create([
            'name' => 'Pengendara Bayar',
            'email' => 'rider-pay@mogokin.id',
            'password' => Hash::make('password123'),
            'role' => 'user',
            'phone' => '081211112222',
            'is_active' => true,
        ]);

        $mitra = User::create([
            'name' => 'Montir Bayar',
            'email' => 'mitra-pay@mogokin.id',
            'password' => Hash::make('password123'),
            'role' => 'mitra',
            'phone' => '081233334444',
            'workshop_name' => 'Bengkel Konfirmasi',
            'workshop_address' => 'Jl. Pandanaran No. 5, Semarang',
            'latitude' => -6.9895,
            'longitude' => 110.4225,
            'is_active' => true,
            'is_online' => true,
            'qris_image' => 'mitra_qris/bengkel_konfirmasi.png',
            'bank_name' => 'Bank BRI',
            'bank_account_number' => '1234567890',
            'bank_account_holder' => 'Montir Bayar',
        ]);

        Verification::create([
            'user_id' => $mitra->id,
            'id_card_number' => '3374011234567899',
            'id_card_photo' => 'verifications/ktp.jpg',
            'workshop_photo' => 'verifications/bengkel.jpg',
            'verification_status' => 'approved',
            'verified_at' => now(),
        ]);

        $vehicle = Vehicle::create([
            'user_id' => $rider->id,
            'name' => 'Honda Vario 160',
            'plate' => 'H 4821 PAY',
            'color' => 'Hitam',
            'is_primary' => true,
        ]);

        $order = ServiceRequest::create([
            'service_code' => 'MGN-20261126-0001',
            'user_id' => $rider->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'problem_description' => 'Ban belakang bocor',
            'pickup_address' => 'Jl. Pandanaran No. 58, Semarang',
            'pickup_latitude' => -6.9895,
            'pickup_longitude' => 110.4225,
            'call_fee' => 20000,
            'service_fee' => 80000,
            'total_amount' => 100000,
        ]);

        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'menunggu_pembayaran',
            'is_active' => true,
            'status_at' => now(),
            'notes' => 'Menunggu pembayaran.',
        ]);

        return [$rider, $mitra, $order];
    }

    public function test_pending_payment_record_does_not_deadlock_with_409_and_can_be_paid(): void
    {
        [$rider, , $order] = $this->createOrderFixture();

        // Simulasikan record payment pending seperti data seeder MGN-20261019-0003
        Payment::create([
            'service_request_id' => $order->id,
            'payment_method' => 'qris',
            'payment_status' => 'pending',
            'amount' => 100000,
            'platform_fee' => 10000,
            'mitra_earnings' => 90000,
            'paid_at' => null,
        ]);

        $riderToken = $rider->createToken('rider')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $riderToken)
            ->postJson("/api/service-requests/{$order->id}/payment", [
                'payment_method' => 'tunai',
            ])
            ->assertCreated()
            ->assertJsonPath('data.payment_status', 'paid')
            ->assertJsonPath('data.payment_method', 'tunai');

        $this->assertSame(1, Payment::where('service_request_id', $order->id)->count());
        $this->assertSame('selesai', $order->fresh()->activeStatusLog->status);
    }

    public function test_qris_and_transfer_allow_optional_proof_and_mitra_confirms(): void
    {
        Storage::fake('public');
        [$rider, $mitra, $order] = $this->createOrderFixture();
        $riderToken = $rider->createToken('rider-no-proof')->plainTextToken;
        $mitraToken = $mitra->createToken('mitra-no-proof')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $riderToken)
            ->postJson("/api/service-requests/{$order->id}/payment", [
                'payment_method' => 'qris',
            ])
            ->assertCreated()
            ->assertJsonPath('data.payment_status', 'pending_confirmation')
            ->assertJsonPath('data.payment_method', 'qris')
            ->assertJsonPath('data.payment_proof', null);

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $mitraToken)
            ->postJson("/api/mitra/orders/{$order->id}/confirm-payment")
            ->assertOk()
            ->assertJsonPath('data.payment.payment_status', 'paid')
            ->assertJsonPath('data.active_status_log.status', 'selesai');
    }

    public function test_mitra_location_endpoint_updates_coordinates_without_changing_online_status(): void
    {
        [, $mitra] = $this->createOrderFixture();
        $mitra->update(['is_online' => false]);
        $mitraToken = $mitra->createToken('mitra-loc')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $mitraToken)
            ->patchJson('/api/mitra/location', [
                'latitude' => -7.012345,
                'longitude' => 110.456789,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_online', false);

        $mitra->refresh();
        $this->assertFalse((bool) $mitra->is_online);
        $this->assertEqualsWithDelta(-7.012345, (float) $mitra->latitude, 0.0001);
        $this->assertEqualsWithDelta(110.456789, (float) $mitra->longitude, 0.0001);
    }

    public function test_qris_and_transfer_require_proof_go_to_pending_confirmation_and_mitra_confirms(): void
    {
        Storage::fake('public');
        [$rider, $mitra, $order] = $this->createOrderFixture();
        $riderToken = $rider->createToken('rider')->plainTextToken;
        $mitraToken = $mitra->createToken('mitra')->plainTextToken;

        // 1. Dengan payment_proof gambar valid -> 201 pending_confirmation (order belum selesai)
        $onePxPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $proofFile = UploadedFile::fake()->createWithContent('bukti-qris.png', $onePxPng);
        $payRes = $this->withHeader('Authorization', 'Bearer ' . $riderToken)
            ->post("/api/service-requests/{$order->id}/payment", [
                'payment_method' => 'qris',
                'payment_proof' => $proofFile,
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.payment_status', 'pending_confirmation')
            ->assertJsonPath('data.payment_method', 'qris');

        $proofPath = $payRes->json('data.payment_proof');
        $this->assertNotEmpty($proofPath);
        Storage::disk('public')->assertExists($proofPath);
        $this->assertSame('menunggu_pembayaran', $order->fresh()->activeStatusLog->status);

        // 3. Submit ulang saat pending_confirmation -> 409
        $this->withHeader('Authorization', 'Bearer ' . $riderToken)
            ->post("/api/service-requests/{$order->id}/payment", [
                'payment_method' => 'qris',
                'payment_proof' => UploadedFile::fake()->createWithContent('bukti2.png', $onePxPng),
            ], ['Accept' => 'application/json'])
            ->assertStatus(409);

        // 4. Mitra lain ditolak 403 saat confirm-payment
        $otherMitra = User::create([
            'name' => 'Montir Lain',
            'email' => 'mitra-other-pay@mogokin.id',
            'password' => Hash::make('password123'),
            'role' => 'mitra',
            'is_active' => true,
        ]);
        $otherToken = $otherMitra->createToken('other')->plainTextToken;

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $otherToken)
            ->postJson("/api/mitra/orders/{$order->id}/confirm-payment")
            ->assertForbidden();

        // 5. Mitra yang ditugaskan mengonfirmasi pembayaran -> 200, status paid + order selesai + split 10/90
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $mitraToken)
            ->postJson("/api/mitra/orders/{$order->id}/confirm-payment")
            ->assertOk()
            ->assertJsonPath('data.payment.payment_status', 'paid')
            ->assertJsonPath('data.active_status_log.status', 'selesai');

        $payment = Payment::where('service_request_id', $order->id)->firstOrFail();
        $this->assertSame('paid', $payment->payment_status);
        $this->assertNotNull($payment->paid_at);
        $this->assertEquals(10000.0, (float) $payment->platform_fee);
        $this->assertEquals(90000.0, (float) $payment->mitra_earnings);

        // 6. Konfirmasi ganda -> 409
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $mitraToken)
            ->postJson("/api/mitra/orders/{$order->id}/confirm-payment")
            ->assertStatus(409);
    }

    public function test_admin_order_show_exposes_payment_proof_url(): void
    {
        [$rider, , $order] = $this->createOrderFixture();

        Payment::create([
            'service_request_id' => $order->id,
            'payment_method' => 'transfer_bank',
            'payment_status' => 'pending_confirmation',
            'payment_proof' => 'payment_proofs/sample.jpg',
            'amount' => 100000,
            'platform_fee' => 10000,
            'mitra_earnings' => 90000,
        ]);

        $admin = User::create([
            'name' => 'Admin Audit',
            'email' => 'admin-pay-audit@mogokin.id',
            'password' => Hash::make('password123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'web')
            ->get("/admin/orders/{$order->id}")
            ->assertOk()
            ->assertSee('payment_proofs\/sample.jpg', false);
    }
}
