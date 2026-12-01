<?php

namespace Tests\Feature;

use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ServiceRequestApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_user_can_create_order_successfully()
    {
        Storage::fake('public');
        $user = User::where('email', 'user@mogokin.id')->first();
        ServiceStatusLog::whereHas('serviceRequest', fn ($q) => $q->where('user_id', $user->id))
            ->where('is_active', true)
            ->whereIn('status', ['diterima', 'menuju_lokasi', 'tiba', 'inspeksi', 'menunggu_pembayaran'])
            ->update(['status' => 'selesai']);
        $vehicle = $user->vehicles()->first();
        $token = $user->createToken('test_token')->plainTextToken;

        $photo = UploadedFile::fake()->create('ban_bocor.jpg', 100, 'image/jpeg');

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/service-requests', [
                'vehicle_id' => $vehicle->id,
                'problem_type' => 'ban_bocor',
                'problem_description' => 'Ban belakang tertusuk paku di depan minimarket',
                'problem_photo' => $photo,
                'pickup_address' => 'Jl. Pemuda No. 45, Semarang',
                'pickup_latitude' => -6.982100,
                'pickup_longitude' => 110.419500,
            ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Pesanan servis darurat berhasil dibuat. Mencari montir terdekat...',
                'data' => [
                    'user_id' => $user->id,
                    'vehicle_id' => $vehicle->id,
                    'problem_type' => 'ban_bocor',
                    'pickup_address' => 'Jl. Pemuda No. 45, Semarang',
                ],
            ]);

        $serviceCode = $response->json('data.service_code');
        $this->assertMatchesRegularExpression('/^MGN-\d{8}-\d{4}$/', $serviceCode);

        // Verifikasi database service_requests
        $this->assertDatabaseHas('service_requests', [
            'service_code' => $serviceCode,
            'user_id' => $user->id,
            'mitra_id' => null,
            'problem_type' => 'ban_bocor',
        ]);

        // Verifikasi database service_status_logs memiliki log awal 'mencari_montir' aktif
        $this->assertDatabaseHas('service_status_logs', [
            'service_request_id' => $response->json('data.id'),
            'status' => 'mencari_montir',
            'is_active' => true,
        ]);
    }

    public function test_cannot_create_order_with_another_users_vehicle()
    {
        $user1 = User::where('email', 'user@mogokin.id')->first();
        $user2 = User::where('email', 'user2@mogokin.id')->first();
        $user2Vehicle = $user2->vehicles()->first();

        $token1 = $user1->createToken('token1')->plainTextToken;

        // User 1 mencoba memakai kendaraan milik User 2
        $response = $this->withHeader('Authorization', 'Bearer ' . $token1)
            ->postJson('/api/service-requests', [
                'vehicle_id' => $user2Vehicle->id,
                'problem_type' => 'mesin_mogok',
                'pickup_address' => 'Jl. Pandanaran',
                'pickup_latitude' => -6.985000,
                'pickup_longitude' => 110.420000,
            ]);

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Anda tidak memiliki izin menggunakan kendaraan ini untuk membuat order.',
            ]);
    }

    public function test_create_order_validation_fails_for_invalid_input()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $token = $user->createToken('test_token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/service-requests', [
                'vehicle_id' => 999999, // tidak ada
                'problem_type' => 'invalid_problem_type',
                'pickup_latitude' => 999, // di luar -90 s.d 90
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors([
                'vehicle_id',
                'problem_type',
                'pickup_address',
                'pickup_latitude',
                'pickup_longitude',
            ]);
    }

    public function test_user_can_list_their_own_service_requests()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $token = $user->createToken('test_token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/service-requests');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Daftar pesanan berhasil dimuat.',
            ])
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'service_code',
                        'problem_type',
                        'vehicle',
                        'active_status_log',
                    ],
                ],
            ]);

        // Verifikasi semua order di list adalah milik user tersebut
        $data = $response->json('data');
        foreach ($data as $order) {
            $this->assertEquals($user->id, $order['user_id']);
        }
    }

    public function test_user_can_filter_orders_by_status()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $token = $user->createToken('test_token')->plainTextToken;

        // Filter status 'mencari_montir'
        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/service-requests?status=mencari_montir');

        $response->assertStatus(200);
        $data = $response->json('data');

        foreach ($data as $order) {
            $this->assertEquals('mencari_montir', $order['active_status_log']['status']);
        }
    }

    public function test_user_cannot_see_other_users_orders_in_list()
    {
        $user1 = User::where('email', 'user@mogokin.id')->first();
        $user2 = User::where('email', 'user2@mogokin.id')->first();

        // Pastikan user 2 punya order
        $user2Order = ServiceRequest::where('user_id', $user2->id)->first();
        $this->assertNotNull($user2Order);

        $token1 = $user1->createToken('token1')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer ' . $token1)
            ->getJson('/api/service-requests');

        $response->assertStatus(200);
        $codes = collect($response->json('data'))->pluck('service_code')->all();

        $this->assertNotContains($user2Order->service_code, $codes);
    }

    public function test_owner_can_view_order_detail()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $order = ServiceRequest::where('user_id', $user->id)->first();
        $token = $user->createToken('test_token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson("/api/service-requests/{$order->id}");

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'id' => $order->id,
                    'service_code' => $order->service_code,
                ],
            ])
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'service_code',
                    'user',
                    'vehicle',
                    'service_items',
                    'status_logs',
                ],
            ]);
    }

    public function test_assigned_mitra_can_view_order_detail()
    {
        // Cari order yang sudah punya mitra_id
        $order = ServiceRequest::whereNotNull('mitra_id')->first();
        $mitra = User::find($order->mitra_id);
        $token = $mitra->createToken('mitra_token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson("/api/service-requests/{$order->id}");

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'id' => $order->id,
                    'mitra_id' => $mitra->id,
                ],
            ]);
    }

    public function test_unrelated_user_cannot_view_order_detail()
    {
        $user1 = User::where('email', 'user@mogokin.id')->first();
        $user2 = User::where('email', 'user2@mogokin.id')->first();

        // Order milik User 2
        $user2Order = ServiceRequest::where('user_id', $user2->id)->first();

        $token1 = $user1->createToken('token1')->plainTextToken;

        // User 1 mencoba melihat detail order User 2
        $response = $this->withHeader('Authorization', 'Bearer ' . $token1)
            ->getJson("/api/service-requests/{$user2Order->id}");

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Anda tidak memiliki hak akses untuk melihat pesanan ini.',
            ]);
    }

    public function test_payment_calculates_split_10_90_and_completes_order()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $token = $user->createToken('user_token')->plainTextToken;

        $vehicle = $user->vehicles()->first();
        $order = ServiceRequest::create([
            'service_code' => 'MGN-20261025-7771',
            'user_id' => $user->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'mesin_mogok',
            'pickup_address' => 'Jl. Pandanaran No. 10, Semarang',
            'pickup_latitude' => -6.9897,
            'pickup_longitude' => 110.4229,
            'call_fee' => 20000,
            'service_fee' => 80000,
            'total_amount' => 100000,
        ]);

        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'menunggu_pembayaran',
            'is_active' => true,
            'status_at' => now(),
            'notes' => 'Menunggu pembayaran pelanggan.',
        ]);

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/service-requests/{$order->id}/payment", [
                'payment_method' => 'cash',
            ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Pembayaran berhasil diproses. Pesanan servis telah selesai.',
                'data' => [
                    'service_request_id' => $order->id,
                    'payment_method' => 'tunai',
                    'payment_status' => 'paid',
                    'amount' => 100000,
                    'platform_fee' => 10000,
                    'mitra_earnings' => 90000,
                ],
            ]);

        // Verifikasi database payments
        $this->assertDatabaseHas('payments', [
            'service_request_id' => $order->id,
            'payment_status' => 'paid',
            'amount' => 100000,
            'platform_fee' => 10000,
            'mitra_earnings' => 90000,
        ]);

        // Verifikasi status order berubah menjadi selesai
        $this->assertDatabaseHas('service_status_logs', [
            'service_request_id' => $order->id,
            'status' => 'selesai',
            'is_active' => true,
        ]);
    }

    public function test_payment_rejected_if_status_not_menunggu_pembayaran()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $token = $user->createToken('user_token')->plainTextToken;
        $vehicle = $user->vehicles()->first();

        $order = ServiceRequest::create([
            'service_code' => 'MGN-20261025-7772',
            'user_id' => $user->id,
            'mitra_id' => null,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'pickup_address' => 'Jl. Pahlawan, Semarang',
            'pickup_latitude' => -6.9920,
            'pickup_longitude' => 110.4200,
            'call_fee' => 0,
            'service_fee' => 0,
            'total_amount' => 0,
        ]);

        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'mencari_montir',
            'is_active' => true,
            'status_at' => now(),
            'notes' => 'Mencari montir.',
        ]);

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/service-requests/{$order->id}/payment", [
                'payment_method' => 'cash',
            ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'Pembayaran hanya dapat dilakukan saat pesanan berada dalam status menunggu pembayaran.',
            ]);
    }

    public function test_duplicate_payment_is_denied()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $token = $user->createToken('user_token')->plainTextToken;
        $vehicle = $user->vehicles()->first();

        $order = ServiceRequest::create([
            'service_code' => 'MGN-20261025-7773',
            'user_id' => $user->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'aki_mati',
            'pickup_address' => 'Jl. Gajahmada, Semarang',
            'pickup_latitude' => -6.9800,
            'pickup_longitude' => 110.4200,
            'call_fee' => 15000,
            'service_fee' => 35000,
            'total_amount' => 50000,
        ]);

        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'menunggu_pembayaran',
            'is_active' => true,
            'status_at' => now(),
            'notes' => 'Menunggu pembayaran.',
        ]);

        // Pembayaran pertama berhasil (201 Created)
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/service-requests/{$order->id}/payment", ['payment_method' => 'cash'])
            ->assertStatus(201);

        // Pembayaran kedua ditolak (409 Conflict)
        $resDuplicate = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/service-requests/{$order->id}/payment", ['payment_method' => 'cash']);

        $resDuplicate->assertStatus(409)
            ->assertJson([
                'success' => false,
                'message' => 'Pesanan ini sudah dibayar sebelumnya.',
            ]);
    }

    public function test_review_only_allowed_after_order_is_complete()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $token = $user->createToken('user_token')->plainTextToken;
        $vehicle = $user->vehicles()->first();

        $order = ServiceRequest::create([
            'service_code' => 'MGN-20261025-7774',
            'user_id' => $user->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'pickup_address' => 'Simpang Lima',
            'pickup_latitude' => -6.9902,
            'pickup_longitude' => 110.4228,
            'call_fee' => 20000,
            'service_fee' => 30000,
            'total_amount' => 50000,
        ]);

        // Status masih 'tiba' (belum selesai)
        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'tiba',
            'is_active' => true,
            'status_at' => now(),
            'notes' => 'Montir tiba.',
        ]);

        // Coba ulas saat belum selesai -> 422
        $resEarly = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/service-requests/{$order->id}/review", [
                'rating' => 5,
                'comment' => 'Montir cepat tanggap!',
            ]);
        $resEarly->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'Ulasan hanya dapat diberikan setelah pesanan berstatus selesai.',
            ]);

        // Ubah status ke 'selesai'
        ServiceStatusLog::where('service_request_id', $order->id)->update(['is_active' => false]);
        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'selesai',
            'is_active' => true,
            'status_at' => now(),
            'notes' => 'Servis dan pembayaran selesai.',
        ]);

        // Ulas setelah status selesai -> 201
        $resSuccess = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/service-requests/{$order->id}/review", [
                'rating' => 5,
                'comment' => 'Pelayanan montir sangat cepat dan ramah!',
            ]);

        $resSuccess->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Ulasan kepuasan layanan berhasil disimpan.',
                'data' => [
                    'service_request_id' => $order->id,
                    'user_id' => $user->id,
                    'rating' => 5,
                    'comment' => 'Pelayanan montir sangat cepat dan ramah!',
                ],
            ]);

        $this->assertDatabaseHas('reviews', [
            'service_request_id' => $order->id,
            'user_id' => $user->id,
            'rating' => 5,
        ]);
    }

    public function test_duplicate_review_is_denied()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $token = $user->createToken('user_token')->plainTextToken;
        $vehicle = $user->vehicles()->first();

        $order = ServiceRequest::create([
            'service_code' => 'MGN-20261025-7775',
            'user_id' => $user->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'overheat',
            'pickup_address' => 'Tembalang',
            'pickup_latitude' => -7.0500,
            'pickup_longitude' => 110.4400,
            'call_fee' => 20000,
            'service_fee' => 40000,
            'total_amount' => 60000,
        ]);

        ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'selesai',
            'is_active' => true,
            'status_at' => now(),
            'notes' => 'Pesanan selesai.',
        ]);

        // Review pertama berhasil
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/service-requests/{$order->id}/review", [
                'rating' => 4,
                'comment' => 'Bagus dan cepat.',
            ])->assertStatus(201);

        // Review kedua ditolak (409 Conflict)
        $resDuplicate = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/service-requests/{$order->id}/review", [
                'rating' => 5,
                'comment' => 'Ulasan kedua.',
            ]);

        $resDuplicate->assertStatus(409)
            ->assertJson([
                'success' => false,
                'message' => 'Anda sudah memberikan ulasan untuk pesanan ini sebelumnya.',
            ]);
    }

    public function test_review_must_be_submitted_within_24_hours_of_completion()
    {
        $this->travelTo(now()->setTime(12, 0));

        $user = User::where('email', 'user@mogokin.id')->first();
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $token = $user->createToken('user_token')->plainTextToken;
        $vehicle = $user->vehicles()->first();

        $order = ServiceRequest::create([
            'service_code' => 'MGN-20261025-7780',
            'user_id' => $user->id,
            'mitra_id' => $mitra->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'pickup_address' => 'Simpang Lima',
            'pickup_latitude' => -6.9902,
            'pickup_longitude' => 110.4228,
            'call_fee' => 20000,
            'service_fee' => 30000,
            'total_amount' => 50000,
        ]);
        $completedStatus = ServiceStatusLog::create([
            'service_request_id' => $order->id,
            'status' => 'selesai',
            'is_active' => true,
            'status_at' => now()->subHours(25),
            'notes' => 'Servis selesai.',
        ]);

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/service-requests/{$order->id}/review", [
                'rating' => 5,
                'comment' => 'Terlambat memberi ulasan.',
            ])
            ->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'Batas waktu ulasan adalah 24 jam setelah pesanan selesai.',
            ]);

        $completedStatus->update(['status_at' => now()->subHours(24)]);

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/service-requests/{$order->id}/review", [
                'rating' => 5,
                'comment' => 'Masih tepat di batas waktu.',
            ])
            ->assertStatus(201);
    }

    public function test_malformed_json_payload_returns_400_bad_request()
    {
        $response = $this->call(
            'POST',
            '/api/login',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            '{"invalid_json": '
        );

        $response->assertStatus(400)
            ->assertJson([
                'success' => false,
                'message' => 'Format payload JSON tidak valid atau rusak.',
            ]);
    }

    public function test_user_can_cancel_own_searching_order()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        ServiceStatusLog::whereHas('serviceRequest', fn ($q) => $q->where('user_id', $user->id))
            ->where('is_active', true)
            ->whereIn('status', ['diterima', 'menuju_lokasi', 'tiba', 'inspeksi', 'menunggu_pembayaran'])
            ->update(['status' => 'selesai']);
        $vehicle = $user->vehicles()->first();
        $token = $user->createToken('test_token')->plainTextToken;

        $createRes = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/service-requests', [
                'vehicle_id' => $vehicle->id,
                'problem_type' => 'mesin_mogok',
                'pickup_address' => 'Jl. Prof. Soedarto, Tembalang',
                'pickup_latitude' => -7.054000,
                'pickup_longitude' => 110.434400,
            ])->assertStatus(201);

        $orderId = $createRes->json('data.id');

        $cancelRes = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/service-requests/{$orderId}/cancel", [
                'reason' => 'Motor sudah bisa hidup sendiri',
            ]);

        $cancelRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Pesanan darurat berhasil dibatalkan.',
                'data' => [
                    'id' => $orderId,
                    'cancellation_reason' => 'Motor sudah bisa hidup sendiri',
                    'active_status_log' => [
                        'status' => 'dibatalkan',
                        'is_active' => true,
                    ],
                ],
            ]);

        $this->assertDatabaseHas('service_status_logs', [
            'service_request_id' => $orderId,
            'status' => 'mencari_montir',
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('service_status_logs', [
            'service_request_id' => $orderId,
            'status' => 'dibatalkan',
            'is_active' => true,
        ]);
    }

    public function test_user_cannot_cancel_another_users_order_or_non_cancellable_stage()
    {
        $user1 = User::where('email', 'user@mogokin.id')->first();
        $user2 = User::where('email', 'user2@mogokin.id')->first();
        $orderUser2 = ServiceRequest::where('user_id', $user2->id)->first();

        $token1 = $user1->createToken('token1')->plainTextToken;

        // Bukan pemilik order -> 403
        $this->withHeader('Authorization', 'Bearer ' . $token1)
            ->postJson("/api/service-requests/{$orderUser2->id}/cancel")
            ->assertStatus(403);

        // Order milik user1 yang sudah selesai -> 422
        $finishedOrder = ServiceRequest::where('user_id', $user1->id)
            ->whereHas('activeStatusLog', fn ($q) => $q->where('status', 'selesai'))
            ->first();

        $this->withHeader('Authorization', 'Bearer ' . $token1)
            ->postJson("/api/service-requests/{$finishedOrder->id}/cancel")
            ->assertStatus(422);
    }

    public function test_creating_new_order_auto_cancels_previous_searching_order()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        ServiceStatusLog::whereHas('serviceRequest', fn ($q) => $q->where('user_id', $user->id))
            ->where('is_active', true)
            ->whereIn('status', ['diterima', 'menuju_lokasi', 'tiba', 'inspeksi', 'menunggu_pembayaran'])
            ->update(['status' => 'selesai']);
        $vehicle = $user->vehicles()->first();
        $token = $user->createToken('test_token')->plainTextToken;

        $firstId = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/service-requests', [
                'vehicle_id' => $vehicle->id,
                'problem_type' => 'ban_bocor',
                'pickup_address' => 'Jl. Tembalang 1',
                'pickup_latitude' => -7.054000,
                'pickup_longitude' => 110.434400,
            ])->assertStatus(201)->json('data.id');

        $secondId = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/service-requests', [
                'vehicle_id' => $vehicle->id,
                'problem_type' => 'mesin_mogok',
                'pickup_address' => 'Jl. Tembalang 2',
                'pickup_latitude' => -7.054000,
                'pickup_longitude' => 110.434400,
            ])->assertStatus(201)->json('data.id');

        $this->assertNotEquals($firstId, $secondId);

        // Order pertama otomatis dibatalkan, hanya order kedua yang masih mencari_montir
        $this->assertDatabaseHas('service_status_logs', [
            'service_request_id' => $firstId,
            'status' => 'dibatalkan',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('service_status_logs', [
            'service_request_id' => $secondId,
            'status' => 'mencari_montir',
            'is_active' => true,
        ]);
    }
}
