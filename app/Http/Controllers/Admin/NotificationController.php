<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ServiceStatusLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    /**
     * Tampilkan riwayat notifikasi status servis (Layar M4 admin).
     *
     * Pusat notifikasi admin: data bersumber dari ServiceStatusLog yang
     * tercatat otomatis oleh observer tiap status order berubah, dan
     * dikirim ke pemilik order lewat FcmService. Halaman ini memberi
     * admin cara memverifikasi alur notifikasi M4 dari sisi backend.
     */
    public function index(Request $request): Response
    {
        $rawStatus = $request->query('status');
        $status = is_string($rawStatus) ? trim($rawStatus) : null;
        $rawLimit = $request->query('limit', 100);
        $limit = is_scalar($rawLimit) && is_numeric($rawLimit) ? (int) $rawLimit : 100;
        $limit = max(1, min($limit, 500));

        $query = ServiceStatusLog::query()
            ->with(['serviceRequest.user', 'serviceRequest.mitra'])
            ->latest('status_at');

        if ($status) {
            $query->where('status', $status);
        }

        $logs = $query->take($limit)->get()->map(fn (ServiceStatusLog $log) => [
            'id' => $log->id,
            'status' => $log->status,
            'status_at_formatted' => $log->status_at?->copy()->setTimezone('Asia/Jakarta')->format('d M H:i') ?? '-',
            'is_active' => (bool) $log->is_active,
            'service_code' => $log->serviceRequest?->service_code,
            'user_name' => $log->serviceRequest?->user?->name,
            'mitra_name' => $log->serviceRequest?->mitra?->workshop_name
                ?? $log->serviceRequest?->mitra?->name,
        ]);

        // Rekap per status biar admin bisa cek mana yang sudah sampai mana.
        $rekap = ServiceStatusLog::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->orderByRaw('max(created_at) DESC')
            ->get()
            ->pluck('total', 'status');

        return Inertia::render('Admin/Notifications/Index', [
            'logs' => $logs,
            'rekap' => $rekap->map(fn ($total, $key) => [
                'status' => $key,
                'total' => (int) $total,
            ])->values(),
            'status' => $status ?? '',
            'limit' => $limit,
        ]);
    }
}
