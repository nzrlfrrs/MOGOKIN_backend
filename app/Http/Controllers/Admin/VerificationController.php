<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Verification;
use App\Services\FcmService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class VerificationController extends Controller
{
    protected FcmService $fcmService;

    public function __construct(?FcmService $fcmService = null)
    {
        $this->fcmService = $fcmService ?? app(FcmService::class);
    }
    /**
     * Tampilkan daftar pengajuan verifikasi bengkel mitra (Layar A03).
     */
    public function index(Request $request)
    {
        // Auto-reject berkas verifikasi yang melebihi batas SLA 7 hari
        Verification::autoRejectExpired();

        $status = $request->query('status');
        $search = $request->query('search');

        $query = Verification::with('user')->latest();

        if ($status && in_array($status, ['pending', 'approved', 'rejected'])) {
            $query->where('verification_status', $status);
        }

        if ($search) {
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->whereHas('user', function ($q) use ($search, $like) {
                $q->where('name', $like, "%{$search}%")
                  ->orWhere('email', $like, "%{$search}%")
                  ->orWhere('workshop_name', $like, "%{$search}%");
            });
        }

        $verifications = $query->paginate(10)->withQueryString();

        $totalMitraUsers = \App\Models\User::where('role', 'mitra')->count();
        $counts = [
            'all' => $totalMitraUsers,
            'pending' => Verification::where('verification_status', 'pending')->count(),
            'approved' => Verification::where('verification_status', 'approved')->count(),
            'rejected' => Verification::where('verification_status', 'rejected')->count(),
        ];

        $viewName = view()->exists('admin.bengkel.index') ? 'admin.bengkel.index' : 'admin.verifications.index';

        return view($viewName, compact('verifications', 'status', 'search', 'counts', 'totalMitraUsers'));
    }

    /**
     * Detail komprehensif bengkel: identitas, berkas verifikasi, dan riwayat transaksi (Layar A03).
     */
    public function show($id)
    {
        // Auto-reject berkas verifikasi yang melebihi batas SLA 7 hari
        Verification::autoRejectExpired();

        // Cari berdasarkan Verification ID atau User ID mitra
        $verification = Verification::with('user')->find($id);
        if (! $verification) {
            $verification = Verification::with('user')->where('user_id', $id)->latest()->firstOrFail();
        }

        $mitra = $verification->user;

        // Riwayat transaksi dan order darurat yang dikerjakan oleh bengkel ini
        $orders = \App\Models\ServiceRequest::where('mitra_id', $mitra->id)
            ->with(['user', 'vehicle', 'payment', 'review'])
            ->latest('created_at')
            ->get();

        $totalOrders = $orders->count();
        $totalEarnings = (float) $orders->sum(fn($o) => $o->payment?->mitra_earnings ?? 0);
        $avgRating = \App\Models\Review::whereHas('serviceRequest', function ($q) use ($mitra) {
            $q->where('mitra_id', $mitra->id);
        })->avg('rating');
        $avgRating = $avgRating ? round($avgRating, 1) : 0;

        return view('admin.verifications.show', compact('verification', 'orders', 'totalOrders', 'totalEarnings', 'avgRating'));
    }

    /**
     * Setujui pengajuan verifikasi bengkel mitra.
     */
    public function approve($id)
    {
        $verification = Verification::with('user')->findOrFail($id);

        // Penjaga: Tolak approve jika berkas wajib (KTP atau Foto Fisik Bengkel) kosong/NULL
        if (empty($verification->id_card_photo) || empty($verification->workshop_photo)) {
            return redirect()->route('admin.bengkel.show', $verification->id)
                ->with('error', 'Pengajuan tidak dapat disetujui karena berkas wajib (KTP Pemilik atau Foto Fisik Bengkel) belum lengkap.');
        }

        DB::transaction(function () use ($verification) {
            $verification->update([
                'verification_status' => 'approved',
                'rejection_reason' => null,
                'verified_at' => now(),
            ]);

            // Pastikan akun mitra aktif
            $verification->user->update([
                'is_active' => true,
            ]);
        });

        // Kirim notifikasi FCM hasil verifikasi disetujui
        $this->fcmService->sendToUser(
            $verification->user,
            'Verifikasi Bengkel Disetujui',
            'Pengajuan verifikasi bengkel Anda telah disetujui.',
            [
                'type' => 'verification',
                'status' => 'approved',
                'verification_id' => (string) $verification->id,
            ]
        );

        return redirect()->route('admin.bengkel.show', $verification->id)
            ->with('success', 'Pengajuan verifikasi bengkel berhasil disetujui.');
    }

    /**
     * Tolak pengajuan verifikasi bengkel mitra dengan alasan wajib.
     */
    public function reject(Request $request, $id)
    {
        $request->validate([
            'rejection_reason' => ['required', 'string', 'min:5'],
        ], [
            'rejection_reason.required' => 'Alasan penolakan wajib diisi.',
            'rejection_reason.min' => 'Alasan penolakan minimal 5 karakter.',
        ]);

        $verification = Verification::with('user')->findOrFail($id);

        DB::transaction(function () use ($verification, $request) {
            $verification->update([
                'verification_status' => 'rejected',
                'rejection_reason' => $request->rejection_reason,
                'verified_at' => now(),
            ]);
        });

        // Kirim notifikasi FCM hasil verifikasi ditolak
        $this->fcmService->sendToUser(
            $verification->user,
            'Verifikasi Bengkel Ditolak',
            "Pengajuan verifikasi bengkel ditolak. Alasan: {$request->rejection_reason}",
            [
                'type' => 'verification',
                'status' => 'rejected',
                'verification_id' => (string) $verification->id,
                'reason' => (string) $request->rejection_reason,
            ]
        );

        return redirect()->route('admin.bengkel.show', $verification->id)
            ->with('success', 'Pengajuan verifikasi bengkel telah ditolak beserta alasan penolakan.');
    }

    /**
     * Tampilkan pratinjau dokumen verifikasi secara aman (terproteksi sesi auth).
     */
    public function showDocument($id, $type)
    {
        $allowedTypes = ['id_card', 'workshop_photo', 'business_permit', 'mechanic_certificate'];

        if (! in_array($type, $allowedTypes)) {
            abort(404, 'Jenis dokumen tidak valid.');
        }

        $verification = Verification::findOrFail($id);
        $column = match ($type) {
            'id_card' => 'id_card_photo',
            'workshop_photo' => 'workshop_photo',
            'business_permit' => 'business_permit',
            'mechanic_certificate' => 'mechanic_certificate',
        };

        $path = $verification->$column;

        if (! $path) {
            abort(404, 'Dokumen belum diunggah.');
        }

        // Jika file ada di disk storage lokal
        if (Storage::disk('local')->exists($path)) {
            return Storage::disk('local')->response($path);
        }

        // Tampilkan placeholder SVG aman bila file fisik gambar belum tersedia (contoh data seeder)
        $label = match ($type) {
            'id_card' => 'KTP Pemilik Bengkel',
            'workshop_photo' => 'Foto Fisik Bengkel',
            'business_permit' => 'NIB / SIUP Bengkel',
            'mechanic_certificate' => 'Sertifikat Keahlian Mekanik',
        };

        $svg = "<svg xmlns='http://www.w3.org/2000/svg' width='800' height='500' viewBox='0 0 800 500'>
            <rect width='100%' height='100%' fill='#F8FAFC'/>
            <rect x='40' y='40' width='720' height='420' rx='16' fill='#FFFFFF' stroke='#CBD5E1' stroke-width='2'/>
            <rect x='60' y='60' width='680' height='40' rx='8' fill='#FEF3C7'/>
            <text x='50%' y='85' font-family='sans-serif' font-size='13' font-weight='600' fill='#D97706' text-anchor='middle'>[Pratinjau Data Sampel Demo — Dokumen Fisik Asli Belum Diunggah]</text>
            <text x='50%' y='230' font-family='sans-serif' font-size='24' font-weight='bold' fill='#0B1B33' text-anchor='middle'>{$label}</text>
            <text x='50%' y='270' font-family='sans-serif' font-size='14' fill='#64748B' text-anchor='middle'>Path Tercatat: {$path}</text>
            <text x='50%' y='320' font-family='sans-serif' font-size='12' fill='#475569' text-anchor='middle'>Unggah dokumen nyata melalui aplikasi mobile mitra atau endpoint POST /api/mitra/documents</text>
        </svg>";

        return response($svg, 200)->header('Content-Type', 'image/svg+xml');
    }
}
