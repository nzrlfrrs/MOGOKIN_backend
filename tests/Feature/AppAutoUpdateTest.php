<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MobileReleaseService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AppAutoUpdateTest extends TestCase
{
    use RefreshDatabase;

    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Cache::forget(MobileReleaseService::CACHE_KEY);
        $this->tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mogokin_apk_test_' . bin2hex(random_bytes(4));
        mkdir($this->tempDir, 0755, true);
    }

    protected function tearDown(): void
    {
        $storageDir = storage_path(MobileReleaseService::STORAGE_SUBDIR);
        if (is_dir($storageDir)) {
            foreach (glob($storageDir . DIRECTORY_SEPARATOR . '*.{apk,tmp}', GLOB_BRACE) ?: [] as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
        }
        if (is_dir($this->tempDir)) {
            foreach (glob($this->tempDir . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
            @rmdir($this->tempDir);
        }
        Cache::forget(MobileReleaseService::CACHE_KEY);
        parent::tearDown();
    }

    private function createDummyValidApk(string $filename = 'mogokin-test.apk', string $marker = 'b32'): UploadedFile
    {
        $path = $this->tempDir . DIRECTORY_SEPARATOR . $filename;
        $zip = new \ZipArchive();
        $opened = $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $this->assertTrue($opened === true, 'Gagal membuat arsip APK tiruan untuk pengujian.');
        $zip->addFromString('AndroidManifest.xml', "binary-manifest-{$marker}");
        $zip->addFromString('classes.dex', "dex-payload-{$marker}");
        $zip->close();

        return new UploadedFile(
            $path,
            $filename,
            'application/vnd.android.package-archive',
            null,
            true
        );
    }

    public function test_public_endpoints_return_safe_defaults_and_404_when_no_apk_published(): void
    {
        $this->getJson('/api/app-version?current_build=31')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.platform', 'android')
            ->assertJsonPath('data.apk_available', false)
            ->assertJsonPath('data.download_url', null)
            ->assertJsonPath('data.update_available', false)
            ->assertJsonPath('data.must_update', false);

        $this->getJson('/api/app-version/apk')
            ->assertStatus(404)
            ->assertJsonPath('success', false);
    }

    public function test_non_admin_and_guest_cannot_access_admin_app_release_routes(): void
    {
        $user = User::where('email', 'user@mogokin.id')->firstOrFail();
        $mitra = User::where('email', 'mitra@mogokin.id')->firstOrFail();

        $this->get('/admin/app-release')->assertRedirect('/admin/login');
        $this->post('/admin/app-release', ['version' => '1.6.19', 'build_number' => 32])->assertRedirect('/admin/login');
        $this->delete('/admin/app-release')->assertRedirect('/admin/login');

        $this->actingAs($user, 'web')->get('/admin/app-release')->assertStatus(403);
        $this->actingAs($mitra, 'web')->post('/admin/app-release', ['version' => '1.6.19', 'build_number' => 32])->assertStatus(403);
        $this->actingAs($user, 'web')->delete('/admin/app-release')->assertStatus(403);
    }

    public function test_admin_can_publish_valid_apk_and_mobile_endpoints_serve_metadata_checksum_and_binary(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();

        $this->actingAs($admin, 'web')
            ->get('/admin/app-release')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/AppRelease/Index')
                ->where('release.apk_available', false)
            );

        $apkUpload = $this->createDummyValidApk('unsafe-client-name-../../../evil.apk', 'b32');
        $expectedSha = strtolower((string) hash_file('sha256', $apkUpload->getRealPath()));
        $expectedBytes = (int) filesize($apkUpload->getRealPath());

        $this->actingAs($admin, 'web')
            ->post('/admin/app-release', [
                'version' => '1.6.19',
                'build_number' => 32,
                'min_supported_build' => 30,
                'force_update' => false,
                'release_notes' => 'Penambahan fitur Auto-Update aplikasi dan perbaikan performa.',
                'apk_file' => $apkUpload,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('admin_activity_logs', [
            'action' => 'app_release.published',
            'target_label' => 'Rilis Mobile v1.6.19 (Build 32)',
        ]);

        // Build lebih lama (31) -> update tersedia, opsional
        $this->getJson('/api/app-version?current_build=31')
            ->assertOk()
            ->assertJsonPath('data.latest_version', '1.6.19')
            ->assertJsonPath('data.latest_build', 32)
            ->assertJsonPath('data.min_supported_build', 30)
            ->assertJsonPath('data.force_update', false)
            ->assertJsonPath('data.apk_available', true)
            ->assertJsonPath('data.file_name', 'mogokin-b32.apk')
            ->assertJsonPath('data.sha256', $expectedSha)
            ->assertJsonPath('data.file_size_bytes', $expectedBytes)
            ->assertJsonPath('data.update_available', true)
            ->assertJsonPath('data.must_update', false)
            ->assertJsonPath('data.download_url', url('/api/app-version/apk'));

        // Build terlalu lama (29 < min_supported_build=30) -> wajib update
        $this->getJson('/api/app-version?current_build=29')
            ->assertOk()
            ->assertJsonPath('data.update_available', true)
            ->assertJsonPath('data.must_update', true);

        // Build sudah sama atau lebih baru (32) -> tidak perlu update
        $this->getJson('/api/app-version?current_build=32')
            ->assertOk()
            ->assertJsonPath('data.update_available', false)
            ->assertJsonPath('data.must_update', false);

        // Unduh biner APK & verifikasi header serta checksum isi berkas
        $downloadResponse = $this->get('/api/app-version/apk');
        $downloadResponse
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.android.package-archive')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-APK-SHA256', $expectedSha)
            ->assertDownload('mogokin-v1.6.19-b32.apk');

        $servedFile = $downloadResponse->baseResponse->getFile()->getPathname();
        $this->assertSame($expectedSha, strtolower((string) hash_file('sha256', $servedFile)));
    }

    public function test_admin_can_toggle_force_update_without_reuploading_same_build_and_old_apks_are_pruned(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();

        $this->actingAs($admin, 'web')->post('/admin/app-release', [
            'version' => '1.6.19',
            'build_number' => 32,
            'apk_file' => $this->createDummyValidApk('b32.apk', 'b32'),
        ])->assertRedirect();

        $this->actingAs($admin, 'web')->post('/admin/app-release', [
            'version' => '1.6.20',
            'build_number' => 33,
            'apk_file' => $this->createDummyValidApk('b33.apk', 'b33'),
        ])->assertRedirect();

        $this->actingAs($admin, 'web')->post('/admin/app-release', [
            'version' => '1.6.21',
            'build_number' => 34,
            'apk_file' => $this->createDummyValidApk('b34.apk', 'b34'),
        ])->assertRedirect();

        $storedApks = glob(storage_path(MobileReleaseService::STORAGE_SUBDIR) . DIRECTORY_SEPARATOR . '*.apk') ?: [];
        $this->assertCount(2, $storedApks);

        // Perbarui metadata force_update untuk build aktif (34) tanpa upload ulang APK
        $this->actingAs($admin, 'web')->post('/admin/app-release', [
            'version' => '1.6.21',
            'build_number' => 34,
            'min_supported_build' => 32,
            'force_update' => true,
            'release_notes' => 'Perbaikan keamanan kritis wajib diperbarui.',
        ])->assertRedirect();

        $this->getJson('/api/app-version?current_build=33')
            ->assertOk()
            ->assertJsonPath('data.force_update', true)
            ->assertJsonPath('data.update_available', true)
            ->assertJsonPath('data.must_update', true);
    }

    public function test_rejects_spoofed_apk_and_invalid_version_format(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();

        $fakeTxtPath = $this->tempDir . DIRECTORY_SEPARATOR . 'fake.apk';
        file_put_contents($fakeTxtPath, 'bukan arsip zip apk');
        $fakeUpload = new UploadedFile($fakeTxtPath, 'fake.apk', 'application/vnd.android.package-archive', null, true);

        $this->actingAs($admin, 'web')
            ->post('/admin/app-release', [
                'version' => '1.6.19',
                'build_number' => 32,
                'apk_file' => $fakeUpload,
            ])
            ->assertSessionHasErrors('apk_file');

        $zipWithoutManifest = $this->tempDir . DIRECTORY_SEPARATOR . 'nomanifest.apk';
        $zip = new \ZipArchive();
        $zip->open($zipWithoutManifest, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('README.txt', 'tanpa manifest');
        $zip->close();
        $zipUpload = new UploadedFile($zipWithoutManifest, 'nomanifest.apk', 'application/zip', null, true);

        $this->actingAs($admin, 'web')
            ->post('/admin/app-release', [
                'version' => '1.6.19',
                'build_number' => 32,
                'apk_file' => $zipUpload,
            ])
            ->assertSessionHasErrors('apk_file');

        $this->actingAs($admin, 'web')
            ->post('/admin/app-release', [
                'version' => 'v1.6.19-beta',
                'build_number' => 32,
                'apk_file' => $this->createDummyValidApk('valid.apk', 'v'),
            ])
            ->assertSessionHasErrors('version');
    }

    public function test_admin_can_clear_active_apk_and_api_returns_unavailable(): void
    {
        $admin = User::where('email', 'admin@mogokin.id')->firstOrFail();

        $this->actingAs($admin, 'web')->post('/admin/app-release', [
            'version' => '1.6.19',
            'build_number' => 32,
            'apk_file' => $this->createDummyValidApk('clear-test.apk', 'clr'),
        ])->assertRedirect();

        $this->actingAs($admin, 'web')
            ->delete('/admin/app-release')
            ->assertRedirect();

        $this->assertDatabaseHas('admin_activity_logs', [
            'action' => 'app_release.cleared',
        ]);

        $this->getJson('/api/app-version?current_build=31')
            ->assertOk()
            ->assertJsonPath('data.apk_available', false)
            ->assertJsonPath('data.download_url', null)
            ->assertJsonPath('data.update_available', false);

        $this->getJson('/api/app-version/apk')->assertStatus(404);
    }
}
