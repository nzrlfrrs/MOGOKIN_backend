<?php

namespace App\Services;

use App\Models\AppSetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class MobileReleaseService
{
    public const SETTING_KEY = 'mobile_latest_release';

    public const CACHE_KEY = 'mogokin_mobile_latest_release';

    public const STORAGE_SUBDIR = 'app/app-releases';

    public const EXPECTED_ANDROID_PACKAGE = 'com.example.mogokin_app';

    public const DEFAULT_VERSION = '1.6.18';

    public const DEFAULT_BUILD_NUMBER = 31;

    public const DEFAULT_RELEASE_NOTES = 'Belum ada paket pembaruan yang dipublikasikan.';

    public static function defaultMetadata(): array
    {
        return [
            'platform' => 'android',
            'latest_version' => self::DEFAULT_VERSION,
            'latest_build' => self::DEFAULT_BUILD_NUMBER,
            'min_supported_build' => 1,
            'force_update' => false,
            'release_notes' => self::DEFAULT_RELEASE_NOTES,
            'file_name' => null,
            'sha256' => null,
            'file_size_bytes' => 0,
            'published_at' => null,
            'updated_by_name' => null,
        ];
    }

    public static function getLatest(?int $currentBuild = null): array
    {
        $stored = self::loadCachedMetadata();
        $version = self::cleanVersion($stored['latest_version'] ?? null) ?? self::DEFAULT_VERSION;
        $build = max(1, (int) ($stored['latest_build'] ?? self::DEFAULT_BUILD_NUMBER));
        $minSupported = max(1, min($build, (int) ($stored['min_supported_build'] ?? 1)));
        $forceUpdate = (bool) ($stored['force_update'] ?? false);
        $notes = trim((string) ($stored['release_notes'] ?? ''));
        if ($notes === '') {
            $notes = self::DEFAULT_RELEASE_NOTES;
        }

        $fileName = self::sanitizeBasename($stored['file_name'] ?? null);
        $filePath = $fileName !== null ? self::safeStorageFilePath($fileName) : null;
        $apkAvailable = $filePath !== null && is_file($filePath) && (int) filesize($filePath) > 0;

        $sha256 = $apkAvailable ? self::normalizeSha256($stored['sha256'] ?? null) : null;
        $fileSize = $apkAvailable ? (int) filesize($filePath) : 0;
        if ($apkAvailable && $sha256 === null) {
            $computed = hash_file('sha256', $filePath);
            $sha256 = is_string($computed) ? strtolower($computed) : null;
        }

        $publishedAt = isset($stored['published_at']) && is_string($stored['published_at']) && trim($stored['published_at']) !== ''
            ? trim($stored['published_at'])
            : null;
        $publishedAtWib = null;
        if ($publishedAt !== null) {
            try {
                $publishedAtWib = \Carbon\Carbon::parse($publishedAt)
                    ->setTimezone('Asia/Jakarta')
                    ->format('d M Y, H:i') . ' WIB';
            } catch (\Throwable) {
                $publishedAtWib = null;
            }
        }

        $updateAvailable = false;
        $mustUpdate = false;
        if ($currentBuild !== null && $currentBuild > 0 && $apkAvailable) {
            $updateAvailable = $build > $currentBuild;
            $mustUpdate = $updateAvailable && ($forceUpdate || $currentBuild < $minSupported);
        }

        return [
            'platform' => 'android',
            'latest_version' => $version,
            'latest_build' => $build,
            'min_supported_build' => $minSupported,
            'force_update' => $forceUpdate,
            'release_notes' => $notes,
            'download_url' => $apkAvailable ? url('/api/app-version/apk') : null,
            'apk_available' => $apkAvailable,
            'sha256' => $sha256,
            'file_size_bytes' => $fileSize,
            'file_name' => $apkAvailable ? $fileName : null,
            'published_at' => $publishedAt,
            'published_at_wib' => $publishedAtWib,
            'updated_by_name' => isset($stored['updated_by_name']) && is_string($stored['updated_by_name'])
                ? $stored['updated_by_name']
                : null,
            'update_available' => $updateAvailable,
            'must_update' => $mustUpdate,
        ];
    }

    public static function resolveActiveApk(): ?array
    {
        $latest = self::getLatest();
        if (! ($latest['apk_available'] ?? false)) {
            return null;
        }

        $fileName = self::sanitizeBasename($latest['file_name'] ?? null);
        if ($fileName === null) {
            return null;
        }

        $path = self::safeStorageFilePath($fileName);
        if ($path === null || ! is_file($path)) {
            return null;
        }

        $size = (int) filesize($path);
        if ($size <= 0) {
            return null;
        }

        $sha256 = self::normalizeSha256($latest['sha256'] ?? null);
        if ($sha256 === null) {
            $computed = hash_file('sha256', $path);
            if (! is_string($computed) || strlen($computed) !== 64) {
                return null;
            }
            $sha256 = strtolower($computed);
        }

        $version = $latest['latest_version'] ?? self::DEFAULT_VERSION;
        $build = (int) ($latest['latest_build'] ?? self::DEFAULT_BUILD_NUMBER);

        return [
            'path' => $path,
            'download_name' => "mogokin-v{$version}-b{$build}.apk",
            'sha256' => $sha256,
            'size' => $size,
        ];
    }

    /**
     * Mempublikasikan metadata rilis & berkas APK terverifikasi.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public static function publishRelease(array $validated, ?UploadedFile $apkFile, ?int $adminId = null): array
    {
        $version = self::cleanVersion($validated['version'] ?? null);
        if ($version === null) {
            throw ValidationException::withMessages([
                'version' => 'Format versi harus SemVer (contoh: 1.6.19).',
            ]);
        }

        $buildNumber = max(1, (int) ($validated['build_number'] ?? 1));
        $minSupported = isset($validated['min_supported_build']) && $validated['min_supported_build'] !== null && $validated['min_supported_build'] !== ''
            ? max(1, min($buildNumber, (int) $validated['min_supported_build']))
            : 1;
        $forceUpdate = filter_var($validated['force_update'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $notes = trim((string) ($validated['release_notes'] ?? ''));

        $storageDir = self::ensureStorageDir();
        $existing = self::loadRawMetadataFromDatabase();

        if ($apkFile !== null) {
            self::assertValidApkFile($apkFile);

            $fileName = "mogokin-b{$buildNumber}.apk";
            $targetPath = $storageDir . DIRECTORY_SEPARATOR . $fileName;
            $tempPath = $storageDir . DIRECTORY_SEPARATOR . 'tmp-' . bin2hex(random_bytes(8)) . '.apk.tmp';

            $sourcePath = $apkFile->getRealPath() ?: $apkFile->getPathname();
            if (! is_string($sourcePath) || ! is_file($sourcePath) || ! @copy($sourcePath, $tempPath)) {
                @unlink($tempPath);
                throw ValidationException::withMessages([
                    'apk_file' => 'Gagal menyalin berkas APK ke penyimpanan server.',
                ]);
            }

            $sha256 = hash_file('sha256', $tempPath);
            $size = @filesize($tempPath);
            if (! is_string($sha256) || strlen($sha256) !== 64 || ! is_int($size) || $size <= 0) {
                @unlink($tempPath);
                throw ValidationException::withMessages([
                    'apk_file' => 'Gagal menghitung checksum SHA-256 berkas APK.',
                ]);
            }

            if (is_file($targetPath)) {
                @unlink($targetPath);
            }
            if (! @rename($tempPath, $targetPath)) {
                @unlink($tempPath);
                throw ValidationException::withMessages([
                    'apk_file' => 'Gagal menyimpan berkas APK rilis.',
                ]);
            }

            $sha256 = strtolower($sha256);
        } else {
            $existingFile = self::sanitizeBasename($existing['file_name'] ?? null);
            $existingBuild = (int) ($existing['latest_build'] ?? 0);
            $existingPath = $existingFile !== null ? self::safeStorageFilePath($existingFile) : null;

            if ($existingFile === null || $existingPath === null || ! is_file($existingPath) || $existingBuild !== $buildNumber) {
                throw ValidationException::withMessages([
                    'apk_file' => 'Berkas APK wajib diunggah untuk nomor build baru ini.',
                ]);
            }

            $fileName = $existingFile;
            $size = (int) filesize($existingPath);
            $sha256 = self::normalizeSha256($existing['sha256'] ?? null);
            if ($sha256 === null) {
                $computed = hash_file('sha256', $existingPath);
                $sha256 = is_string($computed) ? strtolower($computed) : '';
            }
        }

        $payload = [
            'platform' => 'android',
            'latest_version' => $version,
            'latest_build' => $buildNumber,
            'min_supported_build' => $minSupported,
            'force_update' => $forceUpdate,
            'release_notes' => $notes !== '' ? $notes : "Pembaruan aplikasi MOGOKIN v{$version} (Build {$buildNumber}).",
            'file_name' => $fileName,
            'sha256' => $sha256,
            'file_size_bytes' => $size,
            'published_at' => now()->toIso8601String(),
        ];

        DB::transaction(function () use ($payload, $adminId) {
            AppSetting::updateOrCreate(
                ['key' => self::SETTING_KEY],
                [
                    'value' => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    'updated_by' => $adminId,
                ]
            );
        });

        self::pruneOldApkFiles($storageDir, $fileName);
        Cache::forget(self::CACHE_KEY);

        return self::getLatest();
    }

    public static function clearApk(?int $adminId = null): array
    {
        $storageDir = storage_path(self::STORAGE_SUBDIR);
        if (is_dir($storageDir)) {
            foreach (glob($storageDir . DIRECTORY_SEPARATOR . '*.{apk,tmp}', GLOB_BRACE) ?: [] as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
        }

        $existing = self::loadRawMetadataFromDatabase();
        if (Schema::hasTable('app_settings')) {
            $payload = array_merge(self::defaultMetadata(), $existing, [
                'file_name' => null,
                'sha256' => null,
                'file_size_bytes' => 0,
                'published_at' => null,
            ]);
            unset($payload['updated_by_name']);

            AppSetting::updateOrCreate(
                ['key' => self::SETTING_KEY],
                [
                    'value' => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    'updated_by' => $adminId,
                ]
            );
        }

        Cache::forget(self::CACHE_KEY);

        return self::getLatest();
    }

    private static function loadCachedMetadata(): array
    {
        try {
            return Cache::remember(self::CACHE_KEY, now()->addMinutes(5), function () {
                return self::loadRawMetadataFromDatabase();
            });
        } catch (\Throwable) {
            return self::defaultMetadata();
        }
    }

    private static function loadRawMetadataFromDatabase(): array
    {
        $defaults = self::defaultMetadata();

        try {
            if (! Schema::hasTable('app_settings')) {
                return $defaults;
            }

            $setting = AppSetting::with('updater:id,name')->find(self::SETTING_KEY);
            if (! $setting || ! is_string($setting->value) || trim($setting->value) === '') {
                return $defaults;
            }

            $decoded = json_decode($setting->value, true);
            if (! is_array($decoded)) {
                return $defaults;
            }

            $merged = array_merge($defaults, $decoded);
            $merged['updated_by_name'] = $setting->updater?->name;

            return $merged;
        } catch (\Throwable) {
            return $defaults;
        }
    }

    /**
     * Memastikan berkas yang diunggah benar-benar arsip ZIP/APK valid yang
     * mengandung AndroidManifest.xml di root arsip.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    private static function assertValidApkFile(UploadedFile $apkFile): void
    {
        if (! $apkFile->isValid()) {
            throw ValidationException::withMessages([
                'apk_file' => 'Berkas APK gagal diunggah atau tidak lengkap.',
            ]);
        }

        $path = $apkFile->getRealPath() ?: $apkFile->getPathname();
        if (! is_string($path) || ! is_file($path) || ! is_readable($path)) {
            throw ValidationException::withMessages([
                'apk_file' => 'Berkas APK tidak dapat dibaca oleh server.',
            ]);
        }

        $handle = @fopen($path, 'rb');
        $magic = $handle ? @fread($handle, 4) : false;
        if ($handle) {
            fclose($handle);
        }

        if ($magic !== "PK\x03\x04") {
            throw ValidationException::withMessages([
                'apk_file' => 'Berkas tidak memiliki struktur arsip APK (magic bytes PK tidak cocok).',
            ]);
        }

        if (class_exists(\ZipArchive::class)) {
            $zip = new \ZipArchive();
            $opened = $zip->open($path);
            if ($opened !== true) {
                throw ValidationException::withMessages([
                    'apk_file' => 'Berkas APK rusak atau bukan arsip ZIP yang valid.',
                ]);
            }

            try {
                if ($zip->locateName('AndroidManifest.xml') === false) {
                    throw ValidationException::withMessages([
                        'apk_file' => 'Berkas bukan APK Android yang valid (AndroidManifest.xml tidak ditemukan).',
                    ]);
                }
            } finally {
                $zip->close();
            }
        }
    }

    private static function ensureStorageDir(): string
    {
        $dir = storage_path(self::STORAGE_SUBDIR);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        return realpath($dir) ?: $dir;
    }

    private static function safeStorageFilePath(string $fileName): ?string
    {
        if (self::sanitizeBasename($fileName) === null) {
            return null;
        }

        $baseDir = realpath(storage_path(self::STORAGE_SUBDIR));
        if ($baseDir === false) {
            return null;
        }

        $candidate = realpath($baseDir . DIRECTORY_SEPARATOR . $fileName);
        if ($candidate === false || ! is_file($candidate)) {
            return null;
        }

        $normalizedBase = rtrim($baseDir, '\\/') . DIRECTORY_SEPARATOR;
        if (! str_starts_with($candidate, $normalizedBase)) {
            return null;
        }

        return $candidate;
    }

    private static function pruneOldApkFiles(string $storageDir, string $activeFileName): void
    {
        $apkFiles = glob($storageDir . DIRECTORY_SEPARATOR . '*.apk') ?: [];
        if (count($apkFiles) <= 2) {
            return;
        }

        usort($apkFiles, static function (string $a, string $b): int {
            return (@filemtime($b) ?: 0) <=> (@filemtime($a) ?: 0);
        });

        $keptOthers = 0;
        foreach ($apkFiles as $path) {
            if (basename($path) === $activeFileName) {
                continue;
            }
            if ($keptOthers < 1) {
                $keptOthers++;
                continue;
            }
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    private static function cleanVersion(mixed $raw): ?string
    {
        if (! is_string($raw)) {
            return null;
        }
        $trimmed = trim($raw);

        return preg_match('/^\d+\.\d+\.\d+$/', $trimmed) === 1 ? $trimmed : null;
    }

    private static function sanitizeBasename(mixed $raw): ?string
    {
        if (! is_string($raw)) {
            return null;
        }
        $trimmed = trim($raw);
        if ($trimmed === '' || basename($trimmed) !== $trimmed) {
            return null;
        }

        return preg_match('/^[a-zA-Z0-9._-]+\.apk$/', $trimmed) === 1 ? $trimmed : null;
    }

    private static function normalizeSha256(mixed $raw): ?string
    {
        if (! is_string($raw)) {
            return null;
        }
        $trimmed = strtolower(trim($raw));

        return preg_match('/^[a-f0-9]{64}$/', $trimmed) === 1 ? $trimmed : null;
    }
}
