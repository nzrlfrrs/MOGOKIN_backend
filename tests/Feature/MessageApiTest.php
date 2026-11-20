<?php

namespace Tests\Feature;

use App\Models\OrderMessage;
use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MessageApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $customer;
    protected User $mitra;
    protected User $otherUser;
    protected ServiceRequest $serviceRequest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->customer = User::where('email', 'user@mogokin.id')->first();
        $this->mitra = User::where('email', 'mitra@mogokin.id')->first();
        $this->otherUser = User::where('email', 'user2@mogokin.id')->first();

        // Ambil kendaraan customer atau default untuk testing order
        $vehicle = $this->customer->vehicles()->first();
        $this->serviceRequest = ServiceRequest::create([
            'service_code' => 'MGN-20261120-9999',
            'user_id' => $this->customer->id,
            'mitra_id' => $this->mitra->id,
            'vehicle_id' => $vehicle ? $vehicle->id : 1,
            'problem_type' => 'ban_bocor',
            'problem_description' => 'Ban belakang bocor di depan kampus',
            'pickup_address' => 'Jl. Prof. Sudarto, Tembalang',
            'pickup_latitude' => -7.0500,
            'pickup_longitude' => 110.4350,
            'call_fee' => 15000,
            'service_fee' => 20000,
            'total_amount' => 35000,
        ]);

        ServiceStatusLog::create([
            'service_request_id' => $this->serviceRequest->id,
            'status' => 'menuju_lokasi',
            'is_active' => true,
            'status_at' => now(),
            'notes' => 'Mitra sedang menuju ke lokasi pengendara',
        ]);
    }

    /**
     * Pengendara dan mitra dapat saling bertukar pesan dalam order servis.
     */
    public function test_user_and_mitra_can_send_messages_to_each_other(): void
    {
        // 1. Pengendara kirim pesan pertama
        Sanctum::actingAs($this->customer);
        $userResponse = $this->postJson("/api/service-requests/{$this->serviceRequest->id}/messages", [
            'body' => 'Halo mas, posisi di mana ya?',
        ]);

        $userResponse->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Pesan berhasil dikirim.',
                'data' => [
                    'service_request_id' => $this->serviceRequest->id,
                    'sender_id' => $this->customer->id,
                    'body' => 'Halo mas, posisi di mana ya?',
                    'read_at' => null,
                ],
            ]);

        $this->assertDatabaseHas('order_messages', [
            'service_request_id' => $this->serviceRequest->id,
            'sender_id' => $this->customer->id,
            'body' => 'Halo mas, posisi di mana ya?',
            'read_at' => null,
        ]);

        // 2. Mitra membalas pesan
        Sanctum::actingAs($this->mitra);
        $mitraResponse = $this->postJson("/api/service-requests/{$this->serviceRequest->id}/messages", [
            'body' => 'Halo kak, saya sudah di dekat lampu merah, 5 menit lagi sampai.',
        ]);

        $mitraResponse->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Pesan berhasil dikirim.',
                'data' => [
                    'service_request_id' => $this->serviceRequest->id,
                    'sender_id' => $this->mitra->id,
                    'body' => 'Halo kak, saya sudah di dekat lampu merah, 5 menit lagi sampai.',
                    'read_at' => null,
                ],
            ]);

        $this->assertDatabaseHas('order_messages', [
            'service_request_id' => $this->serviceRequest->id,
            'sender_id' => $this->mitra->id,
            'body' => 'Halo kak, saya sudah di dekat lampu merah, 5 menit lagi sampai.',
        ]);
    }

    /**
     * Endpoint GET /api/messages menampilkan info lawan bicara, last_message, dan unread_count.
     */
    public function test_get_conversations_shows_partner_info_last_message_and_unread_count(): void
    {
        // Pengendara kirim pesan
        OrderMessage::create([
            'service_request_id' => $this->serviceRequest->id,
            'sender_id' => $this->customer->id,
            'body' => 'Saya tunggu di samping pos satpam ya mas.',
            'read_at' => null,
        ]);

        // Dari sudut pandang Mitra:
        // Lawan bicara adalah customer (name: Jizdan Fahrezi, role: user)
        // unread_count = 1
        Sanctum::actingAs($this->mitra);
        $responseMitra = $this->getJson('/api/messages');

        $responseMitra->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Daftar percakapan berhasil dimuat.',
            ]);

        $conversations = $responseMitra->json('data');
        $this->assertNotEmpty($conversations);

        $conv = collect($conversations)->firstWhere('service_request_id', $this->serviceRequest->id);
        $this->assertNotNull($conv);
        $this->assertEquals($this->customer->name, $conv['name']);
        $this->assertEquals($this->customer->name, $conv['partner']['name']);
        $this->assertEquals('user', $conv['partner']['role']);
        $this->assertEquals(1, $conv['unread_count']);
        $this->assertEquals('Saya tunggu di samping pos satpam ya mas.', $conv['last_message']['body']);

        // Dari sudut pandang Pengendara (Customer):
        // Lawan bicara adalah mitra (name: Budi Santoso, workshop_name: Bengkel Sinar Jaya)
        // unread_count = 0 (karena pesan dikirim diri sendiri)
        Sanctum::actingAs($this->customer);
        $responseCustomer = $this->getJson('/api/messages');

        $responseCustomer->assertStatus(200);
        $convCust = collect($responseCustomer->json('data'))->firstWhere('service_request_id', $this->serviceRequest->id);
        $this->assertNotNull($convCust);
        $this->assertEquals($this->mitra->name, $convCust['partner']['name']);
        $this->assertEquals($this->mitra->workshop_name, $convCust['partner']['workshop_name']);
        $this->assertEquals('mitra', $convCust['partner']['role']);
        $this->assertEquals(0, $convCust['unread_count']);
    }

    /**
     * Endpoint GET /api/service-requests/{id}/messages mengembalikan urutan kronologis
     * dan otomatis menandai pesan lawan bicara menjadi terbaca (read_at diisi now).
     */
    public function test_get_messages_returns_chronological_messages_and_auto_marks_as_read(): void
    {
        // Buat 2 pesan dari customer ke mitra
        $msg1 = OrderMessage::create([
            'service_request_id' => $this->serviceRequest->id,
            'sender_id' => $this->customer->id,
            'body' => 'Pesan 1 dari pengendara',
            'created_at' => now()->subMinutes(5),
            'read_at' => null,
        ]);

        $msg2 = OrderMessage::create([
            'service_request_id' => $this->serviceRequest->id,
            'sender_id' => $this->customer->id,
            'body' => 'Pesan 2 dari pengendara',
            'created_at' => now()->subMinutes(2),
            'read_at' => null,
        ]);

        // Verifikasi awal: read_at masih null
        $this->assertNull($msg1->fresh()->read_at);
        $this->assertNull($msg2->fresh()->read_at);

        // Mitra membuka riwayat chat
        Sanctum::actingAs($this->mitra);
        $response = $this->getJson("/api/service-requests/{$this->serviceRequest->id}/messages");

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Riwayat pesan berhasil dimuat.',
            ]);

        $messages = $response->json('data');
        $this->assertCount(2, $messages);
        // Urutan kronologis lama ke baru
        $this->assertEquals('Pesan 1 dari pengendara', $messages[0]['body']);
        $this->assertEquals('Pesan 2 dari pengendara', $messages[1]['body']);

        // Verifikasi pesan customer kini sudah otomatis ditandai terbaca (read_at terisi)
        $this->assertNotNull($msg1->fresh()->read_at);
        $this->assertNotNull($msg2->fresh()->read_at);

        // Cek lagi daftar percakapan mitra, unread_count harus jadi 0
        $conversations = $this->getJson('/api/messages')->json('data');
        $conv = collect($conversations)->firstWhere('service_request_id', $this->serviceRequest->id);
        $this->assertEquals(0, $conv['unread_count']);
    }

    /**
     * User pihak ketiga yang tidak terlibat dalam order ditolak dengan HTTP 403 Forbidden.
     */
    public function test_unauthorized_user_cannot_view_or_send_messages(): void
    {
        Sanctum::actingAs($this->otherUser);

        // 1. Coba lihat pesan order orang lain -> 403
        $getResponse = $this->getJson("/api/service-requests/{$this->serviceRequest->id}/messages");

        $getResponse->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Anda tidak memiliki hak akses untuk melihat pesan pada pesanan ini.',
            ]);

        // 2. Coba kirim pesan ke order orang lain -> 403
        $postResponse = $this->postJson("/api/service-requests/{$this->serviceRequest->id}/messages", [
            'body' => 'Saya hacker mau ikut nimbrung',
        ]);

        $postResponse->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Anda tidak memiliki hak akses untuk mengirim pesan pada pesanan ini.',
            ]);
    }

    /**
     * Validasi input isi pesan wajib diisi dan maksimal 1000 karakter.
     */
    public function test_message_body_validation(): void
    {
        Sanctum::actingAs($this->customer);

        // Body kosong
        $responseEmpty = $this->postJson("/api/service-requests/{$this->serviceRequest->id}/messages", [
            'body' => '',
        ]);

        $responseEmpty->assertStatus(422)
            ->assertJsonValidationErrors(['body']);

        // Body melebihi 1000 karakter
        $responseLong = $this->postJson("/api/service-requests/{$this->serviceRequest->id}/messages", [
            'body' => str_repeat('a', 1001),
        ]);

        $responseLong->assertStatus(422)
            ->assertJsonValidationErrors(['body']);
    }

    /**
     * Request tanpa autentikasi token Sanctum ditolak HTTP 401 Unauthorized.
     */
    public function test_unauthenticated_request_is_rejected_with_401(): void
    {
        $this->getJson('/api/messages')->assertStatus(401);
        $this->getJson("/api/service-requests/{$this->serviceRequest->id}/messages")->assertStatus(401);
        $this->postJson("/api/service-requests/{$this->serviceRequest->id}/messages", ['body' => 'Halo'])->assertStatus(401);
    }
}
