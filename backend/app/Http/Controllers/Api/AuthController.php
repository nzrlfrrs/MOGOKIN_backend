<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class AuthController extends Controller
{
    /**
     * Registrasi pengguna baru (User atau Mitra).
     */
    public function register(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', 'string', 'in:user,mitra'],
            'phone' => ['nullable', 'string', 'max:20'],
            'workshop_name' => ['required_if:role,mitra', 'nullable', 'string', 'max:150'],
            'workshop_address' => ['required_if:role,mitra', 'nullable', 'string'],
        ], [
            'name.required' => 'Nama wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah terdaftar.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
            'role.required' => 'Peran (role) wajib dipilih.',
            'role.in' => 'Peran harus berupa user atau mitra.',
            'workshop_name.required_if' => 'Nama bengkel wajib diisi untuk mitra.',
            'workshop_address.required_if' => 'Alamat bengkel wajib diisi untuk mitra.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role' => $request->role,
            'phone' => $request->phone,
            'workshop_name' => $request->role === 'mitra' ? $request->workshop_name : null,
            'workshop_address' => $request->role === 'mitra' ? $request->workshop_address : null,
            'is_active' => true,
            'is_online' => false,
        ]);

        $token = $user->createToken('mogokin_auth_token')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Pendaftaran berhasil.',
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'role' => $user->role,
                    'workshop_name' => $user->workshop_name,
                    'workshop_address' => $user->workshop_address,
                    'is_active' => (bool) $user->is_active,
                ],
                'token' => $token,
            ],
        ], 201);
    }

    /**
     * Login pengguna (Email + Password).
     */
    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Email atau password salah',
            ], 401);
        }

        // B2: Tolak login role admin di mobile API
        if ($user->role === 'admin') {
            return response()->json([
                'success' => false,
                'message' => 'Akun admin hanya dapat masuk melalui web dashboard.',
            ], 403);
        }

        // B5: Tolak akun yang dinonaktifkan
        if (! $user->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda dinonaktifkan. Silakan hubungi admin.',
            ], 403);
        }

        $token = $user->createToken('mogokin_auth_token')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil.',
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'role' => $user->role,
                    'workshop_name' => $user->workshop_name,
                    'workshop_address' => $user->workshop_address,
                    'is_active' => (bool) $user->is_active,
                ],
                'token' => $token,
            ],
        ], 200);
    }

    /**
     * Ambil data profil pengguna yang sedang login.
     */
    public function profile(Request $request)
    {
        $user = $request->user();

        if (! $user->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda dinonaktifkan. Silakan hubungi admin.',
            ], 403);
        }

        return response()->json([
            'success' => true,
            'message' => 'Profil berhasil dimuat.',
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role' => $user->role,
                'workshop_name' => $user->workshop_name,
                'workshop_address' => $user->workshop_address,
                'is_active' => (bool) $user->is_active,
            ],
        ], 200);
    }

    /**
     * Update atau hapus token FCM perangkat pengguna.
     */
    public function updateFcmToken(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'fcm_token' => ['nullable', 'string', 'max:255'],
        ], [
            'fcm_token.string' => 'FCM token harus berupa teks.',
            'fcm_token.max' => 'FCM token maksimal 255 karakter.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = $request->user();
        $user->update([
            'fcm_token' => $request->fcm_token,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'FCM token berhasil diperbarui.',
            'data' => [
                'fcm_token' => $user->fcm_token,
            ],
        ], 200);
    }

    /**
     * Logout pengguna dan cabut token saat ini.
     */
    public function logout(Request $request)
    {
        $user = $request->user();
        if ($user) {
            $user->currentAccessToken()?->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'Berhasil keluar',
        ], 200);
    }
}
