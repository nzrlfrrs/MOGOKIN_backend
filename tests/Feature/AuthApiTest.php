<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_user_can_login_successfully()
    {
        $response = $this->postJson('/api/login', [
            'email' => 'user@mogokin.id',
            'password' => 'password123',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Login berhasil.',
            ])
            ->assertJsonStructure([
                'data' => [
                    'user' => ['id', 'name', 'email', 'phone', 'role'],
                    'token',
                ],
            ]);
    }

    public function test_mitra_can_login_successfully()
    {
        $response = $this->postJson('/api/login', [
            'email' => 'mitra@mogokin.id',
            'password' => 'password123',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'user' => [
                        'role' => 'mitra',
                        'workshop_name' => 'Bengkel Sinar Jaya',
                    ],
                ],
            ]);
    }

    public function test_admin_cannot_login_via_mobile_api()
    {
        $response = $this->postJson('/api/login', [
            'email' => 'admin@mogokin.id',
            'password' => 'password123',
        ]);

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Admin masuk lewat web dashboard',
                'errors' => [],
            ])
            ->assertJsonMissing(['token']);
    }

    public function test_login_fails_with_invalid_credentials()
    {
        $response = $this->postJson('/api/login', [
            'email' => 'user@mogokin.id',
            'password' => 'wrongpassword',
        ]);

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Email atau password salah',
            ]);
    }

    public function test_user_can_register()
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Pengguna Baru',
            'email' => 'pengguna.baru@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'user',
            'phone' => '081299998888',
        ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Pendaftaran berhasil.',
            ])
            ->assertJsonStructure([
                'data' => [
                    'user' => ['id', 'name', 'email', 'phone', 'role'],
                    'token',
                ],
            ]);

        $this->assertDatabaseHas('users', [
            'email' => 'pengguna.baru@example.com',
        ]);
    }

    public function test_authenticated_user_can_get_profile()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $token = $user->createToken('test_token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/profile');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'email' => 'user@mogokin.id',
                    'role' => 'user',
                ],
            ]);
    }

    public function test_authenticated_user_can_logout()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $token = $user->createToken('test_token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/logout');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Berhasil keluar',
            ]);
    }

    public function test_user_can_update_fcm_token()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $token = $user->createToken('test_token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->patchJson('/api/fcm-token', [
                'fcm_token' => 'fcm-device-sample-12345',
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'fcm_token' => 'fcm-device-sample-12345',
                ],
            ]);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'fcm_token' => 'fcm-device-sample-12345',
        ]);
    }

    public function test_user_can_clear_fcm_token_with_null()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $user->update(['fcm_token' => 'initial-token']);
        $token = $user->createToken('test_token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->patchJson('/api/fcm-token', [
                'fcm_token' => null,
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'fcm_token' => null,
                ],
            ]);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'fcm_token' => null,
        ]);
    }

    public function test_fcm_token_requires_authentication()
    {
        $response = $this->patchJson('/api/fcm-token', [
            'fcm_token' => 'sample-token',
        ]);

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated.',
            ]);
    }

    public function test_user_can_request_and_verify_otp()
    {
        $response = $this->postJson('/api/otp/request', [
            'email' => 'user@mogokin.id',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Kode verifikasi telah dikirim ke email Anda',
            ]);

        $cached = \Illuminate\Support\Facades\Cache::get('otp_user@mogokin.id');
        $this->assertNotNull($cached);
        $code = $cached['code'];

        $verifyResponse = $this->postJson('/api/otp/verify', [
            'email' => 'user@mogokin.id',
            'code' => $code,
        ]);

        $verifyResponse->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Login berhasil.',
            ])
            ->assertJsonStructure([
                'data' => [
                    'user' => ['id', 'name', 'email', 'role'],
                    'token',
                ],
            ]);
    }
}
