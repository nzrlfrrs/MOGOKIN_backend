<?php

namespace Tests\Feature;

use App\Mail\OtpVerificationMail;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        RateLimiter::clear('forgot_password_rate:user@mogokin.id');
        RateLimiter::clear('forgot_password_rate:unregistered@mogokin.id');
    }

    /**
     * 1. Email tidak terdaftar tetap mengembalikan 200 dengan pesan seragam.
     */
    public function test_forgot_password_returns_200_even_when_email_is_not_registered()
    {
        $response = $this->postJson('/api/auth/forgot-password', [
            'email' => 'unregistered@mogokin.id',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'message' => 'Jika email terdaftar, kode dikirim.',
            ]);

        $this->assertDatabaseMissing('password_reset_tokens', [
            'email' => 'unregistered@mogokin.id',
        ]);
    }

    /**
     * Permintaan forgot password dengan email terdaftar menghasilkan OTP dan kirim email.
     */
    public function test_forgot_password_generates_otp_for_registered_user()
    {
        Mail::fake();
        $user = User::where('email', 'user@mogokin.id')->firstOrFail();

        $response = $this->postJson('/api/auth/forgot-password', [
            'email' => 'user@mogokin.id',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'message' => 'Jika email terdaftar, kode dikirim.',
            ]);

        // Pastikan token tersimpan di DB dengan purpose reset_password
        $tokenRecord = DB::table('password_reset_tokens')
            ->where('email', 'user@mogokin.id')
            ->where('purpose', 'reset_password')
            ->first();

        $this->assertNotNull($tokenRecord);
        $this->assertEquals(6, strlen($tokenRecord->token));
        $this->assertEquals('reset_password', $tokenRecord->purpose);
        Mail::assertSent(OtpVerificationMail::class, function (OtpVerificationMail $mail) use ($user) {
            return $mail->userEmail === $user->email
                && $mail->purpose === 'password_reset'
                && $mail->ttlMinutes === 10;
        });
    }

    /**
     * 4. Rate limit: maksimal 3 permintaan OTP per email per 15 menit.
     */
    public function test_forgot_password_rate_limit_maximum_3_requests_per_15_minutes()
    {
        RateLimiter::clear('forgot_password_rate:user@mogokin.id');

        // Request 1
        $this->postJson('/api/auth/forgot-password', ['email' => 'user@mogokin.id'])
            ->assertStatus(200);

        // Request 2
        $this->postJson('/api/auth/forgot-password', ['email' => 'user@mogokin.id'])
            ->assertStatus(200);

        // Request 3
        $this->postJson('/api/auth/forgot-password', ['email' => 'user@mogokin.id'])
            ->assertStatus(200);

        // Request 4 (melebihi limit 3x dalam 15 menit)
        $response = $this->postJson('/api/auth/forgot-password', ['email' => 'user@mogokin.id']);
        $response->assertStatus(429);
        $response->assertJsonStructure(['message', 'errors']);
    }

    /**
     * 2. OTP salah mengembalikan status 422.
     */
    public function test_reset_password_fails_with_422_when_otp_is_incorrect()
    {
        // Buat token OTP valid di database
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => 'user@mogokin.id'],
            [
                'token' => '123456',
                'purpose' => 'reset_password',
                'created_at' => now(),
            ]
        );

        $response = $this->postJson('/api/auth/reset-password', [
            'email' => 'user@mogokin.id',
            'otp' => '999999', // Kode OTP salah
            'password' => 'passwordBaru123',
            'password_confirmation' => 'passwordBaru123',
        ]);

        $response->assertStatus(422)
            ->assertJsonStructure(['message', 'errors'])
            ->assertJsonValidationErrors(['otp']);
    }

    /**
     * 3. OTP kedaluwarsa (> 10 menit) mengembalikan status 422.
     */
    public function test_reset_password_fails_with_422_when_otp_is_expired()
    {
        // Buat token OTP yang dibuat 11 menit lalu
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => 'user@mogokin.id'],
            [
                'token' => '654321',
                'purpose' => 'reset_password',
                'created_at' => Carbon::now()->subMinutes(11),
            ]
        );

        $response = $this->postJson('/api/auth/reset-password', [
            'email' => 'user@mogokin.id',
            'otp' => '654321',
            'password' => 'passwordBaru123',
            'password_confirmation' => 'passwordBaru123',
        ]);

        $response->assertStatus(422)
            ->assertJsonStructure(['message', 'errors'])
            ->assertJsonValidationErrors(['otp']);
    }

    /**
     * 4. Reset sukses bisa login dengan sandi baru, dan sandi lama tidak bisa digunakan lagi.
     */
    public function test_reset_password_success_allows_login_with_new_password()
    {
        $user = User::where('email', 'user@mogokin.id')->first();

        // Pastikan login sandi lama berhasil sebelum direset
        $this->postJson('/api/login', [
            'email' => 'user@mogokin.id',
            'password' => 'password123',
        ])->assertStatus(200);

        // Buat OTP valid 10 menit
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => 'user@mogokin.id'],
            [
                'token' => '888999',
                'purpose' => 'reset_password',
                'created_at' => now(),
            ]
        );

        // Eksekusi reset password
        $response = $this->postJson('/api/auth/reset-password', [
            'email' => 'user@mogokin.id',
            'otp' => '888999',
            'password' => 'rahasiaBaru2026',
            'password_confirmation' => 'rahasiaBaru2026',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'message' => 'Sandi berhasil diubah.',
            ]);

        // Cek login dengan password lama sekarang harus gagal (401)
        $this->postJson('/api/login', [
            'email' => 'user@mogokin.id',
            'password' => 'password123',
        ])->assertStatus(401);

        // Cek login dengan password baru harus berhasil (200) dan dapat token
        $loginResponse = $this->postJson('/api/login', [
            'email' => 'user@mogokin.id',
            'password' => 'rahasiaBaru2026',
        ]);

        $loginResponse->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'token',
                    'user' => ['id', 'email', 'name'],
                ],
            ]);
    }

    /**
     * 5. OTP yang sama ditolak setelah dipakai (sekali pakai / hangus).
     */
    public function test_same_otp_is_rejected_after_successful_use()
    {
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => 'user@mogokin.id'],
            [
                'token' => '777888',
                'purpose' => 'reset_password',
                'created_at' => now(),
            ]
        );

        // Pemakaian pertama -> Sukses
        $this->postJson('/api/auth/reset-password', [
            'email' => 'user@mogokin.id',
            'otp' => '777888',
            'password' => 'passwordSukses1',
            'password_confirmation' => 'passwordSukses1',
        ])->assertStatus(200);

        // Pemakaian kedua dengan OTP yang sama persis -> Ditolak (422)
        $secondAttempt = $this->postJson('/api/auth/reset-password', [
            'email' => 'user@mogokin.id',
            'otp' => '777888',
            'password' => 'passwordSukses2',
            'password_confirmation' => 'passwordSukses2',
        ]);

        $secondAttempt->assertStatus(422)
            ->assertJsonValidationErrors(['otp']);
    }

    /**
     * OTP dengan purpose selain reset_password ditolak.
     */
    public function test_otp_with_different_purpose_is_rejected()
    {
        // Simpan OTP dengan purpose 'registration'
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => 'user@mogokin.id'],
            [
                'token' => '555444',
                'purpose' => 'registration',
                'created_at' => now(),
            ]
        );

        $response = $this->postJson('/api/auth/reset-password', [
            'email' => 'user@mogokin.id',
            'otp' => '555444',
            'password' => 'passwordBaru123',
            'password_confirmation' => 'passwordBaru123',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['otp']);
    }

    /**
     * Validasi password minimal 8 karakter dan konfirmasi password cocok.
     */
    public function test_reset_password_validates_minimum_length_and_confirmation()
    {
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => 'user@mogokin.id'],
            [
                'token' => '111222',
                'purpose' => 'reset_password',
                'created_at' => now(),
            ]
        );

        // Password kurang dari 8 karakter
        $shortResponse = $this->postJson('/api/auth/reset-password', [
            'email' => 'user@mogokin.id',
            'otp' => '111222',
            'password' => 'pendek',
            'password_confirmation' => 'pendek',
        ]);

        $shortResponse->assertStatus(422)
            ->assertJsonValidationErrors(['password']);

        // Konfirmasi password tidak cocok
        $mismatchResponse = $this->postJson('/api/auth/reset-password', [
            'email' => 'user@mogokin.id',
            'otp' => '111222',
            'password' => 'passwordValid123',
            'password_confirmation' => 'tidakSama123',
        ]);

        $mismatchResponse->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    }

    public function test_forgot_and_reset_password_return_account_role_for_mitra_and_user(): void
    {
        Mail::fake();
        RateLimiter::clear('forgot_password_rate:mitra@mogokin.id');
        RateLimiter::clear('forgot_password_rate:unregistered@mogokin.id');

        $mitraForgot = $this->postJson('/api/auth/forgot-password', [
            'email' => 'mitra@mogokin.id',
        ]);
        $mitraForgot->assertStatus(200)
            ->assertJsonPath('data.role', 'mitra');

        $unregisteredForgot = $this->postJson('/api/auth/forgot-password', [
            'email' => 'unregistered@mogokin.id',
        ]);
        $unregisteredForgot->assertStatus(200)
            ->assertJsonMissingPath('data.role');

        $tokenRecord = DB::table('password_reset_tokens')
            ->where('email', 'mitra@mogokin.id')
            ->where('purpose', 'reset_password')
            ->first();
        $this->assertNotNull($tokenRecord);

        $resetResponse = $this->postJson('/api/auth/reset-password', [
            'email' => 'mitra@mogokin.id',
            'otp' => $tokenRecord->token,
            'password' => 'mitraBaru123',
            'password_confirmation' => 'mitraBaru123',
        ]);
        $resetResponse->assertStatus(200)
            ->assertJsonPath('data.role', 'mitra');
    }
}
