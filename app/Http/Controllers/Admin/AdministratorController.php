<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AdministratorController extends Controller
{
    /**
     * Tampilkan daftar administrator internal sistem (SPA Inertia).
     */
    public function index(Request $request): Response
    {
        $search = $request->query('search');

        $query = User::where('role', 'admin')->latest();

        if ($search) {
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $like) {
                $q->where('name', $like, "%{$search}%")
                  ->orWhere('email', $like, "%{$search}%")
                  ->orWhere('phone', $like, "%{$search}%");
            });
        }

        $currentId = Auth::id();

        $admins = $query->paginate(10)->withQueryString()->through(fn (User $item) => [
            'id' => $item->id,
            'name' => $item->name,
            'email' => $item->email,
            'phone' => $item->phone,
            'is_active' => (bool) $item->is_active,
            'is_self' => $currentId === $item->id,
            'created_at_formatted' => $item->created_at ? $item->created_at->format('d M Y, H:i') : '-',
        ]);

        return Inertia::render('Admin/Administrators/Index', [
            'admins' => $admins,
            'filters' => [
                'search' => $search ?? '',
            ],
            'totalAdmin' => User::where('role', 'admin')->count(),
        ]);
    }

    /**
     * Tampilkan detail profil administrator (SPA Inertia).
     */
    public function show($id): Response
    {
        $admin = User::where('role', 'admin')->findOrFail($id);

        return Inertia::render('Admin/Administrators/Show', [
            'admin' => [
                'id' => $admin->id,
                'name' => $admin->name,
                'email' => $admin->email,
                'phone' => $admin->phone,
                'is_active' => (bool) $admin->is_active,
                'is_self' => Auth::id() === $admin->id,
                'created_at_long' => $admin->created_at ? $admin->created_at->format('d F Y, H:i') : '-',
            ],
        ]);
    }
}
