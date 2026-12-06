<?php

namespace Tests\Feature;

use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Verification;
use App\Services\UasMitraAssetSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UasMitraAssetSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_all_generates_four_documents_for_all_mitra_without_changing_verification_status(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $admin = User::create([
            'name' => 'Admin UAS',
            'email' => 'admin-uas@mogokin.id',
            'password' => Hash::make('password123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $mitraApproved = User::create([
            'name' => 'Budi Santoso',
            'email' => 'mitra-approved-uas@mogokin.id',
            'password' => Hash::make('password123'),
            'role' => 'mitra',
            'workshop_name' => 'Bengkel Sinar Jaya',
            'workshop_address' => 'Jl. Pandanaran No. 58, Semarang',
            'is_active' => true,
        ]);
        $approvedAt = now()->subDays(5)->startOfSecond();
        Verification::create([
            'user_id' => $mitraApproved->id,
            'id_card_number' => '3374011203890001',
            'id_card_photo' => 'verifications/legacy_missing.jpg',
            'workshop_photo' => 'verifications/legacy_workshop.jpg',
            'business_permit' => null,
            'mechanic_certificate' => null,
            'verification_status' => 'approved',
            'verified_at' => $approvedAt,
        ]);

        $mitraRejected = User::create([
            'name' => 'Hendro Wijaya',
            'email' => 'mitra-rejected-uas@mogokin.id',
            'password' => Hash::make('password123'),
            'role' => 'mitra',
            'workshop_name' => 'Bengkel Hendro Jaya',
            'workshop_address' => 'Jl. Majapahit No. 88, Semarang',
            'is_active' => false,
        ]);
        Verification::create([
            'user_id' => $mitraRejected->id,
            'id_card_number' => '3374031905850003',
            'id_card_photo' => 'verifications/blur.jpg',
            'workshop_photo' => 'verifications/blur_shop.jpg',
            'verification_status' => 'rejected',
            'rejection_reason' => 'Foto buram sebelumnya.',
            'verified_at' => now()->subDays(2),
        ]);

        $mitraNoVerification = User::create([
            'name' => 'Agus Setiawan',
            'email' => 'mitra-new-uas@mogokin.id',
            'password' => Hash::make('password123'),
            'role' => 'mitra',
            'workshop_name' => 'Bengkel Berkah Abadi',
            'workshop_address' => 'Jl. Pemuda No. 120, Semarang',
            'is_active' => false,
        ]);

        $stats = app(UasMitraAssetSyncService::class)->syncAll();
        $this->assertSame(3, $stats['mitras_synced']);

        foreach ([$mitraApproved, $mitraRejected, $mitraNoVerification] as $mitra) {
            $ver = Verification::where('user_id', $mitra->id)->latest('id')->first();
            $this->assertNotNull($ver);
            $this->assertMatchesRegularExpression('/^\d{16}$/', (string) $ver->id_card_number);

            Storage::disk('local')->assertExists($ver->id_card_photo);
            Storage::disk('local')->assertExists($ver->workshop_photo);
            Storage::disk('local')->assertExists($ver->business_permit);
            Storage::disk('local')->assertExists($ver->mechanic_certificate);

            if ($mitra->is_active) {
                $this->app['auth']->forgetGuards();
                $this->actingAs($mitra, 'sanctum')
                    ->get('/api/mitra/documents')
                    ->assertOk()
                    ->assertJsonPath('data.documents.id_card.uploaded', true)
                    ->assertJsonPath('data.documents.workshop_photo.uploaded', true)
                    ->assertJsonPath('data.documents.business_permit.uploaded', true)
                    ->assertJsonPath('data.documents.mechanic_certificate.uploaded', true);
            }
        }

        // Status verifikasi wajib tetap terjaga seperti semula
        $this->assertSame('approved', $mitraApproved->latestVerification->fresh()->verification_status);
        $this->assertSame('rejected', $mitraRejected->latestVerification->fresh()->verification_status);
        $this->assertSame('Foto buram sebelumnya.', $mitraRejected->latestVerification->fresh()->rejection_reason);
        $this->assertSame('pending', $mitraNoVerification->latestVerification->fresh()->verification_status);

        // Endpoint admin document preview tidak lagi fallback SVG placeholder (baik approved maupun rejected)
        foreach ([$mitraApproved->latestVerification->fresh(), $mitraRejected->latestVerification->fresh()] as $ver) {
            foreach (['id_card', 'workshop_photo', 'business_permit', 'mechanic_certificate'] as $docType) {
                $this->app['auth']->forgetGuards();
                $docResp = $this->actingAs($admin, 'web')
                    ->get("/admin/bengkel/{$ver->id}/document/{$docType}");
                $docResp->assertOk();
                $this->assertNotSame('image/svg+xml', $docResp->headers->get('Content-Type'));
            }
        }

        // Idempoten saat dijalankan ulang
        $statsSecond = app(UasMitraAssetSyncService::class)->syncAll();
        $this->assertSame(3, $statsSecond['mitras_synced']);
    }

    public function test_sync_all_diversifies_duplicate_avatars_and_cleans_junk_order_data(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        // Buat 2 akun berbagi file avatar duplikat yang sama dan 1 akun dengan avatar personal unik
        $duplicateBytes = $this->createSampleJpegBytes(120, 120, [200, 30, 30]);
        $uniqueBytes = $this->createSampleJpegBytes(120, 120, [20, 140, 130]);
        Storage::disk('public')->put('avatars/dup_a.jpg', $duplicateBytes);
        Storage::disk('public')->put('avatars/dup_b.jpg', $duplicateBytes);
        Storage::disk('public')->put('avatars/personal_ok.jpg', $uniqueBytes);

        $riderMissing = User::create([
            'name' => 'Rina Putri',
            'email' => 'rina-uas@mogokin.id',
            'password' => Hash::make('password123'),
            'role' => 'user',
            'profile_photo' => null,
        ]);

        $riderUnique = User::create([
            'name' => 'Damar Pratama',
            'email' => 'damar-uas@mogokin.id',
            'password' => Hash::make('password123'),
            'role' => 'user',
            'profile_photo' => 'avatars/personal_ok.jpg',
        ]);

        $mitraDupA = User::create([
            'name' => 'Mekanik A',
            'email' => 'dup-a-uas@mogokin.id',
            'password' => Hash::make('password123'),
            'role' => 'mitra',
            'workshop_name' => 'Bengkel A',
            'profile_photo' => 'avatars/dup_a.jpg',
        ]);

        $mitraDupB = User::create([
            'name' => 'Mekanik B',
            'email' => 'dup-b-uas@mogokin.id',
            'password' => Hash::make('password123'),
            'role' => 'mitra',
            'workshop_name' => 'Bengkel B',
            'profile_photo' => 'avatars/dup_b.jpg',
        ]);

        $vehicle = Vehicle::create([
            'user_id' => $riderMissing->id,
            'name' => 'Honda Vario 125',
            'plate' => 'H 2212 BH',
            'color' => 'Hitam',
            'is_primary' => true,
        ]);

        // Screenshot ponsel tinggi (rasio 200x480) + diagnosis nyeleneh 'bigger'
        Storage::disk('public')->put(
            'inspections/tall_screenshot.png',
            $this->createSamplePngBytes(200, 480)
        );
        // Foto inspeksi asli landscape 4:3 (harus tetap dipertahankan)
        Storage::disk('public')->put(
            'inspections/valid_photo.jpg',
            $this->createSampleJpegBytes(400, 300, [50, 90, 120])
        );

        $junkOrder = ServiceRequest::create([
            'service_code' => 'MGN-20261203-0002',
            'user_id' => $riderMissing->id,
            'mitra_id' => $mitraDupA->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'mesin_mogok',
            'problem_description' => 'Motor mendadak mati.',
            'diagnosis' => 'bigger',
            'inspection_photo' => 'inspections/tall_screenshot.png',
            'inspection_photos' => ['inspections/tall_screenshot.png'],
            'pickup_address' => 'Semarang',
            'pickup_latitude' => -6.99,
            'pickup_longitude' => 110.42,
            'call_fee' => 10000,
        ]);

        $validOrder = ServiceRequest::create([
            'service_code' => 'MGN-20261205-0008',
            'user_id' => $riderUnique->id,
            'mitra_id' => $mitraDupB->id,
            'vehicle_id' => $vehicle->id,
            'problem_type' => 'ban_bocor',
            'problem_description' => 'Ban belakang kempes.',
            'diagnosis' => 'Paku menancap di ban belakang, sudah ditambal tubeless.',
            'inspection_photo' => 'inspections/valid_photo.jpg',
            'inspection_photos' => ['inspections/valid_photo.jpg'],
            'pickup_address' => 'Semarang',
            'pickup_latitude' => -6.99,
            'pickup_longitude' => 110.42,
            'call_fee' => 10000,
        ]);

        $legacyLog = ServiceStatusLog::create([
            'service_request_id' => $junkOrder->id,
            'status' => 'selesai',
            'is_active' => true,
            'status_at' => now(),
            'notes' => 'Pembayaran lunas via TRANSFER_BANK. Pesanan servis telah selesai.',
        ]);

        $stats = app(UasMitraAssetSyncService::class)->syncAll();

        $this->assertGreaterThanOrEqual(3, $stats['avatars_updated']);
        $this->assertSame(1, $stats['orders_cleaned']);
        $this->assertSame(1, $stats['logs_cleaned']);

        // Avatar unik dipertahankan; duplikat dan kosong didiversifikasi ke file berbeda
        $this->assertSame('avatars/personal_ok.jpg', $riderUnique->fresh()->profile_photo);
        $this->assertNotNull($riderMissing->fresh()->profile_photo);
        $hashA = md5((string) Storage::disk('public')->get((string) $mitraDupA->fresh()->profile_photo));
        $hashB = md5((string) Storage::disk('public')->get((string) $mitraDupB->fresh()->profile_photo));
        $this->assertNotSame($hashA, $hashB);

        // Order nyeleneh dibersihkan; order valid dipertahankan utuh
        $junkFresh = $junkOrder->fresh();
        $this->assertNotSame('bigger', $junkFresh->diagnosis);
        $this->assertNotSame('inspections/tall_screenshot.png', $junkFresh->inspection_photo);
        Storage::disk('public')->assertExists((string) $junkFresh->inspection_photo);

        $validFresh = $validOrder->fresh();
        $this->assertSame('Paku menancap di ban belakang, sudah ditambal tubeless.', $validFresh->diagnosis);
        $this->assertSame('inspections/valid_photo.jpg', $validFresh->inspection_photo);

        // Log lama TRANSFER_BANK dirapikan
        $this->assertSame(
            'Pembayaran lunas via Transfer Bank. Pesanan servis telah selesai.',
            $legacyLog->fresh()->notes
        );
    }

    private function createSampleJpegBytes(int $w, int $h, array $rgb): string
    {
        $im = imagecreatetruecolor($w, $h);
        $c = imagecolorallocate($im, $rgb[0], $rgb[1], $rgb[2]);
        imagefilledrectangle($im, 0, 0, $w, $h, $c);
        ob_start();
        imagejpeg($im, null, 80);
        $bytes = (string) ob_get_clean();
        imagedestroy($im);

        return $bytes;
    }

    private function createSamplePngBytes(int $w, int $h): string
    {
        $im = imagecreatetruecolor($w, $h);
        $c = imagecolorallocate($im, 255, 255, 255);
        imagefilledrectangle($im, 0, 0, $w, $h, $c);
        ob_start();
        imagepng($im, null, 6);
        $bytes = (string) ob_get_clean();
        imagedestroy($im);

        return $bytes;
    }
}
