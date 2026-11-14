<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdministratorController extends Controller
{
    /**
     * Tampilkan daftar administrator internal sistem.
     */
    public function index(Request $request)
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

        $admins = $query->paginate(10)->withQueryString();

        return view('admin.administrators.index', [
            'admins' => $admins,
            'search' => $search,
            'totalAdmin' => User::where('role', 'admin')->count(),
        ]);
    }

    /**
     * Tampilkan detail profil administrator.
     */
    public function show($id)
    {
        $admin = User::where('role', 'admin')->findOrFail($id);

        return view('admin.administrators.show', [
            'admin' => $admin,
        ]);
    }
}
