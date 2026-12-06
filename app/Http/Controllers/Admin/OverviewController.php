<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\Verification;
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
        Verification::autoRejectExpired();
        $period = $request->query('period', 'today'); // default: Hari ini

        // 1. Montir Aktif (siaga online)
        $montirAktifCount = User::where('role', 'mitra')
            ->where('is_active', true)
            ->where('is_online', true)
            ->whereHas('latestVerification', fn ($query) => $query->where('verification_status', 'approved'))
            ->count();

        // Montir Terdaftar (total seluruh akun mitra bengkel)
        $montirTerdaftarCount = User::where('role', 'mitra')->count();

        // Samakan metrik dengan jumlah pengajuan pada tabel Verifikasi.
        $montirMenungguAccCount = Verification::where('verification_status', 'pending')->count();

        // Rentang waktu metrik dalam zona waktu WIB (Asia/Jakarta), dikonversi ke UTC untuk query DB
        $now = Carbon::now('Asia/Jakarta');
        switch ($period) {
            case 'week':
                $periodLabel = '7 Hari Terakhir';
                // Hari ini + 6 hari sebelumnya = 7 hari penuh tanpa tumpang tindih dengan periode lalu
                $startDate = $now->copy()->subDays(6)->startOfDay()->utc();
                $prevStartDate = $now->copy()->subDays(13)->startOfDay()->utc();
                $prevEndDate = $now->copy()->subDays(7)->endOfDay()->utc();
                break;
            case 'month':
                $periodLabel = 'Bulan Ini';
                $startDate = $now->copy()->startOfMonth()->utc();
                $prevStartDate = $now->copy()->subMonthNoOverflow()->startOfMonth()->utc();
                $prevEndDate = $now->copy()->subMonthNoOverflow()->endOfMonth()->utc();
                break;
            case 'today':
            default:
                $period = 'today';
                $periodLabel = 'Hari Ini';
                $startDate = $now->copy()->startOfDay()->utc();
                $prevStartDate = $now->copy()->subDay()->startOfDay()->utc();
                $prevEndDate = $now->copy()->subDay()->endOfDay()->utc();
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

        // Data Sebaran Montir & Order Darurat Aktif untuk Peta
        $montirList = $this->getMontirData();
        $activeOrders = $this->getActiveEmergencyOrders();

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
            'activeOrders' => $activeOrders,
        ]);
    }

    /**
     * Endpoint API JSON sebaran montir & order darurat aktif (polling 30 detik & refresh manual).
     */
    public function montirSebaran()
    {
        return response()->json([
            'success' => true,
            'data' => $this->getMontirData(),
            'active_orders' => $this->getActiveEmergencyOrders(),
            'updated_at' => Carbon::now('Asia/Jakarta')->format('H:i:s'),
        ]);
    }

    /**
     * Ambil daftar order darurat aktif dengan koordinat TKP valid untuk pin SOS Leaflet.
     */
    private function getActiveEmergencyOrders()
    {
        $problemLabels = [
            'ban_bocor' => 'Ban Bocor',
            'aki_mati' => 'Aki Mati',
            'mesin_mogok' => 'Mesin Mogok',
            'overheat' => 'Overheat / Panas Berlebih',
            'lainnya' => 'Kendala Lainnya',
        ];

        $statusLabels = [
            'mencari_montir' => 'Mencari Montir',
            'diterima' => 'Diterima Montir',
            'menuju_lokasi' => 'Montir Menuju Lokasi',
            'tiba' => 'Montir Tiba',
            'inspeksi' => 'Sedang Inspeksi',
            'menunggu_pembayaran' => 'Menunggu Pembayaran',
        ];

        return ServiceRequest::query()
            ->whereNotNull('pickup_latitude')
            ->whereNotNull('pickup_longitude')
            ->whereHas('activeStatusLog', function ($q) use ($statusLabels) {
                $q->whereIn('status', array_keys($statusLabels));
            })
            ->with([
                'user:id,name,phone',
                'mitra:id,name,workshop_name',
                'activeStatusLog:id,service_request_id,status,status_at',
            ])
            ->latest('id')
            ->get()
            ->map(function (ServiceRequest $order) use ($problemLabels, $statusLabels) {
                $status = $order->activeStatusLog?->status ?? 'mencari_montir';

                return [
                    'id' => $order->id,
                    'service_code' => $order->service_code,
                    'rider_name' => $order->user?->name ?? 'Pengendara',
                    'rider_phone' => $order->user?->phone ?? '-',
                    'problem_type' => $order->problem_type,
                    'problem_label' => $problemLabels[$order->problem_type] ?? 'Kendala Kendaraan',
                    'status' => $status,
                    'status_label' => $statusLabels[$status] ?? $status,
                    'pickup_address' => $order->pickup_address ?? 'Lokasi TKP',
                    'mitra_id' => $order->mitra_id,
                    'mitra_name' => $order->mitra?->workshop_name ?: ($order->mitra?->name ?? 'Belum ditugaskan'),
                    'is_unassigned' => $status === 'mencari_montir',
                    'latitude' => (float) $order->pickup_latitude,
                    'longitude' => (float) $order->pickup_longitude,
                    'detail_url' => "/admin/orders/{$order->id}",
                ];
            })
            ->values();
    }

    /**
     * Ambil data mitra bengkel beserta koordinat lokasi dan status order aktif untuk Leaflet.
     */
    private function getMontirData()
    {
        $mitras = User::where('role', 'mitra')
            ->where('is_active', true)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->whereHas('latestVerification', function ($q) {
                $q->where('verification_status', 'approved');
            })
            ->select(
                'id',
                'name',
                'workshop_name',
                'workshop_address',
                'phone',
                'latitude',
                'longitude',
                'is_online',
                'is_active',
                'emergency_24h'
            )
            ->get();

        $mitraIds = $mitras->pluck('id')->all();
        $activeOrdersByMitra = empty($mitraIds)
            ? collect()
            : ServiceRequest::query()
                ->whereIn('mitra_id', $mitraIds)
                ->whereHas('activeStatusLog', function ($q) {
                    $q->whereIn('status', [
                        'diterima',
                        'menuju_lokasi',
                        'tiba',
                        'inspeksi',
                        'menunggu_pembayaran',
                    ]);
                })
                ->with([
                    'user:id,name',
                    'activeStatusLog:id,service_request_id,status,status_at',
                ])
                ->latest('id')
                ->get()
                ->unique('mitra_id')
                ->keyBy('mitra_id');

        $orderStatusLabels = [
            'diterima' => 'Diterima Montir',
            'menuju_lokasi' => 'Menuju Lokasi',
            'tiba' => 'Tiba di Lokasi',
            'inspeksi' => 'Sedang Inspeksi',
            'menunggu_pembayaran' => 'Menunggu Pembayaran',
        ];

        return $mitras->map(function ($mitra) use ($activeOrdersByMitra, $orderStatusLabels) {
            /** @var ServiceRequest|null $activeOrder */
            $activeOrder = $activeOrdersByMitra->get($mitra->id);
            $orderStatus = $activeOrder?->activeStatusLog?->status;

            $operationalState = $mitra->is_online ? 'online_idle' : 'offline';
            $operationalLabel = $mitra->is_online ? 'Siaga Online' : 'Offline';

            if ($orderStatus !== null) {
                if (in_array($orderStatus, ['diterima', 'menuju_lokasi'], true)) {
                    $operationalState = 'en_route';
                    $operationalLabel = $orderStatusLabels[$orderStatus];
                } elseif (in_array($orderStatus, ['tiba', 'inspeksi'], true)) {
                    $operationalState = 'inspecting';
                    $operationalLabel = $orderStatusLabels[$orderStatus];
                } elseif ($orderStatus === 'menunggu_pembayaran') {
                    $operationalState = 'waiting_payment';
                    $operationalLabel = $orderStatusLabels[$orderStatus];
                }
            }

            return [
                'id' => $mitra->id,
                'name' => $mitra->name,
                'workshop_name' => $mitra->workshop_name ?? 'Bengkel Mitra',
                'workshop_address' => $mitra->workshop_address ?? '-',
                'phone' => $mitra->phone ?? '-',
                'latitude' => (float) $mitra->latitude,
                'longitude' => (float) $mitra->longitude,
                'is_online' => (bool) $mitra->is_online,
                'emergency_24h' => (bool) $mitra->emergency_24h,
                'operational_state' => $operationalState,
                'operational_label' => $operationalLabel,
                'status_label' => $operationalLabel,
                'active_order' => $activeOrder ? [
                    'id' => $activeOrder->id,
                    'service_code' => $activeOrder->service_code,
                    'status' => $orderStatus,
                    'status_label' => $orderStatusLabels[$orderStatus] ?? $orderStatus,
                    'rider_name' => $activeOrder->user?->name ?? 'Pengendara',
                    'pickup_latitude' => $activeOrder->pickup_latitude !== null ? (float) $activeOrder->pickup_latitude : null,
                    'pickup_longitude' => $activeOrder->pickup_longitude !== null ? (float) $activeOrder->pickup_longitude : null,
                    'detail_url' => "/admin/orders/{$activeOrder->id}",
                ] : null,
            ];
        })->values();
    }
}
