<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\User;
use App\Models\Withdrawal;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminWithdrawalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    /* -----------------------------------------------------------------
     * Helper
     * ----------------------------------------------------------------- */

    private function admin(): User
    {
        return User::where('email', 'admin@mogokin.id')->first();
    }

    private function mitra(): User
    {
        // mitra@mogokin.id = Budi Santoso, punya pendapatan lunas dari seeder
        return User::where('email', 'mitra@mogokin.id')->first();
    }

    /**
     * Siapkan rekening pencairan mitra agar bisa mengajukan penarikan.
     */
    private function siapkanRekening(User $mitra): void
    {
        $mitra->update([
            'bank_name' => 'BCA',
            'bank_account_number' => '1234567890',
            'bank_account_holder' => 'Budi Santoso',
        ]);
    }

    /**
     * Hitung saldo tersedia memakai rumus yang sama dengan
     * Api\WithdrawalController::store():
     * totalEarnings − sum(amount where status IN pending,processing,paid).
     */
    private function saldoTersedia(User $mitra): float
    {
        $totalEarnings = (float) Payment::whereHas('serviceRequest', fn ($q) => $q->where('mitra_id', $mitra->id))
            ->where('payment_status', 'paid')
            ->sum('mitra_earnings');

        $totalWithdrawn = (float) Withdrawal::where('user_id', $mitra->id)
            ->whereIn('status', ['pending', 'processing', 'paid'])
            ->sum('amount');

        return $totalEarnings - $totalWithdrawn;
    }

    /* -----------------------------------------------------------------
     * 1. Kontrol akses: non-admin → 403
     * ----------------------------------------------------------------- */

    public function test_pengendara_cannot_access_withdrawal_routes(): void
    {
        $user = User::where('email', 'user@mogokin.id')->first();
        $withdrawal = Withdrawal::factory()->create(['user_id' => $this->mitra()->id]);

        $this->actingAs($user, 'web')->get('/admin/penarikan')->assertStatus(403);
        $this->actingAs($user, 'web')->post("/admin/penarikan/{$withdrawal->id}/approve")->assertStatus(403);
        $this->actingAs($user, 'web')->post("/admin/penarikan/{$withdrawal->id}/reject", ['note' => 'Alasan valid'])->assertStatus(403);
    }

    public function test_guest_cannot_access_withdrawal_routes(): void
    {
        $withdrawal = Withdrawal::factory()->create(['user_id' => $this->mitra()->id]);

        // Belum login: middleware admin mengarahkan ke halaman login admin.
        $this->get('/admin/penarikan')->assertRedirect(route('admin.login'));
        $this->post("/admin/penarikan/{$withdrawal->id}/approve")->assertRedirect(route('admin.login'));
        $this->post("/admin/penarikan/{$withdrawal->id}/reject", ['note' => 'Alasan valid'])->assertRedirect(route('admin.login'));
    }

    /* -----------------------------------------------------------------
     * 2. Admin dapat membuka daftar & daftar tidak kosong
     * ----------------------------------------------------------------- */

    public function test_admin_can_view_withdrawal_index_with_data(): void
    {
        $mitra = $this->mitra();
        $this->siapkanRekening($mitra);
        $token = $mitra->createToken('test')->plainTextToken;
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mitra/withdrawals', ['amount' => 100000])
            ->assertStatus(201);

        $response = $this->actingAs($this->admin(), 'web')->get('/admin/penarikan');

        $response->assertStatus(200);
        $response->assertSee('Penarikan Saldo Mitra');
        $response->assertSee('Budi Santoso');
        $this->assertGreaterThan(0, Withdrawal::count());
    }

    /* -----------------------------------------------------------------
     * 3. Filter status
     * ----------------------------------------------------------------- */

    public function test_index_filter_status_pending_only_shows_pending(): void
    {
        $mitra = $this->mitra();
        Withdrawal::factory()->create(['user_id' => $mitra->id, 'amount' => 60000, 'status' => 'pending']);
        Withdrawal::factory()->create(['user_id' => $mitra->id, 'amount' => 70000, 'status' => 'paid', 'processed_at' => now()]);

        $response = $this->actingAs($this->admin(), 'web')->get('/admin/penarikan?status=pending');

        $response->assertStatus(200);
        // Nominal pending (60rb) muncul, nominal paid (70rb) tersaring keluar.
        $response->assertSee('Rp 60.000');
        $response->assertDontSee('Rp 70.000');
        $this->assertEquals(1, Withdrawal::where('status', 'pending')->count());
    }

    /* -----------------------------------------------------------------
     * 4. Approve → paid + processed_at
     * ----------------------------------------------------------------- */

    public function test_admin_can_approve_withdrawal_to_paid(): void
    {
        $withdrawal = Withdrawal::factory()->create([
            'user_id' => $this->mitra()->id,
            'amount' => 100000,
            'status' => 'pending',
            'processed_at' => null,
        ]);

        $response = $this->actingAs($this->admin(), 'web')
            ->post("/admin/penarikan/{$withdrawal->id}/approve");

        $response->assertRedirect(route('admin.penarikan.index'));
        $response->assertSessionHas('success');

        $withdrawal->refresh();
        $this->assertEquals('paid', $withdrawal->status);
        $this->assertNotNull($withdrawal->processed_at);
    }

    /* -----------------------------------------------------------------
     * 5 & 6. Reject: butuh note & menyimpan note
     * ----------------------------------------------------------------- */

    public function test_admin_reject_requires_note(): void
    {
        $withdrawal = Withdrawal::factory()->create([
            'user_id' => $this->mitra()->id,
            'amount' => 100000,
            'status' => 'pending',
        ]);

        // POST form biasa → validasi gagal, redirect balik dengan error session.
        $this->actingAs($this->admin(), 'web')
            ->post("/admin/penarikan/{$withdrawal->id}/reject", ['note' => ''])
            ->assertSessionHasErrors('note');

        // POST JSON → 422.
        $this->actingAs($this->admin(), 'web')
            ->postJson("/admin/penarikan/{$withdrawal->id}/reject", ['note' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors('note');

        $withdrawal->refresh();
        // Status TIDAK berubah ketika validasi gagal.
        $this->assertEquals('pending', $withdrawal->status);
        $this->assertNull($withdrawal->note);
        $this->assertNull($withdrawal->processed_at);
    }

    public function test_admin_can_reject_withdrawal_with_note(): void
    {
        $withdrawal = Withdrawal::factory()->create([
            'user_id' => $this->mitra()->id,
            'amount' => 100000,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->admin(), 'web')
            ->post("/admin/penarikan/{$withdrawal->id}/reject", [
                'note' => 'Rekening tujuan tidak valid atau atas nama pihak lain.',
            ]);

        $response->assertRedirect(route('admin.penarikan.index'));
        $response->assertSessionHas('success');

        $withdrawal->refresh();
        $this->assertEquals('rejected', $withdrawal->status);
        $this->assertEquals('Rekening tujuan tidak valid atau atas nama pihak lain.', $withdrawal->note);
        $this->assertNotNull($withdrawal->processed_at);
    }

    /* -----------------------------------------------------------------
     * 7. PALING PENTING — saldo kembali setelah reject (uji lewat API mitra)
     * ----------------------------------------------------------------- */

    public function test_balance_is_restored_after_reject_via_mitra_api(): void
    {
        $mitra = $this->mitra();
        $this->siapkanRekening($mitra);

        $totalEarnings = (float) Payment::whereHas('serviceRequest', fn ($q) => $q->where('mitra_id', $mitra->id))
            ->where('payment_status', 'paid')
            ->sum('mitra_earnings');
        $this->assertGreaterThan(0, $totalEarnings, 'Seeder harus memberi mitra pendapatan lunas.');

        $token = $mitra->createToken('test')->plainTextToken;

        // (a) Mitra punya saldo cukup. Tarik SELURUH saldo agar sisa jadi 0,
        // sehingga pengajuan kedua pasti ditolak karena saldo habis.
        $nominal = (float) $totalEarnings;
        $this->assertGreaterThanOrEqual(50000, $nominal, 'Saldo mitra harus di atas minimum penarikan.');
        $this->assertEquals($nominal, $this->saldoTersedia($mitra));

        // (b) Mitra mengajukan penarikan → saldo berkurang habis.
        $ajukan = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mitra/withdrawals', ['amount' => $nominal]);
        $ajukan->assertStatus(201);
        $withdrawalId = $ajukan->json('data.id');
        $this->assertEquals(0.0, $this->saldoTersedia($mitra));

        // Pengajuan kedua dengan nominal sama HARUS ditolak: saldo sudah terpakai.
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mitra/withdrawals', ['amount' => $nominal])
            ->assertStatus(422);

        // (c) Admin menolak penarikan.
        $this->actingAs($this->admin(), 'web')
            ->post("/admin/penarikan/{$withdrawalId}/reject", ['note' => 'Nomor rekening tidak sesuai nama pemilik.'])
            ->assertRedirect(route('admin.penarikan.index'));

        // Saldo tersedia harus UTUH kembali.
        $this->assertEquals($totalEarnings, $this->saldoTersedia($mitra), 'Saldo mitra harus pulih setelah penolakan.');
        $this->assertEquals('rejected', Withdrawal::find($withdrawalId)->status);

        // (d) Mitra KINI bisa mengajukan penarikan lagi dengan nominal sama.
        $ajukan2 = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/mitra/withdrawals', ['amount' => $nominal]);

        $ajukan2->assertStatus(201)
            ->assertJsonPath('data.status', 'pending');
        // Bandingkan longgar: nominal bisa datang sebagai int atau float dari JSON.
        $this->assertEquals((float) $nominal, (float) $ajukan2->json('data.amount'));
    }

    /* -----------------------------------------------------------------
     * 8. Approve penarikan yang sudah rejected → tetap rejected (kontrak)
     * ----------------------------------------------------------------- */

    public function test_approve_on_rejected_withdrawal_leaves_status_unchanged(): void
    {
        $rejectedAt = now()->subDay();
        $withdrawal = Withdrawal::factory()->create([
            'user_id' => $this->mitra()->id,
            'amount' => 100000,
            'status' => 'rejected',
            'note' => 'Sudah ditolak sebelumnya.',
            'processed_at' => $rejectedAt,
        ]);

        $response = $this->actingAs($this->admin(), 'web')
            ->post("/admin/penarikan/{$withdrawal->id}/approve");

        // Controller saat ini `return` diam-diam lalu tetap redirect ke index.
        $response->assertRedirect(route('admin.penarikan.index'));

        $withdrawal->refresh();
        // Kontrak tertulis: status tetap rejected, processed_at tidak berubah.
        $this->assertEquals('rejected', $withdrawal->status);
        $this->assertEquals($rejectedAt->toDateTimeString(), $withdrawal->processed_at->toDateTimeString());
    }
}
