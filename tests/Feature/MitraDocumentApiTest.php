<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Verification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MitraDocumentApiTest extends TestCase
{
    use RefreshDatabase;

    private function tinyPngUpload(string $name = 'doc.png'): UploadedFile
    {
        $pngBytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
        );

        return UploadedFile::fake()->createWithContent($name, $pngBytes);
    }

    public function test_index_returns_empty_document_state_when_mitra_has_no_verification(): void
    {
        $mitra = User::factory()->create([
            'role' => 'mitra',
            'is_active' => true,
        ]);

        $response = $this->actingAs($mitra, 'sanctum')
            ->getJson('/api/mitra/documents');

        $response
            ->assertStatus(200)
            ->assertExactJson([
                'success' => true,
                'message' => 'Data dokumen legalitas bengkel berhasil dimuat.',
                'data' => [
                    'verification_status' => null,
                    'rejection_reason' => null,
                    'verified_at' => null,
                    'id_card_number' => null,
                    'documents' => [
                        'id_card' => ['uploaded' => false, 'filename' => null, 'preview_url' => null],
                        'workshop_photo' => ['uploaded' => false, 'filename' => null, 'preview_url' => null],
                        'business_permit' => ['uploaded' => false, 'filename' => null, 'preview_url' => null],
                        'mechanic_certificate' => ['uploaded' => false, 'filename' => null, 'preview_url' => null],
                    ],
                ],
            ]);
    }

    public function test_index_returns_locked_contract_for_uploaded_documents(): void
    {
        $mitra = User::factory()->create([
            'role' => 'mitra',
            'is_active' => true,
        ]);

        $verifiedAt = Carbon::parse('2026-12-04 10:15:00', 'Asia/Jakarta');
        Verification::create([
            'user_id' => $mitra->id,
            'id_card_number' => '3374012805980004',
            'id_card_photo' => 'verifications/id_card_1_1700000000_abcd1234.png',
            'workshop_photo' => 'verifications/workshop_photo_1_1700000000_ef567890.png',
            'business_permit' => null,
            'mechanic_certificate' => null,
            'verification_status' => 'approved',
            'rejection_reason' => null,
            'verified_at' => $verifiedAt,
        ]);

        $response = $this->actingAs($mitra, 'sanctum')
            ->getJson('/api/mitra/documents');

        $response
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Data dokumen legalitas bengkel berhasil dimuat.')
            ->assertJsonPath('data.verification_status', 'approved')
            ->assertJsonPath('data.rejection_reason', null)
            ->assertJsonPath('data.id_card_number', '3374012805980004')
            ->assertJsonPath('data.documents.id_card.uploaded', true)
            ->assertJsonPath('data.documents.id_card.filename', 'id_card_1_1700000000_abcd1234.png')
            ->assertJsonPath('data.documents.id_card.preview_url', '/api/mitra/documents/id_card')
            ->assertJsonPath('data.documents.workshop_photo.uploaded', true)
            ->assertJsonPath('data.documents.workshop_photo.filename', 'workshop_photo_1_1700000000_ef567890.png')
            ->assertJsonPath('data.documents.workshop_photo.preview_url', '/api/mitra/documents/workshop_photo')
            ->assertJsonPath('data.documents.business_permit.uploaded', false)
            ->assertJsonPath('data.documents.business_permit.filename', null)
            ->assertJsonPath('data.documents.business_permit.preview_url', null)
            ->assertJsonPath('data.documents.mechanic_certificate.uploaded', false)
            ->assertJsonPath('data.documents.mechanic_certificate.filename', null)
            ->assertJsonPath('data.documents.mechanic_certificate.preview_url', null);

        $this->assertNotNull($response->json('data.verified_at'));
    }

    public function test_non_mitra_receives_403_on_index_and_show(): void
    {
        $rider = User::factory()->create([
            'role' => 'user',
            'is_active' => true,
        ]);

        $this->actingAs($rider, 'sanctum')
            ->getJson('/api/mitra/documents')
            ->assertStatus(403);

        $this->actingAs($rider, 'sanctum')
            ->get('/api/mitra/documents/id_card')
            ->assertStatus(403);
    }

    public function test_show_serves_owner_file_from_local_and_public_fallback_and_isolates_mitras(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $mitraA = User::factory()->create(['role' => 'mitra', 'is_active' => true]);
        $mitraB = User::factory()->create(['role' => 'mitra', 'is_active' => true]);

        $pngBytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
        );
        Storage::disk('local')->put('verifications/ktp_mitra_a.png', $pngBytes);
        Storage::disk('public')->put('verifications/workshop_seed_a.png', $pngBytes);

        Verification::create([
            'user_id' => $mitraA->id,
            'id_card_number' => '3374012805980011',
            'id_card_photo' => 'verifications/ktp_mitra_a.png',
            'workshop_photo' => 'verifications/workshop_seed_a.png',
            'verification_status' => 'approved',
        ]);

        // Milik sendiri di disk local -> 200
        $this->actingAs($mitraA, 'sanctum')
            ->get('/api/mitra/documents/id_card')
            ->assertStatus(200);

        // Fallback berkas seed lama di disk public -> 200
        $this->actingAs($mitraA, 'sanctum')
            ->get('/api/mitra/documents/workshop_photo')
            ->assertStatus(200);

        // Belum diunggah -> 404
        $this->actingAs($mitraA, 'sanctum')
            ->getJson('/api/mitra/documents/business_permit')
            ->assertStatus(404);

        // Jenis dokumen tidak valid -> 422
        $this->actingAs($mitraA, 'sanctum')
            ->getJson('/api/mitra/documents/invalid_doc')
            ->assertStatus(422);

        // Isolasi: mitra B tidak bisa melihat berkas mitra A -> 404
        $this->actingAs($mitraB, 'sanctum')
            ->getJson('/api/mitra/documents/id_card')
            ->assertStatus(404);
    }

    public function test_reupload_uses_mime_extension_random_suffix_and_cleans_up_old_file(): void
    {
        Storage::fake('local');

        $mitra = User::factory()->create(['role' => 'mitra', 'is_active' => true]);

        $first = $this->actingAs($mitra, 'sanctum')
            ->post('/api/mitra/documents', [
                'type' => 'id_card',
                'id_card_number' => '3374012805980022',
                'file' => $this->tinyPngUpload('ktp_awal.png'),
            ]);

        $first->assertStatus(200);
        $oldPath = $first->json('data.path');
        $this->assertMatchesRegularExpression(
            '/^verifications\/id_card_' . $mitra->id . '_\d+_[0-9a-f]{8}\.png$/',
            (string) $oldPath
        );
        Storage::disk('local')->assertExists($oldPath);

        $second = $this->actingAs($mitra, 'sanctum')
            ->post('/api/mitra/documents', [
                'type' => 'id_card',
                'id_card_number' => '3374012805980022',
                'file' => $this->tinyPngUpload('ktp_baru.png'),
            ]);

        $second->assertStatus(200);
        $newPath = $second->json('data.path');
        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('local')->assertExists($newPath);
        Storage::disk('local')->assertMissing($oldPath);
    }

    public function test_approved_mitra_cannot_overwrite_verified_documents(): void
    {
        Storage::fake('local');

        $mitra = User::factory()->create([
            'role' => 'mitra',
            'is_active' => true,
        ]);

        $verification = Verification::create([
            'user_id' => $mitra->id,
            'id_card_number' => '3374012805980033',
            'id_card_photo' => 'verifications/existing_ktp.png',
            'workshop_photo' => 'verifications/existing_ws.png',
            'verification_status' => 'approved',
        ]);

        $response = $this->actingAs($mitra, 'sanctum')
            ->postJson('/api/mitra/documents', [
                'type' => 'id_card',
                'id_card_number' => '3374012805980033',
                'file' => $this->tinyPngUpload('ktp_replace.png'),
            ]);

        $response
            ->assertStatus(422)
            ->assertJson([
                'success' => false,
            ]);

        $this->assertSame('verifications/existing_ktp.png', $verification->fresh()->id_card_photo);
    }

    public function test_reupload_cleans_up_legacy_file_on_public_disk(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $mitra = User::factory()->create([
            'role' => 'mitra',
            'is_active' => true,
        ]);

        Storage::disk('public')->put('verifications/legacy_workshop.png', 'legacy-bytes');

        Verification::create([
            'user_id' => $mitra->id,
            'id_card_number' => '3374012805980044',
            'id_card_photo' => 'verifications/existing_ktp.png',
            'workshop_photo' => 'verifications/legacy_workshop.png',
            'verification_status' => 'pending',
        ]);

        $response = $this->actingAs($mitra, 'sanctum')
            ->post('/api/mitra/documents', [
                'type' => 'workshop_photo',
                'file' => $this->tinyPngUpload('ws_baru.png'),
            ]);

        $response->assertStatus(200);
        $newPath = (string) $response->json('data.path');
        Storage::disk('local')->assertExists($newPath);
        Storage::disk('public')->assertMissing('verifications/legacy_workshop.png');
    }
}
