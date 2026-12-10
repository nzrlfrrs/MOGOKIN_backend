<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SendOtpMailJob;
use App\Mail\OtpVerificationMail;
use App\Models\MitraCommissionInvoice;
use App\Models\OrderMessage;
use App\Models\PasswordResetToken;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

class AuthController extends Controller
{
    /**
     * Batas maksimal perangkat aktif bersamaan per akun (FIFO).
     */
    public const MAX_ACTIVE_DEVICES = 3;

    /**
     * Daftar status pesanan aktif yang sedang ditangani mitra.
     */
    public const MITRA_ACTIVE_ORDER_STATUSES = [
        'diterima',
        'menuju_lokasi',
        'tiba',
        'inspeksi',
        'menunggu_pembayaran',
    ];

    /**
     * Terbitkan token Sanctum baru dengan mempertahankan maksimal MAX_ACTIVE_DEVICES
     * sesi aktif per akun. Jika kuota penuh, cabut token terlama (FIFO berdasarkan
     * last_used_at ASC / id ASC) agar perangkat lama otomatis keluar (401).
     */
    protected function issueMultiDeviceToken(User $user, ?string $deviceName = null): string
    {
        $maxDevices = self::MAX_ACTIVE_DEVICES;
        $tokenName = trim((string) ($deviceName ?: 'mogokin_auth_token'));
        if ($tokenName === '') {
            $tokenName = 'mogokin_auth_token';
        }

        return DB::transaction(function () use ($user, $maxDevices, $tokenName) {
            $existingTokens = $user->tokens()
                ->orderByRaw('COALESCE(last_used_at, created_at) ASC')
                ->orderBy('id', 'asc')
                ->get(['id']);

            $excessCount = $existingTokens->count() - ($maxDevices - 1);
            if ($excessCount > 0) {
                $idsToRevoke = $existingTokens->take($excessCount)->pluck('id')->all();
                $user->tokens()->whereIn('id', $idsToRevoke)->delete();
                $this->syncUserFcmToken($user);
            }

            return $user->createToken($tokenName)->plainTextToken;
        });
    }

    /**
     * Sinkronkan kolom `users.fcm_token` agar selalu mencerminkan token perangkat
     * yang masih aktif (atau null jika seluruh sesi sudah dicabut/logout).
     */
    protected function syncUserFcmToken(User $user): void
    {
        $fallbackToken = $user->tokens()
            ->whereNotNull('fcm_token')
            ->where('fcm_token', '!=', '')
            ->latest('id')
            ->value('fcm_token');

        $user->forceFill(['fcm_token' => $fallbackToken])->save();
    }

    /**
     * Ambil pesanan aktif yang sedang ditangani mitra (untuk sinkronisasi multi-device).
     */
    protected function resolveMitraActiveOrder(User $user): ?\App\Models\ServiceRequest
    {
        $activeOrder = \App\Models\ServiceRequest::where('mitra_id', $user->id)
            ->whereHas('activeStatusLog', function ($q) {
                $q->whereIn('status', self::MITRA_ACTIVE_ORDER_STATUSES);
            })
            ->with([
                'user:id,name,phone,profile_photo',
                'vehicle',
                'mitra:id,name,phone,workshop_name,workshop_address,latitude,longitude,bank_name,bank_account_number,bank_account_holder,qris_image,profile_photo',
                'serviceItems',
                'activeStatusLog',
                'statusLogs' => fn ($q) => $q->reorder('status_at', 'desc')->orderBy('id', 'desc'),
                'payment',
            ])
            ->latest('id')
            ->first();

        if ($activeOrder !== null) {
            $unreadMessagesCount = OrderMessage::where('service_request_id', $activeOrder->id)
                ->where('sender_id', '!=', $user->id)
                ->whereNull('read_at')
                ->count();
            $activeOrder->setAttribute('unread_messages_count', (int) $unreadMessagesCount);
        }

        return $activeOrder;
    }

    /**
     * Cek apakah mitra terkunci sementara khusus karena tunggakan komisi bulanan.
     */
    protected function isCommissionOverdueLocked(User $user): bool
    {
        return $user->role === 'mitra'
            && ! $user->is_active
            && $user->suspend_reason === MitraCommissionInvoice::OVERDUE_SUSPEND_REASON;
    }

