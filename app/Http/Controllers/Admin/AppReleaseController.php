<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\AppSetting;
use App\Services\MobileReleaseService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AppReleaseController extends Controller
{
    public function index(): Response
    {
        $release = MobileReleaseService::getLatest();
        $setting = AppSetting::with('updater:id,name')->find(MobileReleaseService::SETTING_KEY);

        return Inertia::render('Admin/AppRelease/Index', [
            'release' => $release,
            'lastUpdated' => $setting ? [
                'updated_at_wib' => $setting->updated_at
                    ? $setting->updated_at->copy()->setTimezone('Asia/Jakarta')->format('d M Y, H:i') . ' WIB'
                    : null,
                'updated_by' => $setting->updater?->name ?? 'Administrator',
            ] : null,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'version' => ['required', 'string', 'regex:/^\d+\.\d+\.\d+$/'],
            'build_number' => ['required', 'integer', 'min:1', 'max:999999'],
            'min_supported_build' => ['nullable', 'integer', 'min:1', 'lte:build_number'],
            'force_update' => ['nullable', 'boolean'],
            'release_notes' => ['nullable', 'string', 'max:2000'],
            'apk_file' => ['nullable', 'file', 'max:102400'],
        ], [
            'version.required' => 'Nomor versi SemVer wajib diisi.',
            'version.regex' => 'Format versi harus X.Y.Z (contoh: 1.6.19).',
            'build_number.required' => 'Nomor build Android wajib diisi.',
            'build_number.integer' => 'Nomor build harus berupa bilangan bulat.',
            'build_number.min' => 'Nomor build minimal 1.',
            'min_supported_build.integer' => 'Build minimum harus berupa bilangan bulat.',
            'min_supported_build.lte' => 'Build minimum tidak boleh lebih besar dari nomor build rilis.',
            'release_notes.max' => 'Catatan rilis maksimal 2000 karakter.',
            'apk_file.file' => 'Lampiran APK tidak valid.',
            'apk_file.max' => 'Ukuran berkas APK maksimal 100 MB.',
        ]);

        $previous = MobileReleaseService::getLatest();
        $release = MobileReleaseService::publishRelease(
            $validated,
            $request->file('apk_file'),
            $request->user()?->id,
        );

        AdminActivityLog::record(
            'app_release.published',
            'app_setting',
            null,
            "Rilis Mobile v{$release['latest_version']} (Build {$release['latest_build']})",
            [
                'previous' => [
                    'version' => $previous['latest_version'] ?? null,
                    'build' => $previous['latest_build'] ?? null,
                ],
                'published' => [
                    'version' => $release['latest_version'],
                    'build' => $release['latest_build'],
                    'min_supported_build' => $release['min_supported_build'],
                    'force_update' => $release['force_update'],
                    'sha256' => $release['sha256'],
                    'file_size_bytes' => $release['file_size_bytes'],
                ],
            ],
            $request,
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'success' => true,
                'message' => 'Rilis APK mobile berhasil dipublikasikan.',
                'data' => $release,
            ]);
        }

        return redirect()->back(fallback: route('admin.app-release.index'))
            ->with('success', "Rilis MOGOKIN v{$release['latest_version']} (Build {$release['latest_build']}) berhasil dipublikasikan.");
    }

    public function destroy(Request $request)
    {
        $previous = MobileReleaseService::getLatest();
        $release = MobileReleaseService::clearApk($request->user()?->id);

        AdminActivityLog::record(
            'app_release.cleared',
            'app_setting',
            null,
            "Hapus APK Rilis v{$previous['latest_version']} (Build {$previous['latest_build']})",
            [
                'cleared_version' => $previous['latest_version'] ?? null,
                'cleared_build' => $previous['latest_build'] ?? null,
                'cleared_file' => $previous['file_name'] ?? null,
            ],
            $request,
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'success' => true,
                'message' => 'Berkas APK pembaruan berhasil dihapus dari server.',
                'data' => $release,
            ]);
        }

        return redirect()->back(fallback: route('admin.app-release.index'))
            ->with('success', 'Berkas APK pembaruan berhasil dihapus dari server.');
    }
}
