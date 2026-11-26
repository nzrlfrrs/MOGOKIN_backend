<?php

namespace Tests\Feature;

use App\Models\Review;
use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Verification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MitraOrderHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        // Selesaikan order aktif seeder milik mitra agar test accept() dimulai dari kondisi mitra bebas order
        ServiceStatusLog::whereHas('serviceRequest', fn ($q) => $q->whereNotNull('mitra_id'))
            ->where('is_active', true)
            ->whereIn('status', ['diterima', 'menuju_lokasi', 'tiba', 'inspeksi', 'menunggu_pembayaran'])
            ->update(['status' => 'selesai']);
    }

    private function createOpenOrder(): ServiceRequest
    {
        $rider = User::where('email', 'user@mogokin.id')->firstOrFail();
        $vehicle = Vehicle::where('user_id', $rider->id)->firstOrFail();

        $order = ServiceRequest::create([
            'service_code' => 'MGN-TEST-' . rand(1000, 9999),
            'user_id' => $rider->id,
            'mitra_id' => null,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'problem_description' => 'Ban belakang bocor',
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
            'notes' => 'Mencari montir terdekat.',
        ]);

        return $order;
    }

    public function test_unapproved_or_inactive_mitra_cannot_access_nearby_or_accept(): void
    {
        $pendingMitra = User::where('email', 'mitra2@mogokin.id')->firstOrFail();
        $pendingToken = $pendingMitra->createToken('test')->plainTextToken;
        $order = $this->createOpenOrder();

        $this->withHeader('Authorization', 'Bearer ' . $pendingToken)
            ->getJson('/api/mitra/orders/nearby?latitude=-6.9895&longitude=110.4225')
            ->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer ' . $pendingToken)
            ->postJson("/api/mitra/orders/{$order->id}/accept")
            ->assertStatus(403);

        $approvedMitra = User::where('email', 'mitra@mogokin.id')->firstOrFail();
        $approvedMitra->update(['is_active' => false]);
        $inactiveToken = $approvedMitra->createToken('test')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $inactiveToken)
            ->getJson('/api/mitra/orders/nearby?latitude=-6.9895&longitude=110.4225')
            ->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer ' . $inactiveToken)
            ->postJson("/api/mitra/orders/{$order->id}/accept")
            ->assertStatus(403);
    }

    public function test_decline_rejects_already_accepted_order_without_overwriting_notes(): void
    {
        $mitra1 = User::where('email', 'mitra@mogokin.id')->firstOrFail();
        $mitra2 = User::where('email', 'mitra2@mogokin.id')->firstOrFail();
        $mitra2->latestVerification->update(['verification_status' => 'approved']);

        $token1 = $mitra1->createToken('m1')->plainTextToken;
        $token2 = $mitra2->createToken('m2')->plainTextToken;
        $order = $this->createOpenOrder();

        $this->withHeader('Authorization', 'Bearer ' . $token1)
            ->postJson("/api/mitra/orders/{$order->id}/accept")
            ->assertStatus(200);

        $originalNotes = $order->fresh()->activeStatusLog->notes;

        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer ' . $token2)
            ->postJson("/api/mitra/orders/{$order->id}/decline", ['reason' => 'Spam overwrite'])
            ->assertStatus(409);

        $this->assertEquals($originalNotes, $order->fresh()->activeStatusLog->notes);
    }

    public function test_update_status_and_inspection_cannot_resurrect_cancelled_order(): void
    {
        $mitra = User::where('email', 'mitra@mogokin.id')->firstOrFail();
        $rider = User::where('email', 'user@mogokin.id')->firstOrFail();
        $mitraToken = $mitra->createToken('m')->plainTextToken;
        $riderToken = $rider->createToken('r')->plainTextToken;

        $order = $this->createOpenOrder();

        $this->withHeader('Authorization', 'Bearer ' . $mitraToken)
            ->postJson("/api/mitra/orders/{$order->id}/accept")
            ->assertStatus(200);

        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer ' . $riderToken)
            ->postJson("/api/service-requests/{$order->id}/cancel", ['reason' => 'Batal'])
            ->assertStatus(200);

        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer ' . $mitraToken)
            ->patchJson("/api/mitra/orders/{$order->id}/status", ['status' => 'menuju_lokasi'])
            ->assertStatus(422);

        $this->withHeader('Authorization', 'Bearer ' . $mitraToken)
            ->postJson("/api/mitra/orders/{$order->id}/inspection", [
                'diagnosis' => 'Tes',
                'call_fee' => 15000,
                'service_items' => [
                    ['item_name' => 'Tambal ban', 'item_price' => 20000, 'quantity' => 1],
                ],
            ])
            ->assertStatus(422);

        $this->assertEquals('dibatalkan', $order->fresh()->activeStatusLog->status);
    }

    public function test_reupload_after_rejection_resets_created_at_and_prevents_auto_reject_loop(): void
    {
        Storage::fake('local');

        $mitra = User::where('email', 'mitra3@mogokin.id')->firstOrFail();
        $verification = $mitra->latestVerification;
        $verification->created_at = now()->subDays(10);
        $verification->verification_status = 'rejected';
        $verification->save();

        $token = $mitra->createToken('m3')->plainTextToken;
        $file = UploadedFile::fake()->create('ktp_ulang.jpg', 300, 'image/jpeg');

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/mitra/documents', [
                'type' => 'id_card',
                'file' => $file,
                'id_card_number' => $verification->id_card_number,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.verification_status', 'pending');

        Verification::autoRejectExpired();

        $verification->refresh();
        $this->assertEquals('pending', $verification->verification_status);
        $this->assertNull($verification->rejection_reason);
    }

    public function test_approve_rejects_pending_sentinel_and_reject_deactivates_approved_mitra(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();
        $mitra2 = User::where('email', 'mitra2@mogokin.id')->firstOrFail();
        $verification2 = $mitra2->latestVerification;
        $verification2->update(['workshop_photo' => 'pending']);

        $this->actingAs($admin, 'web')
            ->post("/admin/bengkel/{$verification2->id}/approve")
            ->assertRedirect("/admin/bengkel/{$verification2->id}")
            ->assertSessionHas('error');

        $this->assertEquals('pending', $verification2->fresh()->verification_status);

        $mitra1 = User::where('email', 'mitra@mogokin.id')->firstOrFail();
        $verification1 = $mitra1->latestVerification;
        $this->assertEquals('approved', $verification1->verification_status);

        $this->actingAs($admin, 'web')
            ->post("/admin/bengkel/{$verification1->id}/reject", [
                'rejection_reason' => 'Pelanggaran operasional serius.',
            ])
            ->assertRedirect("/admin/bengkel/{$verification1->id}");

        $mitra1->refresh();
        $this->assertFalse((bool) $mitra1->is_active);
        $this->assertFalse((bool) $mitra1->is_online);
    }

    public function test_post_profile_and_history_review_and_earnings_aggregates(): void
    {
        $rider = User::where('email', 'user@mogokin.id')->firstOrFail();
        $riderToken = $rider->createToken('r')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $riderToken)
            ->post('/api/profile', ['name' => 'Jizdan Updated'])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Jizdan Updated');

        $order = ServiceRequest::where('user_id', $rider->id)->firstOrFail();
        Review::updateOrCreate(
            ['service_request_id' => $order->id],
            ['user_id' => $rider->id, 'rating' => 5, 'comment' => 'Mantap!']
        );

        $historyResponse = $this->withHeader('Authorization', 'Bearer ' . $riderToken)
            ->getJson('/api/service-requests')
            ->assertStatus(200);

        $found = collect($historyResponse->json('data'))->firstWhere('id', $order->id);
        $this->assertNotNull($found['review'] ?? null);
        $this->assertEquals(5, $found['review']['rating']);

        $mitra = User::where('email', 'mitra@mogokin.id')->firstOrFail();
        $mitraToken = $mitra->createToken('m')->plainTextToken;

        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer ' . $mitraToken)
            ->getJson('/api/mitra/earnings')
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'transaction_count',
                    'total_earnings',
                    'today_earnings',
                    'monthly_earnings',
                    'recent_transactions',
                ],
            ]);
    }

    public function test_rider_cannot_create_second_order_while_ongoing_order_exists(): void
    {
        $rider = User::where('email', 'user2@mogokin.id')->firstOrFail();
        $mitra = User::where('email', 'mitra@mogokin.id')->firstOrFail();
        $vehicle = Vehicle::where('user_id', $rider->id)->first() ?? Vehicle::create([
            'user_id' => $rider->id,
            'vehicle_name' => 'Honda Beat',
            'plate_number' => 'H 2222 AA',
            'color' => 'Merah',
            'is_primary' => true,
        ]);

        // Pastikan tidak ada order aktif lain dari seeder untuk rider ini
        ServiceStatusLog::whereHas('serviceRequest', fn ($q) => $q->where('user_id', $rider->id))
            ->where('is_active', true)
            ->update(['status' => 'selesai']);

        $ongoing = ServiceRequest::create([
            'service_code' => 'MGN-ACTIVE-6301',
            'user_id' => $rider->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'problem_description' => 'Ban bocor aktif',
            'pickup_address' => 'Jl. Pandanaran',
            'pickup_latitude' => -6.9895,
            'pickup_longitude' => 110.4225,
            'call_fee' => 0,
            'service_fee' => 0,
            'total_amount' => 0,
        ]);
        ServiceStatusLog::create([
            'service_request_id' => $ongoing->id,
            'status' => 'menuju_lokasi',
            'is_active' => true,
            'status_at' => now(),
            'notes' => 'Montir sedang menuju lokasi.',
        ]);

        $token = $rider->createToken('rider_63')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/service-requests', [
                'vehicle_id' => $vehicle->id,
                'problem_type' => 'aki_mati',
                'problem_description' => 'Coba buat order ganda',
                'pickup_address' => 'Jl. Pemuda',
                'pickup_latitude' => -6.985,
                'pickup_longitude' => 110.415,
            ])
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data.active_order_id', $ongoing->id);
    }

    public function test_mitra_cannot_accept_second_order_while_handling_active_order(): void
    {
        $mitra = User::where('email', 'mitra@mogokin.id')->firstOrFail();

        // Bersihkan order aktif seeder milik mitra agar skenario terkontrol
        ServiceStatusLog::whereHas('serviceRequest', fn ($q) => $q->where('mitra_id', $mitra->id))
            ->where('is_active', true)
            ->update(['status' => 'selesai']);

        $order1 = $this->createOpenOrder();
        $order2 = $this->createOpenOrder();
        $token = $mitra->createToken('mitra_63')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/mitra/orders/{$order1->id}/accept")
            ->assertStatus(200);

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/mitra/orders/{$order2->id}/accept")
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data.active_order_id', $order1->id);

        $this->assertNull($order2->fresh()->mitra_id);
    }

    public function test_mitra_cannot_cancel_order_once_waiting_for_payment(): void
    {
        $mitra = User::where('email', 'mitra@mogokin.id')->firstOrFail();

        ServiceStatusLog::whereHas('serviceRequest', fn ($q) => $q->where('mitra_id', $mitra->id))
            ->where('is_active', true)
            ->update(['status' => 'selesai']);

        $order = $this->createOpenOrder();
        $order->update(['mitra_id' => $mitra->id]);
        ServiceStatusLog::where('service_request_id', $order->id)->update(['is_active' => false]);
        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'menunggu_pembayaran',
            'is_active' => true,
            'status_at' => now(),
            'notes' => 'Menunggu pembayaran dari pengendara.',
        ]);

        $token = $mitra->createToken('mitra_66')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->patchJson("/api/mitra/orders/{$order->id}/status", [
                'status' => 'dibatalkan',
                'notes' => 'Coba batal setelah inspeksi',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertEquals('menunggu_pembayaran', $order->fresh()->activeStatusLog->status);
    }
}
