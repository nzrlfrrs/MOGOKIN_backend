<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Verification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_non_admin_cannot_access_verification_index()
    {
        $mitra = User::where('email', 'mitra@mogokin.id')->first();

        $response = $this->actingAs($mitra, 'web')->get('/admin/bengkel');

        $response->assertStatus(403);
    }

    public function test_admin_can_view_verifications_list()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();

        $response = $this->actingAs($admin, 'web')->get('/admin/bengkel');

        $response->assertStatus(200);
        $response->assertSee('Bengkel Sinar Jaya');
        $response->assertSee('Bengkel Berkah Abadi');
        $response->assertSee('Bengkel Hendro Jaya');
    }

    public function test_admin_can_filter_verifications_by_status()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();

        $response = $this->actingAs($admin, 'web')->get('/admin/bengkel?status=pending');

        $response->assertStatus(200);
        $response->assertSee('Bengkel Berkah Abadi');
        $response->assertDontSee('Bengkel Sinar Jaya');
    }

    public function test_admin_can_approve_verification()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();
        $mitra = User::where('email', 'mitra2@mogokin.id')->first();
        $verification = $mitra->latestVerification;

        $this->assertEquals('pending', $verification->verification_status);

        $response = $this->actingAs($admin, 'web')
            ->post("/admin/bengkel/{$verification->id}/approve");

        $response->assertRedirect("/admin/bengkel/{$verification->id}");
        $response->assertSessionHas('success');

        $verification->refresh();
        $this->assertEquals('approved', $verification->verification_status);
        $this->assertNotNull($verification->verified_at);
        $this->assertNull($verification->rejection_reason);
    }

    public function test_admin_cannot_approve_verification_when_required_documents_missing()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();
        $mitra = User::where('email', 'mitra2@mogokin.id')->first();
        $verification = $mitra->latestVerification;

        // Kosongkan foto fisik bengkel (NULL)
        $verification->update([
            'workshop_photo' => null,
        ]);

        $response = $this->actingAs($admin, 'web')
            ->post("/admin/bengkel/{$verification->id}/approve");

        $response->assertRedirect("/admin/bengkel/{$verification->id}");
        $response->assertSessionHas('error');

        $verification->refresh();
        $this->assertEquals('pending', $verification->verification_status);
        $this->assertNull($verification->verified_at);
    }

    public function test_admin_reject_requires_rejection_reason()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();
        $mitra = User::where('email', 'mitra2@mogokin.id')->first();
        $verification = $mitra->latestVerification;

        $response = $this->actingAs($admin, 'web')
            ->post("/admin/bengkel/{$verification->id}/reject", [
                'rejection_reason' => '',
            ]);

        // Validasi form server menolak input kosong dengan 302 back dengan error session
        $response->assertSessionHasErrors('rejection_reason');

        // Jika request via JSON harus 422
        $jsonResponse = $this->actingAs($admin, 'web')
            ->postJson("/admin/bengkel/{$verification->id}/reject", [
                'rejection_reason' => '',
            ]);
        $jsonResponse->assertStatus(422);

        $verification->refresh();
        $this->assertEquals('pending', $verification->verification_status);
    }

    public function test_admin_can_reject_verification_with_valid_reason()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();
        $mitra = User::where('email', 'mitra2@mogokin.id')->first();
        $verification = $mitra->latestVerification;

        $response = $this->actingAs($admin, 'web')
            ->post("/admin/bengkel/{$verification->id}/reject", [
                'rejection_reason' => 'Foto KTP dan NIB yang diunggah buram dan tidak terbaca.',
            ]);

        $response->assertRedirect("/admin/bengkel/{$verification->id}");

        $verification->refresh();
        $this->assertEquals('rejected', $verification->verification_status);
        $this->assertEquals('Foto KTP dan NIB yang diunggah buram dan tidak terbaca.', $verification->rejection_reason);
        $this->assertNotNull($verification->verified_at);
    }

    public function test_mitra_can_upload_document_via_api()
    {
        Storage::fake('local');

        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        // Hapus verification lama agar NIK unik tidak tabrakan
        $mitra->verifications()->delete();

        $token = $mitra->createToken('test_token')->plainTextToken;

        $file = UploadedFile::fake()->create('ktp_baru.jpg', 500, 'image/jpeg');

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/mitra/documents', [
                'type' => 'id_card',
                'file' => $file,
                'id_card_number' => '3301234567890001',
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Dokumen berhasil diunggah.',
                'data' => [
                    'type' => 'id_card',
                ],
            ]);

        $verification = $mitra->fresh()->latestVerification;
        $this->assertNotNull($verification->id_card_photo);
        $this->assertEquals('3301234567890001', $verification->id_card_number);
    }

    public function test_mitra_upload_only_ktp_leaves_workshop_photo_null_and_not_pending()
    {
        Storage::fake('local');

        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $mitra->verifications()->delete();

        $token = $mitra->createToken('test_token')->plainTextToken;

        $file = UploadedFile::fake()->create('ktp_saya.jpg', 500, 'image/jpeg');

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/mitra/documents', [
                'type' => 'id_card',
                'file' => $file,
                'id_card_number' => '3301234567899999',
            ]);

        $response->assertStatus(200);

        $verification = $mitra->fresh()->latestVerification;
        $this->assertNotNull($verification->id_card_photo);
        $this->assertNull($verification->workshop_photo);
        $this->assertNotEquals('pending', $verification->workshop_photo);
    }

    public function test_admin_can_search_verifications_by_workshop_or_owner_name()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();

        // Cari berdasarkan nama bengkel 'Jaya'
        $response = $this->actingAs($admin, 'web')->get('/admin/bengkel?search=Jaya');
        $response->assertStatus(200);
        $response->assertSee('Bengkel Sinar Jaya');

        // Cari string yang tidak ada
        $responseEmpty = $this->actingAs($admin, 'web')->get('/admin/bengkel?search=BengkelTidakAdaXYZ');
        $responseEmpty->assertStatus(200);
        $responseEmpty->assertDontSee('Bengkel Sinar Jaya');
    }

    public function test_admin_can_access_data_bengkel_and_view_workshop_transactions()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();
        $mitra = User::where('email', 'mitra@mogokin.id')->first();

        // 1. Akses halaman index Data Bengkel
        $response = $this->actingAs($admin, 'web')->get('/admin/bengkel');
        $response->assertStatus(200);
        $response->assertSee('Data Bengkel Mitra');
        $response->assertSee('Total Bengkel Terdaftar');
        $response->assertSee('Bengkel Sinar Jaya');

        // 2. Akses halaman detail Data Bengkel
        $responseShow = $this->actingAs($admin, 'web')->get("/admin/bengkel/{$mitra->id}");
        $responseShow->assertStatus(200);
        $responseShow->assertSee('Profil & Berkas Legalitas', false);
        $responseShow->assertSee('Riwayat Transaksi & Order', false);
        $responseShow->assertSee('Ketentuan Verifikasi:');
        $responseShow->assertSee('Opsional');
    }

    public function test_pending_verification_displays_7_days_sla_countdown_timer()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();
        $mitraPending = User::where('email', 'mitra2@mogokin.id')->first();

        $response = $this->actingAs($admin, 'web')->get("/admin/bengkel/{$mitraPending->id}");

        $response->assertStatus(200);
        $response->assertSee('Target SLA Peninjauan Berkas:');
        $response->assertSee('Hari');
        $response->assertSee('Reset 7 Hari');
        $response->assertSee('id="sla-progress-bar"', false);
    }

    public function test_auto_reject_expired_verifications_after_7_days()
    {
        $mitra = User::where('email', 'mitra2@mogokin.id')->first();
        $verification = $mitra->latestVerification;

        // Set created_at ke 8 hari yang lalu (melebihi SLA 7 hari)
        $verification->created_at = now()->subDays(8);
        $verification->verification_status = 'pending';
        $verification->save();

        $this->assertEquals('pending', $verification->fresh()->verification_status);

        // Jalankan auto-reject
        $count = Verification::autoRejectExpired();
        $this->assertGreaterThanOrEqual(1, $count);

        $verification->refresh();
        $this->assertEquals('rejected', $verification->verification_status);
        $this->assertNotNull($verification->verified_at);
        $this->assertStringContainsString('SLA 7 hari', $verification->rejection_reason);
    }

    public function test_auto_reject_triggered_when_admin_visits_verification_page()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();
        $mitra = User::where('email', 'mitra2@mogokin.id')->first();
        $verification = $mitra->latestVerification;

        // Set created_at ke 8 hari yang lalu
        $verification->created_at = now()->subDays(8);
        $verification->verification_status = 'pending';
        $verification->save();

        // Kunjungi halaman verifikasi bengkel
        $response = $this->actingAs($admin, 'web')->get("/admin/bengkel/{$verification->id}");
        $response->assertStatus(200);

        $verification->refresh();
        $this->assertEquals('rejected', $verification->verification_status);
    }

    public function test_artisan_command_auto_rejects_expired_verifications()
    {
        $mitra = User::where('email', 'mitra2@mogokin.id')->first();
        $verification = $mitra->latestVerification;

        $verification->created_at = now()->subDays(9);
        $verification->verification_status = 'pending';
        $verification->save();

        $this->artisan('verifications:auto-reject')
            ->expectsOutputToContain('Berhasil menolak otomatis')
            ->assertExitCode(0);

        $verification->refresh();
        $this->assertEquals('rejected', $verification->verification_status);
    }

    public function test_bengkel_index_replaces_periksa_berkas_with_inline_modal_preview()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();

        $response = $this->actingAs($admin, 'web')->get('/admin/bengkel');

        $response->assertStatus(200);
        // Tombol Periksa Berkas diganti pratinjau inline
        $response->assertDontSee('Periksa Berkas');
        $response->assertSee('Pratinjau Berkas');
        // Tiap berkas tampil sebagai thumbnail 120px di dalam modal
        $response->assertSee('120px');
    }

    public function test_bengkel_index_displays_belum_diunggah_when_files_empty_and_never_renders_pending()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();
        $mitra = User::where('email', 'mitra2@mogokin.id')->first();
        $verification = $mitra->latestVerification;

        // Set berkas menjadi empty dan 'pending' untuk verifikasi penanganan
        $verification->update([
            'id_card_photo' => null,
            'workshop_photo' => 'pending',
        ]);

        $response = $this->actingAs($admin, 'web')->get('/admin/bengkel');

        $response->assertStatus(200);
        // Tampilkan teks 'Belum diunggah'
        $response->assertSee('Belum diunggah');
        // Jangan pernah menampilkan path 'pending'
        $response->assertDontSee('src="pending"');
        $response->assertDontSee("src='pending'");
        $response->assertDontSee('pending.jpg');
    }

    public function test_bengkel_index_provides_new_tab_link_for_non_image_files()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $verification = $mitra->latestVerification;

        // Set KTP menjadi file non-gambar (PDF)
        $verification->update([
            'id_card_photo' => 'verifications/dokumen_ktp.pdf',
        ]);

        $response = $this->actingAs($admin, 'web')->get('/admin/bengkel');

        $response->assertStatus(200);
        // Menyediakan tautan buka tab baru
        $response->assertSee('Buka tab baru');
        $response->assertSee('target="_blank"', false);
    }
}
