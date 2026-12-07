<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\MobileReleaseService;
use Illuminate\Http\Request;

class AppVersionController extends Controller
{
    public function show(Request $request)
    {
        $rawBuild = $request->query('current_build');
        $currentBuild = null;
        if (is_scalar($rawBuild) && preg_match('/^\d+$/', trim((string) $rawBuild)) === 1) {
            $parsed = (int) trim((string) $rawBuild);
            if ($parsed > 0) {
                $currentBuild = $parsed;
            }
        }

        $data = MobileReleaseService::getLatest($currentBuild);

        return response()
            ->json([
                'success' => true,
                'message' => 'Informasi versi aplikasi MOGOKIN.',
                'data' => $data,
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function downloadApk()
    {
        $apk = MobileReleaseService::resolveActiveApk();
        if ($apk === null) {
            return response()->json([
                'success' => false,
                'message' => 'Berkas APK pembaruan belum tersedia.',
            ], 404);
        }

        return response()->download($apk['path'], $apk['download_name'], [
            'Content-Type' => 'application/vnd.android.package-archive',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
            'X-APK-SHA256' => $apk['sha256'],
        ]);
    }
}
