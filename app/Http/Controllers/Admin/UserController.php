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

        $query = User::query()->latest();

        // Filter berdasarkan peran (role)
        if ($role && in_array($role, ['customer', 'mitra', 'montir', 'admin'])) {
            $query->where('role', $role);
        }

        // Filter berdasarkan status keaktifan
        if ($status !== null && in_array($status, ['1', '0', 'active', 'inactive'])) {
            $isActive = in_array($status, ['1', 'active'], true);
            $query->where('is_active', $isActive);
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

        // Metrik statistik pengguna
        $counts = [
            'all' => User::count(),
            'customer' => User::where('role', 'customer')->count(),
            'mitra' => User::where('role', 'mitra')->count(),
            'montir' => User::where('role', 'montir')->count(),
            'admin' => User::where('role', 'admin')->count(),
            'inactive' => User::where('is_active', false)->count(),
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
            'withdrawals',
        ])
        ->findOrFail($id);

        return view('admin.users.show', [
            'user' => $user,
        ]);
    }

    /**
     * Ubah status keaktifan pengguna (Aktifkan / Nonaktifkan).
     */
    public function toggleStatus($id)
    {
        $user = User::findOrFail($id);

        // Mencegah admin menonaktifkan akunnya sendiri saat sedang login
        if (Auth::id() === $user->id) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun admin Anda sendiri.');
        }

        $user->is_active = !$user->is_active;
        $user->save();

        $statusText = $user->is_active ? 'diaktifkan kembali' : 'dinonaktifkan';
        Log::info("Admin [ID: " . Auth::id() . "] mengubah status user [ID: {$user->id}] menjadi {$statusText}.");

        return back()->with('success', "Akun {$user->name} berhasil {$statusText}.");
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
