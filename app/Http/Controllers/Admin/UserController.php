<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\User;
use App\Services\FcmService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    /**
     * Tampilkan daftar seluruh pengguna aplikasi (Layar Manajemen Pengguna Admin).
     */
    public function index(Request $request): Response
    {
        $rawRole = $request->query('role');
        $rawStatus = $request->query('status');
        $rawSearch = $request->query('search');
        $role = is_string($rawRole) ? trim($rawRole) : '';
        $status = is_scalar($rawStatus) ? trim((string) $rawStatus) : '';
        $search = is_string($rawSearch) ? trim($rawSearch) : '';

        // Tabel Data Pengguna khusus untuk Pengendara (user) & Mitra Bengkel.
        // Akun Administrator dikelola terpisah di menu Administrator.
        $query = User::whereIn('role', ['user', 'mitra'])->latest();

        // Filter berdasarkan peran (role)
        if ($role !== '' && in_array($role, ['user', 'mitra'], true)) {
            $query->where('role', $role);
        }

        // Filter berdasarkan status keaktifan (hanya 2 status: Aktif & Suspended)
        if ($status !== '' && in_array($status, ['1', '0', 'active', 'inactive', 'suspended'], true)) {
            if (in_array($status, ['1', 'active'], true)) {
                $query->where('is_active', true);
            } else {
                $query->where('is_active', false);
            }
        }

        // Pencarian nama, email, no HP, atau nama bengkel
        if ($search !== '') {
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $like) {
                $q->where('name', $like, "%{$search}%")
                  ->orWhere('email', $like, "%{$search}%")
                  ->orWhere('phone', $like, "%{$search}%")
                  ->orWhere('workshop_name', $like, "%{$search}%");
            });
        }

        $users = $query->paginate(10)->withQueryString()->through(fn (User $user) => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role,
            'workshop_name' => $user->workshop_name,
            'profile_photo_url' => $user->profile_photo
                ? '/storage/' . ltrim($user->profile_photo, '/')
                : null,
            'is_active' => (bool) $user->is_active,
            'suspend_reason' => $user->suspend_reason,
            'created_at_formatted' => $user->created_at?->copy()->setTimezone('Asia/Jakarta')->format('d M Y, H:i') ?? '-',
        ]);

        // Metrik statistik pengguna (khusus user reguler & mitra bengkel)
        $counts = [
            'all' => User::whereIn('role', ['user', 'mitra'])->count(),
            'user' => User::where('role', 'user')->count(),
            'mitra' => User::where('role', 'mitra')->count(),
            'active' => User::whereIn('role', ['user', 'mitra'])->where('is_active', true)->count(),
            'suspended' => User::whereIn('role', ['user', 'mitra'])->where('is_active', false)->count(),
        ];

        return Inertia::render('Admin/Users/Index', [
            'users' => $users,
            'counts' => $counts,
            'filters' => [
                'role' => $role,
                'status' => $status,
                'search' => $search,
            ],
            'suspendReasons' => config('suspend.reasons'),
            'suspendReasonsByRole' => config('suspend.reasons_by_role'),
        ]);
    }

    /**
     * Tampilkan detail spesifik dari seorang pengguna.
     */
    public function show($id): Response
    {
        $user = User::with([
            'vehicles',
            'latestVerification',
        ])
        ->withCount([
            'serviceRequestsAsUser',
            'serviceRequestsAsMitra',
            'reviews',
        ])
        ->findOrFail($id);

        // Akun admin dikelola terpisah; jangan buka lewat manajemen pengguna.
        abort_if($user->role === 'admin', 404);

        $averageRating = $user->role === 'mitra'
            ? DB::table('service_requests')
                ->join('reviews', 'reviews.service_request_id', '=', 'service_requests.id')
                ->where('service_requests.mitra_id', $user->id)
                ->avg('reviews.rating')
            : null;

        $reviewsCount = $user->role === 'mitra'
            ? DB::table('service_requests')
                ->join('reviews', 'reviews.service_request_id', '=', 'service_requests.id')
                ->where('service_requests.mitra_id', $user->id)
                ->count()
            : $user->reviews_count;

        return Inertia::render('Admin/Users/Show', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role' => $user->role,
                'profile_photo_url' => $user->profile_photo
                    ? '/storage/' . ltrim($user->profile_photo, '/')
                    : null,
                'is_active' => (bool) $user->is_active,
                'is_online' => (bool) $user->is_online,
                'suspend_reason' => $user->suspend_reason,
                'suspended_by' => $user->suspended_by,
                'suspended_at_formatted' => $user->suspended_at?->copy()->setTimezone('Asia/Jakarta')->format('d F Y, H:i'),
                'created_at_formatted' => $user->created_at?->copy()->setTimezone('Asia/Jakarta')->format('d F Y, H:i') ?? '-',
                'workshop_name' => $user->workshop_name,
                'workshop_address' => $user->workshop_address,
                'emergency_24h' => (bool) $user->emergency_24h,
                'operational_hours' => $user->operational_hours,
                'bank_name' => $user->bank_name,
                'bank_account_number' => $user->bank_account_number,
                'bank_account_holder' => $user->bank_account_holder,
                'qris_image_url' => $user->qris_image
                    ? '/storage/' . ltrim($user->qris_image, '/')
                    : null,
                'latest_verification_id' => $user->latestVerification?->id,
                'vehicles' => $user->vehicles->map(fn ($vehicle) => [
                    'id' => $vehicle->id,
                    'name' => $vehicle->name,
                    'plate' => $vehicle->plate,
                    'color' => $vehicle->color,
                    'is_primary' => (bool) $vehicle->is_primary,
                ])->values(),
                'service_requests_as_user_count' => $user->service_requests_as_user_count,
                'service_requests_as_mitra_count' => $user->service_requests_as_mitra_count,
                'reviews_count' => (int) $reviewsCount,
                'average_rating' => $averageRating === null ? null : (float) $averageRating,
            ],
            'suspendReasons' => config('suspend.reasons'),
            'suspendReasonsByRole' => config('suspend.reasons_by_role'),
        ]);
    }

    /**
     * Ubah status keaktifan pengguna (Aktifkan / Nonaktifkan).
     * Saat menonaktifkan, admin wajib mengisi alasan suspend.
     */
    public function toggleStatus(Request $request, $id)
    {
        $user = User::findOrFail($id);

        abort_if($user->role === 'admin', 404);

        // Mencegah admin menonaktifkan akunnya sendiri saat sedang login
        if (Auth::id() === $user->id) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun admin Anda sendiri.');
        }

        if ($request->has('is_active')) {
            $newState = $request->input('is_active');
            $isActive = is_scalar($newState)
                ? filter_var($newState, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
                : null;

            if ($isActive === null) {
                return back()->withErrors(['is_active' => 'Status akun tidak valid.']);
            }
        } else {
            $isActive = !(bool) $user->is_active;
        }

        if (!$isActive) {
            $allowedReasons = config("suspend.reasons_by_role.{$user->role}", config('suspend.reasons'));

            $validated = $request->validate([
                'suspend_reason' => [
                    'required',
                    'string',
                    Rule::in($allowedReasons),
                ],
                'suspend_note' => [
                    Rule::requiredIf($request->input('suspend_reason') === 'Lainnya'),
                    'nullable',
                    'string',
                    'max:500',
                ],
            ], [
                'suspend_reason.required' => 'Pilih alasan suspend.',
                'suspend_reason.in' => 'Pilih alasan suspend yang tersedia.',
                'suspend_note.required' => 'Catatan wajib diisi untuk alasan Lainnya.',
                'suspend_note.max' => 'Catatan suspend maksimal 500 karakter.',
            ]);

            $reasonLabel = $validated['suspend_reason'];
            $note = trim($validated['suspend_note'] ?? '');
            $suspendReason = $reasonLabel . ($note === '' ? '' : ': ' . $note);

            $user->is_active = false;
            $user->is_online = false;
            $user->suspend_reason = $suspendReason;
            $user->suspended_by = Auth::user()->name;
            $user->suspended_at = now();
            $user->save();

            // Kirim push pemberitahuan SEBELUM token Sanctum / fcm_token dicabut
            try {
                app(FcmService::class)->sendToUser(
                    $user,
                    'Akun Dinonaktifkan Sementara',
                    "Akun Anda dinonaktifkan sementara oleh Admin. Alasan: {$suspendReason}",
                    [
                        'type' => 'account_status',
                        'is_active' => 'false',
                        'reason' => (string) $suspendReason,
                        'channel_id' => FcmService::CHANNEL_GENERAL,
                    ]
                );
            } catch (\Throwable $e) {
                Log::warning("Gagal mengirim notifikasi FCM suspend user [{$user->id}]: ".$e->getMessage());
            }

            $user->tokens()->delete();

            AdminActivityLog::record(
                action: 'user.suspended',
                targetType: 'user',
                targetId: $user->id,
                targetLabel: "{$user->name} ({$user->email})",
                metadata: [
                    'role' => $user->role,
                    'reason' => $suspendReason,
                ],
                request: $request,
            );

            Log::info("Admin [ID: " . Auth::id() . "] mensuspend user [ID: {$user->id}] alasan: {$suspendReason}");

            return redirect()->back(fallback: route('admin.users.show', $user->id))
                ->with('success', "Akun {$user->name} berhasil dinonaktifkan (suspend).");
        }

        $user->is_active = true;
        $user->suspend_reason = null;
        $user->suspended_by = null;
        $user->suspended_at = null;
        $user->save();

        try {
            app(FcmService::class)->sendToUser(
                $user,
                'Akun Diaktifkan Kembali',
                'Akun Anda telah diaktifkan kembali oleh Admin. Anda dapat kembali menggunakan layanan MOGOKIN.',
                [
                    'type' => 'account_status',
                    'is_active' => 'true',
                    'reason' => '',
                    'channel_id' => FcmService::CHANNEL_GENERAL,
                ]
            );
        } catch (\Throwable $e) {
            Log::warning("Gagal mengirim notifikasi FCM aktivasi user [{$user->id}]: ".$e->getMessage());
        }

        AdminActivityLog::record(
            action: 'user.activated',
            targetType: 'user',
            targetId: $user->id,
            targetLabel: "{$user->name} ({$user->email})",
            metadata: [
                'role' => $user->role,
            ],
            request: $request,
        );

        Log::info("Admin [ID: " . Auth::id() . "] mengaktifkan kembali user [ID: {$user->id}].");

        return redirect()->back(fallback: route('admin.users.show', $user->id))
            ->with('success', "Akun {$user->name} berhasil diaktifkan kembali.");
    }

    /**
     * Hapus akun pengguna secara permanen.
     */
    public function destroy($id)
    {
        $user = User::findOrFail($id);

        abort_if($user->role === 'admin', 404);

        if (Auth::id() === $user->id) {
            return back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        // Cegah penghapusan jika memiliki riwayat order/pembayaran agar tidak terhapus cascade
        if ($user->serviceRequestsAsUser()->exists() || $user->serviceRequestsAsMitra()->exists()) {
            return back()->with('error', 'Pengguna tidak dapat dihapus karena masih memiliki riwayat transaksi atau relasi data terkait.');
        }

        try {
            $userId = (int) $user->id;
            $userName = $user->name;
            $userEmail = $user->email;
            $userRole = $user->role;
            $user->delete();

            AdminActivityLog::record(
                action: 'user.deleted',
                targetType: 'user',
                targetId: $userId,
                targetLabel: "{$userName} ({$userEmail})",
                metadata: [
                    'role' => $userRole,
                ],
            );

            Log::info("Admin [ID: " . Auth::id() . "] menghapus akun user [ID: {$id}, Nama: {$userName}].");
            return redirect()->route('admin.users.index')->with('success', "Pengguna {$userName} berhasil dihapus.");
        } catch (\Exception $e) {
            Log::error("Gagal menghapus user ID: {$id}. Error: " . $e->getMessage());
            return back()->with('error', 'Pengguna tidak dapat dihapus karena masih memiliki riwayat transaksi atau relasi data terkait.');
        }
    }
}
