<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\ServiceRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OverviewController extends Controller
{
    /**
     * Tampilkan Layar A02 Overview Admin.
     */
    public function index(Request $request): Response
    {
        $period = $request->query('period', 'today'); // default: Hari ini

        // 1. Montir Aktif (siaga online)
        $montirAktifCount = User::where('role', 'mitra')
            ->where('is_active', true)
            ->where('is_online', true)
            ->count();

        // Montir Terdaftar (total seluruh akun mitra bengkel)
        $montirTerdaftarCount = User::where('role', 'mitra')->count();

        // Montir Menunggu Acc (mitra dengan verifikasi status pending)
        $montirMenungguAccCount = User::where('role', 'mitra')
            ->whereHas('verifications', function ($q) {
                $q->where('verification_status', 'pending');
            })
            ->count();

        // Rentang waktu metrik
        $now = Carbon::now();
        switch ($period) {
            case 'week':
                $periodLabel = '7 Hari Terakhir';
                // Hari ini + 6 hari sebelumnya = 7 hari penuh tanpa tumpang tindih dengan periode lalu
                $startDate = $now->copy()->subDays(6)->startOfDay();
                $prevStartDate = $now->copy()->subDays(13)->startOfDay();
                $prevEndDate = $now->copy()->subDays(7)->endOfDay();
                break;
            case 'month':
                $periodLabel = 'Bulan Ini';
                $startDate = $now->copy()->startOfMonth();
                $prevStartDate = $now->copy()->subMonth()->startOfMonth();
                $prevEndDate = $now->copy()->subMonth()->endOfMonth();
                break;
            case 'today':
            default:
                $period = 'today';
                $periodLabel = 'Hari Ini';
                $startDate = $now->copy()->startOfDay();
                $prevStartDate = $now->copy()->subDay()->startOfDay();
                $prevEndDate = $now->copy()->subDay()->endOfDay();
                break;
        }

        // 2. Order Harian / Periode
        $orderCount = ServiceRequest::where('created_at', '>=', $startDate)->count();
        $prevOrderCount = ServiceRequest::whereBetween('created_at', [$prevStartDate, $prevEndDate])->count();
        $orderDelta = $orderCount - $prevOrderCount;

        // 3. Volume Transaksi
        $volumeTransaksi = (float) Payment::where('payment_status', 'paid')
            ->where('paid_at', '>=', $startDate)
            ->sum('amount');
        $prevVolumeTransaksi = (float) Payment::where('payment_status', 'paid')
            ->whereBetween('paid_at', [$prevStartDate, $prevEndDate])
            ->sum('amount');
        $volumeDelta = $volumeTransaksi - $prevVolumeTransaksi;

        // 4. Fee Platform (10%)
        $feePlatform = (float) Payment::where('payment_status', 'paid')
            ->where('paid_at', '>=', $startDate)
            ->sum('platform_fee');
        $prevFeePlatform = (float) Payment::where('payment_status', 'paid')
            ->whereBetween('paid_at', [$prevStartDate, $prevEndDate])
            ->sum('platform_fee');
        $feeDelta = $feePlatform - $prevFeePlatform;

        // Data Sebaran Montir untuk Peta
        $montirList = $this->getMontirData();

        return Inertia::render('Admin/Overview', [
            'period' => $period,
            'periodLabel' => $periodLabel,
            'montirAktifCount' => $montirAktifCount,
            'montirTerdaftarCount' => $montirTerdaftarCount,
            'montirMenungguAccCount' => $montirMenungguAccCount,
            'orderCount' => $orderCount,
            'orderDelta' => $orderDelta,
            'volumeTransaksi' => $volumeTransaksi,
            'volumeDelta' => $volumeDelta,
            'feePlatform' => $feePlatform,
            'feeDelta' => $feeDelta,
            'montirList' => $montirList,
        ]);
    }

    /**
     * Endpoint API JSON sebaran montir (polling 30 detik).
     */
    public function montirSebaran()
    {
        return response()->json([
            'success' => true,
            'data' => $this->getMontirData(),
        ]);
    }

    /**
     * Ambil data mitra bengkel beserta koordinat lokasi untuk Leaflet.
     */
    private function getMontirData()
    {
        return User::where('role', 'mitra')
            ->where('is_active', true)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->select('id', 'name', 'workshop_name', 'phone', 'latitude', 'longitude', 'is_online', 'is_active')
            ->get()
            ->map(function ($mitra) {
                return [
                    'id' => $mitra->id,
                    'name' => $mitra->name,
                    'workshop_name' => $mitra->workshop_name ?? 'Bengkel Mitra',
                    'phone' => $mitra->phone ?? '-',
                    'latitude' => (float) $mitra->latitude,
                    'longitude' => (float) $mitra->longitude,
                    'is_online' => (bool) $mitra->is_online,
                    'status_label' => $mitra->is_online ? 'Siaga Online' : 'Offline',
                ];
            });
    }
}
