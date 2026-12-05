<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\AppSetting;
use App\Services\CallFeePricingService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PricingController extends Controller
{
    public function index(): Response
    {
        $pricing = CallFeePricingService::getConfig();

        $latestSetting = AppSetting::whereIn('key', [
            CallFeePricingService::KEY_BASE_FEE,
            CallFeePricingService::KEY_BASE_DISTANCE_KM,
            CallFeePricingService::KEY_PER_KM_RATE,
        ])
            ->with('updater:id,name')
            ->latest('updated_at')
            ->first();

        $sampleDistances = [1, 2, 3, 5, 8, 12];
        $previewTable = array_map(
            fn (int $km) => CallFeePricingService::calculateForDistance((float) $km, $pricing),
            $sampleDistances
        );

        return Inertia::render('Admin/Pricing/Index', [
            'pricing' => $pricing,
            'previewTable' => $previewTable,
            'lastUpdated' => $latestSetting ? [
                'updated_at_wib' => $latestSetting->updated_at
                    ? $latestSetting->updated_at->copy()->setTimezone('Asia/Jakarta')->format('d M Y, H:i') . ' WIB'
                    : null,
                'updated_by' => $latestSetting->updater?->name ?? 'Sistem Default',
            ] : null,
        ]);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'base_fee' => ['required', 'integer', 'min:0', 'max:500000'],
            'base_distance_km' => ['required', 'numeric', 'min:0.5', 'max:20'],
            'per_km_rate' => ['required', 'integer', 'min:0', 'max:100000'],
        ], [
            'base_fee.required' => 'Tarif dasar wajib diisi.',
            'base_fee.integer' => 'Tarif dasar harus berupa bilangan bulat rupiah.',
            'base_fee.min' => 'Tarif dasar tidak boleh negatif.',
            'base_fee.max' => 'Tarif dasar maksimal Rp500.000.',
            'base_distance_km.required' => 'Jarak cakupan tarif dasar wajib diisi.',
            'base_distance_km.numeric' => 'Jarak cakupan tarif dasar harus berupa angka.',
            'base_distance_km.min' => 'Jarak cakupan tarif dasar minimal 0,5 km.',
            'base_distance_km.max' => 'Jarak cakupan tarif dasar maksimal 20 km.',
            'per_km_rate.required' => 'Tarif tambahan per km wajib diisi.',
            'per_km_rate.integer' => 'Tarif per km harus berupa bilangan bulat rupiah.',
            'per_km_rate.min' => 'Tarif per km tidak boleh negatif.',
            'per_km_rate.max' => 'Tarif per km maksimal Rp100.000.',
        ]);

        $previous = CallFeePricingService::getConfig();
        $updated = CallFeePricingService::updateConfig($validated, $request->user()?->id);

        AdminActivityLog::record(
            'pricing.updated',
            'app_setting',
            null,
            'Pengaturan Tarif Panggilan',
            [
                'previous' => $previous,
                'updated' => $updated,
            ],
            $request,
        );

        return redirect()->back(fallback: route('admin.tarif.index'))
            ->with('success', 'Tarif panggilan otomatis berhasil diperbarui dan langsung aktif di API & Mobile.');
    }
}
