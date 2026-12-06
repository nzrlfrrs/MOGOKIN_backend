<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    // =========================================================================
    // 1. ENDPOINT LOGIN (POST /api/login)
    // =========================================================================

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

    public function test_login_fails_with_nonexistent_email()
    {
        $response = $this->postJson('/api/login', [
            'email' => 'nonexistent@example.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Email atau password salah',
            ]);
    }

    public function test_multi_device_login_allows_multiple_valid_tokens()
    {
        // Device 1 login
        $res1 = $this->postJson('/api/login', [
            'email' => 'user@mogokin.id',
            'password' => 'password123',
        ]);
        $token1 = $res1->json('data.token');

        // Device 2 login
        $res2 = $this->postJson('/api/login', [
            'email' => 'user@mogokin.id',
            'password' => 'password123',
        ]);
        $token2 = $res2->json('data.token');

        $this->assertNotEquals($token1, $token2);

        // Keduanya bisa akses /profile
        $this->withHeader('Authorization', 'Bearer ' . $token1)
            ->getJson('/api/profile')
            ->assertStatus(200);

        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer ' . $token2)
            ->getJson('/api/profile')
            ->assertStatus(200);
    }

    // =========================================================================
    // 2. ENDPOINT REGISTER (POST /api/register)
    // =========================================================================

    public function test_user_can_register()
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Pengguna Baru',
            'email' => 'pengguna.baru@example.com',
            'password' => 'password123',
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
            'role' => 'user',
        ]);
    }

    public function test_mitra_can_register_with_workshop_details()
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Pemilik Bengkel Baru',
            'email' => 'mitra.baru@example.com',
            'password' => 'password123',
            'role' => 'mitra',
            'phone' => '081211112222',
            'workshop_name' => 'Bengkel Barokah Motor',
            'workshop_address' => 'Jl. Majapahit No. 45',
            'latitude' => -7.001234,
            'longitude' => 110.423456,
        ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'data' => [
                    'user' => [
                        'role' => 'mitra',
                        'workshop_name' => 'Bengkel Barokah Motor',
                        'workshop_address' => 'Jl. Majapahit No. 45',
                    ],
                ],
            ]);

        $this->assertDatabaseHas('users', [
            'email' => 'mitra.baru@example.com',
            'workshop_name' => 'Bengkel Barokah Motor',
        ]);
    }

    public function test_register_fails_when_email_already_exists()
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Duplikat User',
            'email' => 'user@mogokin.id',
            'password' => 'password123',
            'role' => 'user',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_register_fails_when_password_too_short()
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Short Pass',
            'email' => 'shortpass@example.com',
            'password' => '123',
            'role' => 'user',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    }

    public function test_register_fails_when_required_fields_missing()
    {
        $response = $this->postJson('/api/register', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'email', 'password', 'role']);
    }

    public function test_register_fails_when_mitra_missing_workshop_details()
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Calon Mitra',
            'email' => 'calonmitra@example.com',
            'password' => 'password123',
            'role' => 'mitra',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['workshop_name', 'workshop_address']);
    }

    // =========================================================================
    // 3. ENDPOINT PROFILE & ISOLATION (GET /api/profile)
    // =========================================================================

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

    public function test_unauthenticated_cannot_get_profile()
    {
        $this->getJson('/api/profile')
            ->assertStatus(401);
    }

    public function test_cannot_get_profile_with_invalid_token()
    {
        $this->withHeader('Authorization', 'Bearer invalid_token_xyz')
            ->getJson('/api/profile')
            ->assertStatus(401);
    }

    public function test_profile_token_isolation_between_different_users()
    {
        $user1 = User::where('email', 'user@mogokin.id')->first();
        $user2 = User::where('email', 'user2@mogokin.id')->first();

        $token1 = $user1->createToken('token1')->plainTextToken;
        $token2 = $user2->createToken('token2')->plainTextToken;

        // Token user 1 harus mengembalikan profil user 1
        $res1 = $this->withHeader('Authorization', 'Bearer ' . $token1)->getJson('/api/profile');
        $res1->assertStatus(200);
        $this->assertEquals('user@mogokin.id', $res1->json('data.email'));

        // Reset memory guards agar Sanctum memvalidasi token berikutnya
        $this->app['auth']->forgetGuards();

        // Token user 2 harus mengembalikan profil user 2
        $res2 = $this->withHeader('Authorization', 'Bearer ' . $token2)->getJson('/api/profile');
        $res2->assertStatus(200);
        $this->assertEquals('user2@mogokin.id', $res2->json('data.email'));
    }

    public function test_user_can_update_profile_with_nullable_phone()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $token = $user->createToken('test_token')->plainTextToken;

        // Set nomor telepon valid terlebih dahulu
        $res1 = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->putJson('/api/profile', [
                'name' => 'Pengendara Updated',
                'phone' => '081234567890',
            ]);

        $res1->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'name' => 'Pengendara Updated',
                    'phone' => '081234567890',
                ],
            ]);

        $user->refresh();
        $this->assertEquals('081234567890', $user->phone);

        // Perbarui profil dengan phone bernilai null (memverifikasi aturan nullable)
        $res2 = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->putJson('/api/profile', [
                'phone' => null,
            ]);

        $res2->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'phone' => null,
                ],
            ]);

        $user->refresh();
        $this->assertNull($user->phone);
    }

    public function test_update_profile_phone_max_length_validation()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $token = $user->createToken('test_token')->plainTextToken;

        $res = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->putJson('/api/profile', [
                'phone' => str_repeat('9', 25), // melebihi batas max:20
            ]);

        $res->assertStatus(422)
            ->assertJsonValidationErrors(['phone']);
    }

    // =========================================================================
    // 4. ENDPOINT LOGOUT & REVOCATION (POST /api/logout)
    // =========================================================================

    public function test_authenticated_user_can_logout_and_token_is_revoked()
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

        // Verifikasi token terhapus dari tabel personal_access_tokens
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'test_token',
        ]);

        // Reset memory guards
        $this->app['auth']->forgetGuards();

        // Coba akses lagi dengan token yang sudah di-revoke
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/profile')
            ->assertStatus(401);
    }

    public function test_unauthenticated_cannot_logout()
    {
        $this->postJson('/api/logout')
            ->assertStatus(401);
    }

    // =========================================================================
    // 5. FCM TOKEN
    // =========================================================================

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
        $this->patchJson('/api/fcm-token', [
            'fcm_token' => 'sample-token',
        ])->assertStatus(401);
    }

    // =========================================================================
    // 6. ENDPOINT OTP (POST /api/otp/request & POST /api/otp/verify)
    // =========================================================================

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

        $cached = Cache::get('otp_user@mogokin.id');
        $this->assertNotNull($cached);
        $code = $cached['code'];

        // Verify pakai key 'code' atau 'otp_code'
        $verifyResponse = $this->postJson('/api/otp/verify', [
            'email' => 'user@mogokin.id',
            'otp_code' => $code,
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

    public function test_request_otp_with_nonexistent_email_returns_404()
    {
        $response = $this->postJson('/api/otp/request', [
            'email' => 'unknown@example.com',
        ]);

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'Email tidak terdaftar.',
            ]);
    }

    public function test_verify_otp_with_wrong_code_fails()
    {
        $this->postJson('/api/otp/request', [
            'email' => 'user@mogokin.id',
        ]);

        $response = $this->postJson('/api/otp/verify', [
            'email' => 'user@mogokin.id',
            'code' => '000000',
        ]);

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Kode OTP salah atau sudah kadaluarsa.',
            ]);
    }

    public function test_verify_otp_expired_code_fails()
    {
        // Langsung coba verify tanpa request
        $response = $this->postJson('/api/otp/verify', [
            'email' => 'user@mogokin.id',
            'code' => '123456',
        ]);

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Kode OTP salah atau sudah kadaluarsa.',
            ]);
    }

    public function test_unauthenticated_api_request_without_json_header_returns_401()
    {
        $response = $this->get('/api/profile');

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated.',
            ]);
    }

    public function test_unauthenticated_admin_api_endpoint_returns_401()
    {
        $response = $this->get('/api/admin/montir-sebaran');

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated.',
            ]);
    }

    public function test_otp_request_rate_limiting()
    {
        // Request 1 sukses
        $this->postJson('/api/otp/request', ['email' => 'user@mogokin.id'])->assertStatus(200);

        // Request 2 langsung (dalam 60 detik) harus terkena 429
        $response = $this->postJson('/api/otp/request', ['email' => 'user@mogokin.id']);
        $response->assertStatus(429)
            ->assertJson([
                'success' => false,
                'message' => 'Mohon tunggu 1 menit sebelum meminta kode verifikasi baru.',
            ]);
    }

    public function test_otp_request_returns_503_and_clears_rate_limit_when_smtp_fails()
    {
        config(['mail.default' => 'smtp']);

        Mail::shouldReceive('to')
            ->once()
            ->with('user@mogokin.id')
            ->andThrow(new \RuntimeException('SMTP connection timed out'));

        $response = $this->postJson('/api/otp/request', ['email' => 'user@mogokin.id']);

        $response->assertStatus(503)
            ->assertJson([
                'success' => false,
                'message' => 'Gagal mengirim kode OTP ke email. Silakan coba lagi beberapa saat atau masuk dengan kata sandi.',
            ]);

        $this->assertFalse(Cache::has('otp_user@mogokin.id'));
        $this->assertFalse(Cache::has('otp_rate_user@mogokin.id'));
    }

    public function test_request_otp_returns_account_role_for_user_and_mitra(): void
    {
        Cache::flush();

        $userResponse = $this->postJson('/api/otp/request', [
            'email' => 'user@mogokin.id',
        ]);
        $userResponse->assertStatus(200)
            ->assertJsonPath('data.role', 'user');

        $mitraResponse = $this->postJson('/api/otp/request', [
            'email' => 'mitra@mogokin.id',
        ]);
        $mitraResponse->assertStatus(200)
            ->assertJsonPath('data.role', 'mitra');
    }

    // =========================================================================
    // 7. ROLE OTORISASI (USER VS MITRA)
    // =========================================================================

    public function test_user_role_cannot_access_mitra_document_endpoint()
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $token = $user->createToken('user_token')->plainTextToken;

        // User biasa mencoba mengunggah dokumen mitra
        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/mitra/documents', [
                'type' => 'id_card',
            ]);

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Hanya akun mitra yang dapat mengunggah berkas verifikasi.',
            ]);
    }
}
