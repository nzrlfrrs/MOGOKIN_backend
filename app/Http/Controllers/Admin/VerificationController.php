<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\Review;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\Verification;
use App\Services\FcmService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class VerificationController extends Controller
{
    protected FcmService $fcmService;

    public function __construct(?FcmService $fcmService = null)
    {
        $this->fcmService = $fcmService ?? app(FcmService::class);
    }

    public function index(Request $request): Response
    {
        Verification::autoRejectExpired();

        $rawStatus = $request->query('status');
        $rawSearch = $request->query('search');
        $status = is_string($rawStatus) ? trim($rawStatus) : '';
        $search = is_string($rawSearch) ? trim($rawSearch) : '';

        $query = Verification::with('user')->latest();

        if ($status !== '' && in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $query->where('verification_status', $status);
        }

        if ($search !== '') {
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->whereHas('user', function ($q) use ($search, $like) {
                $q->where('name', $like, "%{$search}%")
                  ->orWhere('email', $like, "%{$search}%")
                  ->orWhere('workshop_name', $like, "%{$search}%");
            });
        }

        $verifications = $query->paginate(10)->withQueryString()->through(function (Verification $v) {
            $createdAtWib = $v->created_at?->copy()->setTimezone('Asia/Jakarta');

            return [
                'id' => $v->id,
                'id_card_number' => $v->id_card_number,
                'verification_status' => $v->verification_status,
                'created_at_date' => $createdAtWib ? $createdAtWib->format('d M Y') : '-',
                'created_at_time' => $createdAtWib ? $createdAtWib->format('H:i') : '-',
            'user' => [
                'id' => $v->user?->id,
                'name' => $v->user?->name ?? '-',
                'email' => $v->user?->email ?? '-',
                'phone' => $v->user?->phone,
                'workshop_name' => $v->user?->workshop_name,
                'workshop_address' => $v->user?->workshop_address,
            ],
            'documents' => [
                'id_card' => $this->formatDocumentMeta($v->id, 'id_card', $v->id_card_photo),
                'workshop_photo' => $this->formatDocumentMeta($v->id, 'workshop_photo', $v->workshop_photo),
            ],
            ];
        });

        $totalMitraUsers = User::where('role', 'mitra')->count();
        $counts = [
            'all' => $totalMitraUsers,
            'pending' => Verification::where('verification_status', 'pending')->count(),
            'approved' => Verification::where('verification_status', 'approved')->count(),
            'rejected' => Verification::where('verification_status', 'rejected')->count(),
        ];

        return Inertia::render('Admin/Verifications/Index', [
            'verifications' => $verifications,
            'filters' => [
                'status' => $status ?? '',
                'search' => $search ?? '',
            ],
            'counts' => $counts,
            'totalMitraUsers' => $totalMitraUsers,
        ]);
    }

    public function show($id): Response
    {
        Verification::autoRejectExpired();

        $verification = Verification::with('user')->find($id);
        if (! $verification) {
            $verification = Verification::with('user')->where('user_id', $id)->latest()->firstOrFail();
        }

        $mitra = $verification->user;

        $orders = ServiceRequest::where('mitra_id', $mitra->id)
            ->with(['user', 'vehicle', 'payment', 'review'])
            ->latest('created_at')
            ->get();

        $totalOrders = $orders->count();
        $totalEarnings = (float) $orders->sum(
            fn ($o) => $o->payment?->payment_status === 'paid' ? (float) $o->payment->mitra_earnings : 0
        );
        $avgRating = Review::whereHas('serviceRequest', function ($q) use ($mitra) {
            $q->where('mitra_id', $mitra->id);
        })->avg('rating');
        $avgRating = $avgRating ? round($avgRating, 1) : 0;

        $mappedOrders = $orders->map(fn (ServiceRequest $order) => [
            'id' => $order->id,
            'service_code' => $order->service_code,
            'problem_type' => $order->problem_type,
            'created_at_formatted' => $order->created_at ? $order->created_at->copy()->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') : '-',
            'user_name' => $order->user?->name ?? 'User #' . $order->user_id,
            'user_phone' => $order->user?->phone ?? '-',
            'vehicle_plate' => $order->vehicle?->plate ?? '-',
            'payment' => $order->payment ? [
                'amount' => (float) $order->payment->amount,
                'mitra_earnings' => (float) $order->payment->mitra_earnings,
                'payment_method' => $order->payment->payment_method,
                'payment_status' => $order->payment->payment_status,
            ] : null,
            'review_rating' => $order->review?->rating,
        ])->values()->all();

        return Inertia::render('Admin/Verifications/Show', [
            'verification' => [
                'id' => $verification->id,
                'id_card_number' => $verification->id_card_number,
                'verification_status' => $verification->verification_status,
                'rejection_reason' => $verification->rejection_reason,
                'created_at_formatted' => $verification->created_at ? $verification->created_at->copy()->setTimezone('Asia/Jakarta')->format('d F Y, H:i') : '-',
                'created_at_timestamp_ms' => $verification->created_at ? $verification->created_at->timestamp * 1000 : null,
                'verified_at_formatted' => $verification->verified_at ? $verification->verified_at->copy()->setTimezone('Asia/Jakarta')->format('d M Y, H:i') : '-',
                'user' => [
                    'id' => $mitra->id,
                    'name' => $mitra->name,
                    'email' => $mitra->email,
                    'phone' => $mitra->phone,
                    'workshop_name' => $mitra->workshop_name,
                    'workshop_address' => $mitra->workshop_address,
                    'latitude' => $mitra->latitude,
                    'longitude' => $mitra->longitude,
                ],
                'documents' => [
                    'id_card' => $this->formatDocumentMeta($verification->id, 'id_card', $verification->id_card_photo),
                    'workshop_photo' => $this->formatDocumentMeta($verification->id, 'workshop_photo', $verification->workshop_photo),
                    'business_permit' => $this->formatDocumentMeta($verification->id, 'business_permit', $verification->business_permit),
                    'mechanic_certificate' => $this->formatDocumentMeta($verification->id, 'mechanic_certificate', $verification->mechanic_certificate),
                ],
            ],
            'orders' => $mappedOrders,
            'summary' => [
                'totalOrders' => $totalOrders,
                'totalEarnings' => $totalEarnings,
                'avgRating' => $avgRating,
            ],
        ]);
    }

    public function approve($id)
    {
        Verification::autoRejectExpired();

        $verification = Verification::with('user')->findOrFail($id);

        if (
            empty($verification->id_card_photo) ||
            $verification->id_card_photo === 'pending' ||
            empty($verification->workshop_photo) ||
            $verification->workshop_photo === 'pending'
        ) {
            return redirect()->route('admin.bengkel.show', $verification->id)
                ->with('error', 'Pengajuan tidak dapat disetujui karena berkas wajib (KTP Pemilik atau Foto Fisik Bengkel) belum lengkap.');
        }

        DB::transaction(function () use ($verification) {
            $verification->update([
                'verification_status' => 'approved',
                'rejection_reason' => null,
                'verified_at' => now(),
            ]);

            if ($verification->user->suspend_reason === null) {
                $verification->user->update([
                    'is_active' => true,
                ]);
            }

            $targetLabel = trim(($verification->user->workshop_name ?: $verification->user->name) . " ({$verification->user->email})");
            AdminActivityLog::record(
                action: 'verification.approved',
                targetType: 'verification',
                targetId: $verification->id,
                targetLabel: $targetLabel,
                metadata: [
                    'user_id' => $verification->user_id,
                    'workshop_name' => $verification->user->workshop_name,
                ],
            );
        });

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
            $wasApproved = $verification->verification_status === 'approved';

            $verification->update([
                'verification_status' => 'rejected',
                'rejection_reason' => $request->rejection_reason,
                'verified_at' => now(),
            ]);

            if ($wasApproved) {
                $verification->user->update([
                    'is_active' => false,
                    'is_online' => false,
                ]);
            }

            $targetLabel = trim(($verification->user->workshop_name ?: $verification->user->name) . " ({$verification->user->email})");
            AdminActivityLog::record(
                action: 'verification.rejected',
                targetType: 'verification',
                targetId: $verification->id,
                targetLabel: $targetLabel,
                metadata: [
                    'user_id' => $verification->user_id,
                    'workshop_name' => $verification->user->workshop_name,
                    'reason' => (string) $request->rejection_reason,
                ],
                request: $request,
            );
        });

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

        if (Storage::disk('local')->exists($path)) {
            return Storage::disk('local')->response($path);
        }

        $label = match ($type) {
            'id_card' => 'KTP Pemilik Bengkel',
            'workshop_photo' => 'Foto Fisik Bengkel',
            'business_permit' => 'NIB / SIUP Bengkel',
            'mechanic_certificate' => 'Sertifikat Keahlian Mekanik',
        };

        $escapedLabel = htmlspecialchars($label, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $escapedPath = htmlspecialchars((string) $path, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $svg = "<svg xmlns='http://www.w3.org/2000/svg' width='800' height='500' viewBox='0 0 800 500'>
            <rect width='100%' height='100%' fill='#F8FAFC'/>
            <rect x='40' y='40' width='720' height='420' rx='16' fill='#FFFFFF' stroke='#CBD5E1' stroke-width='2'/>
            <rect x='60' y='60' width='680' height='40' rx='8' fill='#FEF3C7'/>
            <text x='50%' y='85' font-family='sans-serif' font-size='13' font-weight='600' fill='#D97706' text-anchor='middle'>[Pratinjau Data Sampel Demo — Dokumen Fisik Asli Belum Diunggah]</text>
            <text x='50%' y='230' font-family='sans-serif' font-size='24' font-weight='bold' fill='#0B1B33' text-anchor='middle'>{$escapedLabel}</text>
            <text x='50%' y='270' font-family='sans-serif' font-size='14' fill='#64748B' text-anchor='middle'>Path Tercatat: {$escapedPath}</text>
            <text x='50%' y='320' font-family='sans-serif' font-size='12' fill='#475569' text-anchor='middle'>Unggah dokumen nyata melalui aplikasi mobile mitra atau endpoint POST /api/mitra/documents</text>
        </svg>";

        return response($svg, 200)->header('Content-Type', 'image/svg+xml');
    }

    private function formatDocumentMeta(int $verificationId, string $type, ?string $path): array
    {
        $uploaded = ! empty($path) && $path !== 'pending';
        $isImage = $uploaded && (bool) preg_match('/\.(jpg|jpeg|png|webp|gif|svg)$/i', $path);

        return [
            'uploaded' => $uploaded,
            'is_image' => $isImage,
            'url' => $uploaded ? route('admin.bengkel.document', ['id' => $verificationId, 'type' => $type], false) : null,
        ];
    }
}
