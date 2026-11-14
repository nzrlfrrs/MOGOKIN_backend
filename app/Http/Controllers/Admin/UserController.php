<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class UserController extends Controller
{
    /**
     * Tampilkan daftar seluruh pengguna aplikasi (Layar Manajemen Pengguna Admin).
     */
    public function index(Request $request)
    {
        $role = $request->query('role');
        $status = $request->query('status');
        $search = $request->query('search');

        // Tabel Data Pengguna khusus untuk Pengendara (user) & Mitra Bengkel.
        // Akun Administrator dikelola terpisah di menu Administrator.
        $query = User::whereIn('role', ['user', 'mitra'])->latest();

        // Filter berdasarkan peran (role)
        if ($role && in_array($role, ['user', 'mitra'])) {
            $query->where('role', $role);
        }

        // Filter berdasarkan status keaktifan
        if ($status !== null && in_array($status, ['1', '0', 'active', 'inactive', 'suspended'])) {
            if (in_array($status, ['1', 'active'], true)) {
                $query->where('is_active', true);
            } elseif (in_array($status, ['0', 'inactive'], true)) {
                $query->where('is_active', false)->whereNull('suspend_reason');
            } elseif ($status === 'suspended') {
                $query->where('is_active', false)->whereNotNull('suspend_reason');
            }
        }

        // Pencarian nama, email, no HP, atau nama bengkel
        if ($search) {
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $like) {
                $q->where('name', $like, "%{$search}%")
                  ->orWhere('email', $like, "%{$search}%")
                  ->orWhere('phone', $like, "%{$search}%")
                  ->orWhere('workshop_name', $like, "%{$search}%");
            });
        }

        $users = $query->paginate(10)->withQueryString();

        // Metrik statistik pengguna (khusus user reguler & mitra bengkel)
        $counts = [
            'all' => User::whereIn('role', ['user', 'mitra'])->count(),
            'user' => User::where('role', 'user')->count(),
            'mitra' => User::where('role', 'mitra')->count(),
            'inactive' => User::whereIn('role', ['user', 'mitra'])->where('is_active', false)->count(),
            'suspended' => User::whereIn('role', ['user', 'mitra'])->where('is_active', false)->whereNotNull('suspend_reason')->count(),
        ];

        return view('admin.users.index', [
            'users' => $users,
            'counts' => $counts,
            'currentRole' => $role,
            'currentStatus' => $status,
            'search' => $search,
        ]);
    }

    /**
     * Tampilkan detail spesifik dari seorang pengguna.
     */
    public function show($id)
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

        return view('admin.users.show', [
            'user' => $user,
        ]);
    }

    /**
     * Suspend / aktifkan pengguna dengan alasan wajib (form detail pengguna).
     */
    public function toggleActive(Request $request, $id)
    {
        $user = User::findOrFail($id);

        abort_if($user->role === 'admin', 404);

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
            'suspend_reason' => ['required_if:is_active,0', 'nullable', 'string', 'max:500'],
        ], [
            'suspend_reason.required_if' => 'Alasan suspend wajib diisi saat menonaktifkan akun.',
            'suspend_reason.max' => 'Alasan suspend maksimal 500 karakter.',
        ]);

        $isActive = (bool) $validated['is_active'];

        $user->update([
            'is_active' => $isActive,
            'suspend_reason' => $isActive ? null : $validated['suspend_reason'],
            'suspended_by' => $isActive ? null : Auth::user()->name,
            'suspended_at' => $isActive ? null : now(),
        ]);

        Log::info("Admin [ID: " . Auth::id() . "] " . ($isActive ? 'mengaktifkan' : 'mensuspend') . " user [ID: {$user->id}]" . ($isActive ? '.' : " alasan: {$user->suspend_reason}"));

        return redirect()->route('admin.users.show', $user->id)
            ->with('success', $isActive ? "Akun {$user->name} berhasil diaktifkan kembali." : "Akun {$user->name} berhasil dinonaktifkan (suspend).");
    }

    /**
     * Ubah status keaktifan pengguna (Aktifkan / Nonaktifkan).
     * Saat menonaktifkan, admin wajib mengisi alasan suspend.
     */
    public function toggleStatus(Request $request, $id)
    {
        $user = User::findOrFail($id);

        // Mencegah admin menonaktifkan akunnya sendiri saat sedang login
        if (Auth::id() === $user->id) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun admin Anda sendiri.');
        }

        $newState = $request->input('is_active');
        $isActive = ($newState === '1' || $newState === true || $newState === 'true');

        if (!$isActive) {
            // Suspend: wajib isi alasan
            $suspendReason = trim((string) $request->input('suspend_reason', ''));
            if ($suspendReason === '') {
                return back()->with('error', 'Alasan suspend wajib diisi saat menonaktifkan akun.');
            }

            $user->is_active = false;
            $user->suspend_reason = $suspendReason;
            $user->suspended_by = Auth::user()->name;
            $user->suspended_at = now();
            $user->save();

            Log::info("Admin [ID: " . Auth::id() . "] mensuspend user [ID: {$user->id}] alasan: {$suspendReason}");

            return back()->with('success', "Akun {$user->name} berhasil dinonaktifkan (suspend).");
        }

        // Aktifkan kembali
        $user->is_active = true;
        $user->suspend_reason = null;
        $user->suspended_by = null;
        $user->suspended_at = null;
        $user->save();

        Log::info("Admin [ID: " . Auth::id() . "] mengaktifkan kembali user [ID: {$user->id}].");

        return back()->with('success', "Akun {$user->name} berhasil diaktifkan kembali.");
    }

    /**
     * Hapus akun pengguna secara permanen.
     */
    public function destroy($id)
    {
        $user = User::findOrFail($id);

        if (Auth::id() === $user->id) {
            return back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        try {
            $userName = $user->name;
            $user->delete();

            Log::info("Admin [ID: " . Auth::id() . "] menghapus akun user [ID: {$id}, Nama: {$userName}].");
            return redirect()->route('admin.users.index')->with('success', "Pengguna {$userName} berhasil dihapus.");
        } catch (\Exception $e) {
            Log::error("Gagal menghapus user ID: {$id}. Error: " . $e->getMessage());
            return back()->with('error', 'Pengguna tidak dapat dihapus karena masih memiliki riwayat transaksi atau relasi data terkait.');
        }
    }
}
