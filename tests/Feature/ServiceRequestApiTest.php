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
}
