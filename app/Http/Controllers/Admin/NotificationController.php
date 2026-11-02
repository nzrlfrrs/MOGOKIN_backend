<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ServiceStatusLog;
use Illuminate\Http\Request;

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
    public function index(Request $request)
    {
        $status = $request->query('status');
        $limit = min((int) $request->query('limit', 100), 500);

        $query = ServiceStatusLog::query()
            ->with(['serviceRequest.user', 'serviceRequest.mitra'])
            ->latest('status_at');

        if ($status) {
            $query->where('status', $status);
        }

        $logs = $query->take($limit)->get();

        // Rekap per status biar admin bisa cek mana yang sudah sampai mana.
        $rekap = ServiceStatusLog::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->orderByRaw('max(created_at) DESC')
            ->get()
            ->pluck('total', 'status');

        return view('admin.notifications.index', [
            'logs' => $logs,
            'rekap' => $rekap,
            'status' => $status,
        ]);
    }
}
