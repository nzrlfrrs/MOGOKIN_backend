<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    /**
     * Tampilkan formulir login admin (Layar A01).
     */
    public function showLoginForm(Request $request)
    {
        if (Auth::check() && Auth::user()->role === 'admin') {
            return redirect()->route('admin.overview');
        }

        if ($request->header('X-Inertia')) {
            return response()->json([
                'success' => false,
                'message' => 'Sesi administrator Anda telah berakhir. Silakan masuk kembali.',
            ], 401)->header('X-Mogokin-Session-Expired', '1');
        }

        return response()
            ->view('admin.auth.login', [
                'sessionExpired' => $request->boolean('session_expired'),
            ])
            ->header('X-Mogokin-Auth-Page', 'login');
    }

    /**
     * Proses autentikasi masuk admin (Session guard 'web').
     */
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withErrors([
                'email' => 'Email atau kata sandi salah.',
            ])->onlyInput('email', 'remember');
        }

        $user = Auth::user();

        // Tolak jika bukan role admin
        if ($user->role !== 'admin') {
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withErrors([
                'email' => 'Akses ditolak. Akun Anda bukan akun administrator.',
            ])->onlyInput('email', 'remember');
        }

        // Tolak jika akun dinonaktifkan
        if (! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withErrors([
                'email' => 'Akun administrator Anda sedang dinonaktifkan.',
            ])->onlyInput('email', 'remember');
        }

        $request->session()->regenerate();

        return redirect()->intended(route('admin.overview'));
    }

    /**
     * Keluar dari sesi admin pada perangkat saat ini tanpa memutus remember_token perangkat lain.
     */
    public function logout(Request $request)
    {
        Auth::guard('web')->logoutCurrentDevice();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login')->with('success', 'Anda telah berhasil keluar.');
    }
}
