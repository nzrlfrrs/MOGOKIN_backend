<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->query('search');
        $role = $request->query('role');
        $status = $request->query('status');

        $query = User::query()->whereIn('role', ['user', 'mitra'])->latest();

        if ($search) {
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($query) use ($search, $like) {
                $query->where('name', $like, "%{$search}%")
                    ->orWhere('email', $like, "%{$search}%")
                    ->orWhere('phone', $like, "%{$search}%");
            });
        }

        if (in_array($role, ['user', 'mitra'], true)) {
            $query->where('role', $role);
        }

        if (in_array($status, ['active', 'suspended'], true)) {
            $query->where('is_active', $status === 'active');
        }

        $users = $query->paginate(15)->withQueryString();

        return view('admin.users.index', compact('users', 'search', 'role', 'status'));
    }

    public function show(User $user)
    {
        abort_if($user->role === 'admin', 404);

        return view('admin.users.show', compact('user'));
    }

    public function toggleActive(Request $request, User $user)
    {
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
            'suspended_by' => $isActive ? null : $request->user()->name,
            'suspended_at' => $isActive ? null : now(),
        ]);

        return redirect()->route('admin.users.show', $user)
            ->with('success', $isActive ? 'Akun user berhasil diaktifkan kembali.' : 'Akun user berhasil dinonaktifkan.');
    }
}
