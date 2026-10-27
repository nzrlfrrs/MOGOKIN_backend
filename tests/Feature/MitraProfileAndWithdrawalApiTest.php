<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Review;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Verification;
use App\Models\Withdrawal;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MitraProfileAndWithdrawalApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    /* -------------------------------------------------------------
     * 1. PUT /api/mitra/bank-account
     * ------------------------------------------------------------- */

    public function test_non_mitra_cannot_update_bank_account(): void
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $token = $user->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson('/api/mitra/bank-account', [
                'bank_name' => 'BCA',
                'bank_account_number' => '1234567890',
                'bank_account_holder' => 'Jizdan Fahrezi',
            ]);

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Hanya mitra yang dapat mengatur rekening pencairan.',
            ]);
    }

    public function test_mitra_bank_account_validation_rules(): void
    {
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $token = $mitra->createToken('test')->plainTextToken;

        // Nomor rekening tidak valid (kurang dari 8 digit atau ada huruf)
        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson('/api/mitra/bank-account', [
                'bank_name' => 'Bank Mandiri',
                'bank_account_number' => '1234ABC',
                'bank_account_holder' => 'Budi Santoso',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['bank_account_number']);
    }

    public function test_mitra_can_successfully_update_bank_account(): void
    {
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $token = $mitra->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson('/api/mitra/bank-account', [
                'bank_name' => 'Bank Jateng',
                'bank_account_number' => '300123456789',
                'bank_account_holder' => 'Budi Santoso',
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Rekening pencairan berhasil disimpan.',
                'data' => [
                    'bank_name' => 'Bank Jateng',
                    'bank_account_number' => '300123456789',
                    'bank_account_holder' => 'Budi Santoso',
                ],
            ]);

        $mitra->refresh();
        $this->assertEquals('Bank Jateng', $mitra->bank_name);
        $this->assertEquals('300123456789', $mitra->bank_account_number);
        $this->assertEquals('Budi Santoso', $mitra->bank_account_holder);
    }

    /* -------------------------------------------------------------
     * 2. PUT /api/mitra/operating-hours
     * ------------------------------------------------------------- */

    public function test_non_mitra_cannot_update_operating_hours(): void
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $token = $user->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson('/api/mitra/operating-hours', [
                'operational_hours' => [],
                'emergency_24h' => false,
            ]);

        $response->assertStatus(403);
    }

    public function test_mitra_can_update_operating_hours_with_valid_payload(): void
    {
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $token = $mitra->createToken('test')->plainTextToken;

        $schedule = [
            'senin'  => ['open' => '08:00', 'close' => '17:00', 'is_open' => true],
            'selasa' => ['open' => '08:00', 'close' => '17:00', 'is_open' => true],
            'rabu'   => ['open' => '08:00', 'close' => '17:00', 'is_open' => true],
            'kamis'  => ['open' => '08:00', 'close' => '17:00', 'is_open' => true],
            'jumat'  => ['open' => '08:00', 'close' => '17:00', 'is_open' => true],
            'sabtu'  => ['open' => '09:00', 'close' => '15:00', 'is_open' => true],
            'minggu' => ['open' => null,    'close' => null,    'is_open' => false],
        ];

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson('/api/mitra/operating-hours', [
                'operational_hours' => $schedule,
                'emergency_24h' => true,
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Jam operasional berhasil diperbarui.',
                'data' => [
                    'emergency_24h' => true,
                ],
            ]);

        $mitra->refresh();
        $this->assertTrue((bool) $mitra->emergency_24h);
        $this->assertIsArray($mitra->operational_hours);
        $this->assertEquals('08:00', $mitra->operational_hours['senin']['open']);
        $this->assertFalse($mitra->operational_hours['minggu']['is_open']);
    }

    /* -------------------------------------------------------------
     * 3. PUT /api/profile
     * ------------------------------------------------------------- */

    public function test_regular_user_cannot_update_workshop_fields(): void
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $token = $user->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson('/api/profile', [
                'workshop_name' => 'Bengkel Ilegal',
            ]);

        $response->assertStatus(403)
            ->assertJson([
                'success' => false,
                'message' => 'Hanya akun mitra yang dapat mengatur profil bengkel.',
            ]);
    }

    public function test_mitra_can_update_profile_and_description(): void
    {
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $token = $mitra->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson('/api/profile', [
                'name' => 'Budi Santoso S.T.',
                'workshop_name' => 'Bengkel Sinar Jaya Sentosa',
                'description' => 'Melayani servis panggilan darurat dan turun mesin di area Simpang Lima.',
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Profil berhasil diperbarui.',
                'data' => [
                    'name' => 'Budi Santoso S.T.',
                    'workshop_name' => 'Bengkel Sinar Jaya Sentosa',
                    'description' => 'Melayani servis panggilan darurat dan turun mesin di area Simpang Lima.',
                ],
            ]);

        $mitra->refresh();
        $this->assertEquals('Bengkel Sinar Jaya Sentosa', $mitra->workshop_name);
        $this->assertEquals('Melayani servis panggilan darurat dan turun mesin di area Simpang Lima.', $mitra->description);
    }

    /* -------------------------------------------------------------
     * 4. POST /api/mitra/withdrawals & GET /api/mitra/withdrawals
     * ------------------------------------------------------------- */

    public function test_mitra_cannot_withdraw_without_bank_account(): void
    {
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $mitra->update([
            'bank_name' => null,
            'bank_account_number' => null,
            'bank_account_holder' => null,
        ]);

        $token = $mitra->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mitra/withdrawals', [
                'amount' => 50000,
            ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'Anda belum mengatur rekening pencairan. Silakan lengkapi rekening bank terlebih dahulu.',
            ]);
    }

    public function test_mitra_cannot_withdraw_below_minimum_amount(): void
    {
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $mitra->update([
            'bank_name' => 'BCA',
            'bank_account_number' => '1234567890',
            'bank_account_holder' => 'Budi Santoso',
        ]);

        $token = $mitra->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mitra/withdrawals', [
                'amount' => 25000,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['amount']);
    }

    public function test_mitra_withdrawal_consecutive_balance_limit(): void
    {
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $mitra->update([
            'bank_name' => 'BCA',
            'bank_account_number' => '1234567890',
            'bank_account_holder' => 'Budi Santoso',
        ]);

        // Cek total hak pendapatan mitra1 dari seeder (Order 1: 36.000 + Order 2: 252.000 + Order 6: 22.500 = 310.500)
        $totalEarnings = (float) Payment::whereHas('serviceRequest', fn($q) => $q->where('mitra_id', $mitra->id))
            ->where('payment_status', 'paid')
            ->sum('mitra_earnings');

        $this->assertGreaterThanOrEqual(100000, $totalEarnings);

        $token = $mitra->createToken('test')->plainTextToken;

        // 1. Tarik Rp 100.000 (Berhasil)
        $response1 = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mitra/withdrawals', [
                'amount' => 100000,
            ]);

        $response1->assertStatus(201)
            ->assertJson([
                'success' => true,
                'data' => [
                    'amount' => 100000,
                    'status' => 'pending',
                    'bank_name' => 'BCA',
                ],
            ]);

        $availableAfter1 = $totalEarnings - 100000;

        // 2. Tarik kedua melebihi saldo sisa (misal tarik saldo awal + 10.000) -> Harus Ditolak 422
        $response2 = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mitra/withdrawals', [
                'amount' => $availableAfter1 + 50000,
            ]);

        $response2->assertStatus(422)
            ->assertJsonStructure(['success', 'message']);
        $this->assertStringContainsString('Saldo tidak mencukupi', $response2->json('message'));

        // 3. Cek endpoint riwayat penarikan
        $historyResponse = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/mitra/withdrawals');

        $historyResponse->assertStatus(200)
            ->assertJsonCount(1, 'data');
    }

    /* -------------------------------------------------------------
     * 5. GET /api/profile
     * ------------------------------------------------------------- */

    public function test_get_profile_returns_rating_and_verification_status_for_mitra(): void
    {
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $token = $mitra->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/profile');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'id',
                    'name',
                    'email',
                    'phone',
                    'role',
                    'workshop_name',
                    'workshop_address',
                    'is_active',
                    'is_online',
                    'rating',
                    'rating_count',
                    'verification_status',
                    'rejection_reason',
                    'description',
                    'bank_name',
                    'bank_account_number',
                    'bank_account_holder',
                    'operational_hours',
                    'emergency_24h',
                ],
            ]);

        $data = $response->json('data');
        $this->assertEquals('mitra', $data['role']);
        $this->assertNotNull($data['rating']);
        $this->assertGreaterThan(0, $data['rating_count']);
        $this->assertEquals('approved', $data['verification_status']);
    }

    public function test_get_profile_for_regular_user_returns_null_rating_and_no_workshop_fields(): void
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $token = $user->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/profile');

        $response->assertStatus(200);
        $data = $response->json('data');

        $this->assertEquals('user', $data['role']);
        $this->assertNull($data['rating']);
        $this->assertEquals(0, $data['rating_count']);
        $this->assertArrayNotHasKey('workshop_name', $data);
        $this->assertArrayNotHasKey('bank_name', $data);
    }
}