    /**
     * Registrasi pengguna baru (User atau Mitra).
     */
    public function register(Request $request)
    {
        if (is_string($request->input('email'))) {
            $request->merge([
                'email' => strtolower(trim($request->input('email'))),
            ]);
        }

        $passwordRules = ['required', 'string', 'min:8'];
        if ($request->has('password_confirmation')) {
            $passwordRules[] = 'confirmed';
        }

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => $passwordRules,
            'role' => ['required', 'string', 'in:user,mitra'],
            'phone' => ['nullable', 'string', 'max:20'],
            'workshop_name' => ['required_if:role,mitra', 'nullable', 'string', 'max:150'],
            'workshop_address' => ['required_if:role,mitra', 'nullable', 'string'],
            'latitude' => ['nullable', 'numeric'],
            'longitude' => ['nullable', 'numeric'],
        ], [
            'name.required' => 'Nama wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah terdaftar.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak sama.',
            'role.required' => 'Peran (role) wajib dipilih.',
            'role.in' => 'Peran harus berupa user atau mitra.',
            'workshop_name.required_if' => 'Nama bengkel wajib diisi.',
            'workshop_address.required_if' => 'Alamat bengkel wajib diisi.',
        ]);

        if ($validator->fails()) {
            $errors = $validator->errors()->toArray();

            // Sertakan errors.password_confirmation berdampingan jika konfirmasi kata sandi tidak sama
            if ($request->has('password_confirmation') && $request->password !== $request->password_confirmation) {
                $errors['password_confirmation'] = ['Konfirmasi kata sandi tidak sama.'];
            }

            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors' => $errors,
            ], 422);
        }

        $email = strtolower(trim((string) $request->email));
        if (User::whereRaw('LOWER(email) = ?', [$email])->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors' => [
                    'email' => ['Email sudah terdaftar.'],
                ],
            ], 422);
        }

        try {
            $user = User::create([
                'name' => $request->name,
                'email' => $email,
                'password' => Hash::make($request->password),
                'role' => $request->role,
                'phone' => $request->phone,
                'workshop_name' => $request->role === 'mitra' ? $request->workshop_name : null,
                'workshop_address' => $request->role === 'mitra' ? $request->workshop_address : null,
                'latitude' => $request->role === 'mitra' ? $request->latitude : null,
                'longitude' => $request->role === 'mitra' ? $request->longitude : null,
                'is_active' => true,
                'is_online' => false,
            ]);
        } catch (UniqueConstraintViolationException|QueryException $e) {
            $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
            $isDuplicateEmail = $e instanceof UniqueConstraintViolationException
                || in_array($sqlState, ['23505', '23000'], true);

            if ($isDuplicateEmail && str_contains(strtolower($e->getMessage()), 'email')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validasi gagal.',
                    'errors' => [
                        'email' => ['Email sudah terdaftar.'],
                    ],
                ], 422);
            }

            throw $e;
        }

        $token = $this->issueMultiDeviceToken($user, $request->input('device_name'));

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
                    'latitude' => $user->latitude,
                    'longitude' => $user->longitude,
                    'is_active' => (bool) $user->is_active,
                    'suspend_reason' => $user->suspend_reason,
                    'is_commission_overdue_locked' => false,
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
        if (is_string($request->input('email'))) {
            $request->merge([
                'email' => strtolower(trim($request->input('email'))),
            ]);
        }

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

        $email = strtolower(trim((string) $request->email));
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Email atau password salah',
            ], 401);
        }

        // Tahap 0: Tolak role admin di mobile API tanpa menerbitkan token
        if ($user->role === 'admin') {
            return response()->json([
                'success' => false,
                'message' => 'Admin masuk lewat web dashboard',
                'errors' => [],
            ], 403);
        }

        $isCommissionOverdueLock = $this->isCommissionOverdueLocked($user);

        if (! $user->is_active && ! $isCommissionOverdueLock) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda dinonaktifkan. Silakan hubungi admin.',
            ], 403);
        }

        $token = $this->issueMultiDeviceToken($user, $request->input('device_name'));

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
                    'latitude' => $user->latitude,
                    'longitude' => $user->longitude,
                    'is_active' => (bool) $user->is_active,
                    'suspend_reason' => $user->suspend_reason,
                    'is_commission_overdue_locked' => $isCommissionOverdueLock,
                    'qris_image' => $user->qris_image ?: null,
                ],
                'token' => $token,
            ],
        ], 200);
    }

    /**
     * Format data profil pengguna sesuai peran (mitra vs pengendara).
     */
    protected function formatProfileData(User $user): array
    {
        $baseData = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role,
            'is_active' => (bool) $user->is_active,
            'suspend_reason' => $user->suspend_reason,
            'is_commission_overdue_locked' => $this->isCommissionOverdueLocked($user),
            'profile_photo' => $user->profile_photo ?: null,
        ];

        if ($user->role === 'mitra') {
            // Kalkulasi rating dan total ulasan pesanan yang diselesaikan mitra ini
            $reviewsQuery = \App\Models\Review::whereHas('serviceRequest', function ($q) use ($user) {
                $q->where('mitra_id', $user->id);
            });
            $ratingCount = (int) $reviewsQuery->count();
            $avgRating = $ratingCount > 0 ? round((float) $reviewsQuery->avg('rating'), 1) : null;

            // Data verifikasi berkas legalitas bengkel
            $latestVerification = $user->latestVerification;
            $verificationStatus = $latestVerification ? $latestVerification->verification_status : null;
            $rejectionReason = ($verificationStatus === 'rejected') ? $latestVerification->rejection_reason : null;

            return array_merge($baseData, [
                'workshop_name' => $user->workshop_name,
                'workshop_address' => $user->workshop_address,
                'latitude' => $user->latitude !== null ? (float) $user->latitude : null,
                'longitude' => $user->longitude !== null ? (float) $user->longitude : null,
                'is_online' => (bool) $user->is_online,
                'rating' => $avgRating,
                'rating_count' => $ratingCount,
                'verification_status' => $verificationStatus,
                'rejection_reason' => $rejectionReason,
                'description' => $user->description ?: null,
                'bank_name' => $user->bank_name ?: null,
                'bank_account_number' => $user->bank_account_number ?: null,
                'bank_account_holder' => $user->bank_account_holder ?: null,
                'qris_image' => $user->qris_image ?: null,
                'operational_hours' => $user->operational_hours ?: null,
                'emergency_24h' => (bool) $user->emergency_24h,
                'active_order' => $this->resolveMitraActiveOrder($user),
            ]);
        }

        // Untuk role pengendara / non-mitra
        return array_merge($baseData, [
            'rating' => null,
            'rating_count' => 0,
        ]);
    }

    /**
     * Ambil data profil pengguna yang sedang login.
     */
    public function profile(Request $request)
    {
        $user = $request->user();

        $isCommissionOverdueLock = $this->isCommissionOverdueLocked($user);

        if (! $user->is_active && ! $isCommissionOverdueLock) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda dinonaktifkan. Silakan hubungi admin.',
            ], 403);
        }

        return response()->json([
            'success' => true,
            'message' => 'Profil berhasil dimuat.',
            'data' => $this->formatProfileData($user),
        ], 200);
    }

    /**
     * PUT /api/profile
     * Perbarui data profil pengguna atau bengkel mitra.
     */
    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $isCommissionOverdueLock = $this->isCommissionOverdueLocked($user);

        if (! $user->is_active && ! $isCommissionOverdueLock) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda dinonaktifkan. Silakan hubungi admin.',
            ], 403);
        }

        // Jika bukan mitra tapi mencoba mengirim atribut bengkel -> Tolak 403
        if ($user->role !== 'mitra') {
            if ($request->has('workshop_name') || $request->has('workshop_address') || $request->has('description')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Hanya akun mitra yang dapat mengatur profil bengkel.',
                ], 403);
            }
        }

        $validator = Validator::make($request->all(), [
            'name' => ['sometimes', 'string', 'max:100'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'workshop_name' => ['sometimes', 'string', 'max:150'],
            'workshop_address' => ['sometimes', 'string'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'profile_photo' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_profile_photo' => ['sometimes', 'boolean'],
        ], [
            'name.string' => 'Nama harus berupa teks.',
            'name.max' => 'Nama maksimal 100 karakter.',
            'phone.string' => 'Nomor telepon harus berupa teks.',
            'phone.max' => 'Nomor telepon maksimal 20 karakter.',
            'workshop_name.string' => 'Nama bengkel harus berupa teks.',
            'workshop_name.max' => 'Nama bengkel maksimal 150 karakter.',
            'workshop_address.string' => 'Alamat bengkel harus berupa teks.',
            'description.string' => 'Deskripsi bengkel harus berupa teks.',
            'description.max' => 'Deskripsi bengkel maksimal 1000 karakter.',
            'profile_photo.image' => 'Foto profil harus berupa gambar.',
            'profile_photo.mimes' => 'Format foto profil harus jpg, jpeg, png, atau webp.',
            'profile_photo.max' => 'Ukuran foto profil maksimal 5 MB.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $payload = [];
        if ($request->has('name')) {
            $payload['name'] = $request->input('name');
        }
        if ($request->has('phone')) {
            $payload['phone'] = $request->input('phone');
        }

        if ($user->role === 'mitra') {
            if ($request->has('workshop_name')) {
                $payload['workshop_name'] = $request->input('workshop_name');
            }
            if ($request->has('workshop_address')) {
                $payload['workshop_address'] = $request->input('workshop_address');
            }
            if ($request->has('description')) {
                $payload['description'] = $request->input('description');
            }
        }

        // Foto profil: upload file baru, atau hapus dengan remove_profile_photo=true
        if ($request->boolean('remove_profile_photo')) {
            $this->deleteProfilePhoto($user);
            $payload['profile_photo'] = null;
        } elseif ($request->hasFile('profile_photo')) {
            $file = $request->file('profile_photo');
            $fileName = "profile_{$user->id}_" . time() . '.' . $file->getClientOriginalExtension();
            $path = $file->storeAs('profiles', $fileName, 'public');
            if ($user->profile_photo) {
                $this->deleteProfilePhoto($user);
            }
            $payload['profile_photo'] = $path;
        }

        if (!empty($payload)) {
            $user->update($payload);
        }

        $fresh = $user->fresh();

        return response()->json([
            'success' => true,
            'message' => 'Profil berhasil diperbarui.',
            'data' => $this->formatProfileData($fresh),
        ], 200);
    }

    /**
     * Hapus file foto profil lama dari storage publik bila masih ada.
     */
    protected function deleteProfilePhoto(User $user): void
    {
        if ($user->profile_photo) {
            $path = $user->profile_photo;
            $user->profile_photo = null;
            $user->saveQuietly();
            \Illuminate\Support\Facades\Storage::disk('public')->delete($path);
        }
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
        $fcmToken = $request->fcm_token;

        $currentToken = $user->currentAccessToken();
        if ($currentToken instanceof \Laravel\Sanctum\PersonalAccessToken && $currentToken->exists) {
            $currentToken->forceFill(['fcm_token' => $fcmToken])->save();
        }

        if ($fcmToken !== null && $fcmToken !== '') {
            $user->update(['fcm_token' => $fcmToken]);
        } else {
            // Jika perangkat saat ini menghapus token FCM, fallback ke token perangkat lain yang masih aktif (jika ada)
            $fallbackToken = $user->tokens()
                ->whereNotNull('fcm_token')
                ->where('fcm_token', '!=', '')
                ->latest('id')
                ->value('fcm_token');
            $user->update(['fcm_token' => $fallbackToken]);
        }

        return response()->json([
            'success' => true,
            'message' => 'FCM token berhasil diperbarui.',
            'data' => [
                'fcm_token' => $fcmToken,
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
            $this->syncUserFcmToken($user);
        }

        return response()->json([
            'success' => true,
            'message' => 'Berhasil keluar',
        ], 200);
    }

    /**
     * Permintaan kode verifikasi OTP ke email.
     */
    public function requestOtp(Request $request)
    {
        if (is_string($request->input('email'))) {
            $request->merge([
                'email' => strtolower(trim($request->input('email'))),
            ]);
        }

        $validator = Validator::make($request->all(), [
            'email' => ['required', 'string', 'email'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $email = strtolower(trim((string) $request->email));
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Email tidak terdaftar.',
                'errors' => [
                    'email' => ['Email tidak terdaftar.'],
                ],
            ], 404);
        }

        if ($user->role === 'admin') {
            return response()->json([
                'success' => false,
                'message' => 'Akun admin hanya dapat masuk melalui web dashboard.',
            ], 403);
        }

        $isCommissionOverdueLock = $this->isCommissionOverdueLocked($user);

        if (! $user->is_active && ! $isCommissionOverdueLock) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda dinonaktifkan. Silakan hubungi admin.',
            ], 403);
        }

        // Rate limit: 1 permintaan per 60 detik per email (normalisasi huruf kecil)
        $rateKey = 'otp_rate_' . $email;
        if (Cache::has($rateKey)) {
            return response()->json([
                'success' => false,
                'message' => 'Mohon tunggu 1 menit sebelum meminta kode verifikasi baru.',
            ], 429);
        }

        // Generate 6 digit angka acak secara kriptografis (CSPRNG)
        $code = sprintf('%06d', random_int(100000, 999999));

        // Simpan di Cache selama 5 menit
        Cache::put('otp_' . $email, [
            'code' => $code,
            'attempts' => 0,
        ], now()->addMinutes(5));

        Cache::put($rateKey, true, now()->addSeconds(60));

        // Catat di log server (selalu tercatat di storage/logs/laravel.log untuk kemudahan demo)
        Log::info("MOGOKIN OTP Code for [{$user->email}]: {$code} (berlaku 5 menit)");

        // Kirim email HTML professional via antrean background (produksi) atau sinkron (testing/sync)
        try {
            if (config('queue.default', 'sync') !== 'sync') {
                SendOtpMailJob::dispatch($code, $user->name, $user->email, 'login', 5);
            } else {
                Mail::to($user->email)->send(new OtpVerificationMail($code, $user->name, $user->email, 'login'));
            }
        } catch (\Throwable $e) {
            Log::error("Gagal mengirim email OTP untuk [{$user->email}]: " . $e->getMessage());

            if (config('mail.default') === 'smtp') {
                Cache::forget('otp_' . $email);
                Cache::forget($rateKey);

                return response()->json([
                    'success' => false,
                    'message' => 'Gagal mengirim kode OTP ke email. Silakan coba lagi beberapa saat atau masuk dengan kata sandi.',
                ], 503);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Kode verifikasi telah dikirim ke email Anda',
            'data' => [
                'role' => $user->role,
            ],
        ], 200);
    }

    /**
     * Verifikasi kode OTP dan langsung terbitkan token sesi (login).
     */
    public function verifyOtp(Request $request)
    {
        if (is_string($request->input('email'))) {
            $request->merge([
                'email' => strtolower(trim($request->input('email'))),
            ]);
        }

        if (! $request->has('code') && $request->has('otp_code')) {
            $request->merge(['code' => $request->input('otp_code')]);
        }

        $validator = Validator::make($request->all(), [
            'email' => ['required', 'string', 'email'],
            'code' => ['required', 'string'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'code.required' => 'Kode verifikasi OTP wajib diisi.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $email = strtolower(trim((string) $request->email));
        $cacheKey = 'otp_' . $email;
        $cached = Cache::get($cacheKey);

        if (! $cached) {
            return response()->json([
                'success' => false,
                'message' => 'Kode OTP salah atau sudah kadaluarsa.',
            ], 401);
        }

        // Cek apakah kode cocok
        if ((string) $cached['code'] !== trim((string) $request->code)) {
            $cached['attempts']++;
            if ($cached['attempts'] >= 5) {
                Cache::forget($cacheKey);
            } else {
                Cache::put($cacheKey, $cached, now()->addMinutes(5));
            }

            return response()->json([
                'success' => false,
                'message' => 'Kode OTP salah atau sudah kadaluarsa.',
            ], 401);
        }

        // Hapus kode OTP yang berhasil digunakan
        Cache::forget($cacheKey);

        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Pengguna tidak ditemukan.',
            ], 404);
        }

        if ($user->role === 'admin') {
            return response()->json([
                'success' => false,
                'message' => 'Akun admin hanya dapat masuk melalui web dashboard.',
            ], 403);
        }

        $isCommissionOverdueLock = $this->isCommissionOverdueLocked($user);

        if (! $user->is_active && ! $isCommissionOverdueLock) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda dinonaktifkan. Silakan hubungi admin.',
            ], 403);
        }

        $token = $this->issueMultiDeviceToken($user, $request->input('device_name'));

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
                    'latitude' => $user->latitude,
                    'longitude' => $user->longitude,
                    'is_active' => (bool) $user->is_active,
                    'suspend_reason' => $user->suspend_reason,
                    'is_commission_overdue_locked' => $isCommissionOverdueLock,
                    'qris_image' => $user->qris_image ?: null,
                ],
                'token' => $token,
            ],
        ], 200);
    }

    /**
     * Permintaan kode OTP reset sandi via email.
     * POST /api/auth/forgot-password
     */
    public function forgotPassword(Request $request)
    {
        if (is_string($request->input('email'))) {
            $request->merge([
                'email' => strtolower(trim($request->input('email'))),
            ]);
        }

        $validator = Validator::make($request->all(), [
            'email' => ['required', 'string', 'email'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validasi gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $email = strtolower(trim((string) $request->email));

        // Rate limit: maksimal 3 permintaan OTP per email per 15 menit
        $rateKey = 'forgot_password_rate:' . $email;
        if (RateLimiter::tooManyAttempts($rateKey, 3)) {
            return response()->json([
                'message' => 'Terlalu banyak permintaan OTP. Silakan coba lagi dalam 15 menit.',
                'errors' => [
                    'email' => ['Terlalu banyak permintaan OTP. Silakan coba lagi dalam 15 menit.'],
                ],
            ], 429);
        }

        RateLimiter::hit($rateKey, 15 * 60);

        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        // 200 selalu, walau email tidak terdaftar atau milik admin (jangan kirim OTP untuk admin)
        if (! $user || $user->role === 'admin') {
            return response()->json([
                'message' => 'Jika email terdaftar, kode dikirim.',
            ], 200);
        }

        // Generate 6 digit angka acak secara kriptografis (CSPRNG)
        $code = sprintf('%06d', random_int(100000, 999999));

        // Reset penghitung percobaan salah saat OTP baru diterbitkan
        RateLimiter::clear('reset_password_attempts:' . $email);

        // Simpan OTP dengan purpose reset_password di database dengan email huruf kecil
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $email],
            [
                'token' => $code,
                'purpose' => 'reset_password',
                'created_at' => now(),
            ]
        );

        // Catat di log server (infrastruktur yang sama dengan requestOtp)
        Log::info("MOGOKIN Reset Password OTP Code for [{$user->email}]: {$code} (berlaku 10 menit)");

        // Kirim email HTML via antrean background (produksi) atau sinkron (testing/sync)
        try {
            if (config('queue.default', 'sync') !== 'sync') {
                SendOtpMailJob::dispatch($code, $user->name, $user->email, 'password_reset', 10);
            } else {
                Mail::send(new OtpVerificationMail(
                    $code,
                    $user->name,
                    $user->email,
                    'password_reset',
                    10
                ));
            }
        } catch (\Throwable $e) {
            Log::error("Gagal mengirim email OTP reset password untuk [{$user->email}]: " . $e->getMessage());

            if (config('mail.default') === 'smtp') {
                DB::table('password_reset_tokens')
                    ->where('email', $email)
                    ->where('purpose', 'reset_password')
                    ->delete();
                RateLimiter::clear($rateKey);

                return response()->json([
                    'success' => false,
                    'message' => 'Gagal mengirim kode OTP reset sandi ke email. Silakan coba lagi beberapa saat.',
                ], 503);
            }
        }

        return response()->json([
            'message' => 'Jika email terdaftar, kode dikirim.',
            'data' => [
                'role' => $user->role,
            ],
        ], 200);
    }

    /**
     * Reset sandi pengguna menggunakan kode OTP.
     * POST /api/auth/reset-password
     */
    public function resetPassword(Request $request)
    {
        if (! $request->has('otp') && $request->has('code')) {
            $request->merge(['otp' => $request->input('code')]);
        }

        $validator = Validator::make($request->all(), [
            'email' => ['required', 'string', 'email'],
            'otp' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'password_confirmation' => ['required', 'string'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'otp.required' => 'Kode OTP wajib diisi.',
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
            'password_confirmation.required' => 'Konfirmasi kata sandi wajib diisi.',
        ]);

        if ($validator->fails()) {
            $errors = $validator->errors()->toArray();

            if ($request->has('password_confirmation') && $request->password !== $request->password_confirmation) {
                $errors['password_confirmation'] = ['Konfirmasi kata sandi tidak cocok.'];
            }

            return response()->json([
                'message' => 'Validasi gagal.',
                'errors' => $errors,
            ], 422);
        }

        $email = strtolower(trim((string) $request->email));

        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $user || $user->role === 'admin') {
            return response()->json([
                'message' => 'Pengguna tidak ditemukan atau kode OTP tidak valid.',
                'errors' => [
                    'email' => ['Pengguna tidak ditemukan atau kode OTP tidak valid.'],
                ],
            ], 422);
        }

        // Batasi maksimal 5 percobaan OTP salah per email (anti brute-force 6 digit)
        $attemptKey = 'reset_password_attempts:' . $email;
        if (RateLimiter::tooManyAttempts($attemptKey, 5)) {
            return response()->json([
                'message' => 'Terlalu banyak percobaan OTP salah. Silakan minta kode OTP baru.',
                'errors' => [
                    'otp' => ['Terlalu banyak percobaan OTP salah. Silakan minta kode OTP baru.'],
                ],
            ], 429);
        }

        // Cari OTP khusus reset_password
        $resetRecord = DB::table('password_reset_tokens')
            ->where('email', $email)
            ->where('purpose', 'reset_password')
            ->first();

        if (! $resetRecord) {
            RateLimiter::hit($attemptKey, 10 * 60);

            return response()->json([
                'message' => 'Kode OTP salah atau sudah kadaluarsa.',
                'errors' => [
                    'otp' => ['Kode OTP salah atau sudah kadaluarsa.'],
                ],
            ], 422);
        }

        // Cek kecocokan kode OTP
        if (! hash_equals((string) $resetRecord->token, trim((string) $request->otp))) {
            RateLimiter::hit($attemptKey, 10 * 60);
            if (RateLimiter::attempts($attemptKey) >= 5) {
                DB::table('password_reset_tokens')
                    ->where('email', $email)
                    ->where('purpose', 'reset_password')
                    ->delete();
            }

            return response()->json([
                'message' => 'Kode OTP salah atau sudah kadaluarsa.',
                'errors' => [
                    'otp' => ['Kode OTP salah atau sudah kadaluarsa.'],
                ],
            ], 422);
        }

        // Cek masa berlaku OTP (10 menit)
        if (Carbon::parse($resetRecord->created_at)->addMinutes(10)->isPast()) {
            DB::table('password_reset_tokens')
                ->where('email', $email)
                ->where('purpose', 'reset_password')
                ->delete();

            return response()->json([
                'message' => 'Kode OTP salah atau sudah kadaluarsa.',
                'errors' => [
                    'otp' => ['Kode OTP salah atau sudah kadaluarsa.'],
                ],
            ], 422);
        }

        // Update password baru dengan hash
        $user->update([
            'password' => Hash::make($request->password),
        ]);

        // Cabut token Sanctum lama agar user login ulang secara bersih
        $user->tokens()->delete();

        // Hanguskan OTP setelah berhasil dipakai (sekali pakai) & bersihkan rate limiter percobaan
        DB::table('password_reset_tokens')
            ->where('email', $email)
            ->where('purpose', 'reset_password')
            ->delete();
        RateLimiter::clear($attemptKey);

        return response()->json([
            'message' => 'Sandi berhasil diubah.',
            'data' => [
                'role' => $user->role,
            ],
        ], 200);
    }
}
