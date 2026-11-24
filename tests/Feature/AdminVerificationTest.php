<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Verification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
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

        $response->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Verifications/Index')
                ->where('verifications.data', function ($rows) {
                    $names = collect($rows)->pluck('user.workshop_name')->all();

                    return in_array('Bengkel Sinar Jaya', $names, true)
                        && in_array('Bengkel Berkah Abadi', $names, true)
                        && in_array('Bengkel Hendro Jaya', $names, true);
                })
            );
    }

    public function test_admin_can_filter_verifications_by_status()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();

        $response = $this->actingAs($admin, 'web')->get('/admin/bengkel?status=pending');

        $response->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Verifications/Index')
                ->where('filters.status', 'pending')
                ->where('verifications.data', function ($rows) {
                    $names = collect($rows)->pluck('user.workshop_name')->all();

                    return in_array('Bengkel Berkah Abadi', $names, true)
                        && ! in_array('Bengkel Sinar Jaya', $names, true);
                })
            );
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

        $response->assertSessionHasErrors('rejection_reason');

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

        $response = $this->actingAs($admin, 'web')->get('/admin/bengkel?search=Jaya');
        $response->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Verifications/Index')
                ->where('filters.search', 'Jaya')
                ->where('verifications.data', fn ($rows) => collect($rows)->pluck('user.workshop_name')->contains('Bengkel Sinar Jaya'))
            );

        $responseEmpty = $this->actingAs($admin, 'web')->get('/admin/bengkel?search=BengkelTidakAdaXYZ');
        $responseEmpty->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Verifications/Index')
                ->has('verifications.data', 0)
            );
    }

    public function test_admin_can_access_data_bengkel_and_view_workshop_transactions()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();
        $mitra = User::where('email', 'mitra@mogokin.id')->first();

        $response = $this->actingAs($admin, 'web')->get('/admin/bengkel');
        $response->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Verifications/Index')
                ->where('totalMitraUsers', User::where('role', 'mitra')->count())
                ->has('counts.all')
                ->has('counts.pending')
                ->has('counts.approved')
                ->has('counts.rejected')
                ->where('verifications.data', fn ($rows) => collect($rows)->pluck('user.workshop_name')->contains('Bengkel Sinar Jaya'))
            );

        $responseShow = $this->actingAs($admin, 'web')->get("/admin/bengkel/{$mitra->latestVerification->id}");
        $responseShow->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Verifications/Show')
                ->where('verification.user.id', $mitra->id)
                ->has('verification.documents.id_card')
                ->has('verification.documents.workshop_photo')
                ->has('verification.documents.business_permit')
                ->has('verification.documents.mechanic_certificate')
                ->has('orders')
                ->has('summary.totalOrders')
                ->has('summary.totalEarnings')
                ->has('summary.avgRating')
            );
    }

    public function test_pending_verification_displays_7_days_sla_countdown_timer()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();
        $mitraPending = User::where('email', 'mitra2@mogokin.id')->first();

        $response = $this->actingAs($admin, 'web')->get("/admin/bengkel/{$mitraPending->id}");

        $response->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Verifications/Show')
                ->where('verification.verification_status', 'pending')
                ->where('verification.created_at_timestamp_ms', fn ($ts) => is_int($ts) && $ts > 0)
            );
    }

    public function test_auto_reject_expired_verifications_after_7_days()
    {
        $mitra = User::where('email', 'mitra2@mogokin.id')->first();
        $verification = $mitra->latestVerification;

        $verification->created_at = now()->subDays(8);
        $verification->verification_status = 'pending';
        $verification->save();

        $this->assertEquals('pending', $verification->fresh()->verification_status);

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

        $verification->created_at = now()->subDays(8);
        $verification->verification_status = 'pending';
        $verification->save();

        $response = $this->actingAs($admin, 'web')->get("/admin/bengkel/{$verification->id}");
        $response->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Verifications/Show')
                ->where('verification.verification_status', 'rejected')
            );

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

        $response->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Verifications/Index')
                ->has('verifications.data.0.documents.id_card')
                ->has('verifications.data.0.documents.workshop_photo')
            );
    }

    public function test_bengkel_index_displays_belum_diunggah_when_files_empty_and_never_renders_pending()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();
        $mitra = User::where('email', 'mitra2@mogokin.id')->first();
        $verification = $mitra->latestVerification;

        $verification->update([
            'id_card_photo' => null,
            'workshop_photo' => 'pending',
        ]);

        $response = $this->actingAs($admin, 'web')->get('/admin/bengkel');

        $response->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Verifications/Index')
                ->where('verifications.data', function ($rows) use ($verification) {
                    $row = collect($rows)->firstWhere('id', $verification->id);
                    if (! $row) {
                        return false;
                    }

                    return $row['documents']['id_card']['uploaded'] === false
                        && $row['documents']['id_card']['url'] === null
                        && $row['documents']['workshop_photo']['uploaded'] === false
                        && $row['documents']['workshop_photo']['url'] === null;
                })
            );
    }

    public function test_bengkel_index_provides_new_tab_link_for_non_image_files()
    {
        $admin = User::where('email', 'admin@mogokin.id')->first();
        $mitra = User::where('email', 'mitra@mogokin.id')->first();
        $verification = $mitra->latestVerification;

        $verification->update([
            'id_card_photo' => 'verifications/dokumen_ktp.pdf',
        ]);

        $response = $this->actingAs($admin, 'web')->get('/admin/bengkel');

        $response->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Verifications/Index')
                ->where('verifications.data', function ($rows) use ($verification) {
                    $row = collect($rows)->firstWhere('id', $verification->id);
                    if (! $row) {
                        return false;
                    }

                    return $row['documents']['id_card']['uploaded'] === true
                        && $row['documents']['id_card']['is_image'] === false
                        && $row['documents']['id_card']['url'] === "/admin/bengkel/{$verification->id}/document/id_card";
                })
            );
    }
}
