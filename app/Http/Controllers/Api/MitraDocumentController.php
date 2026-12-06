<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Verification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class MitraDocumentController extends Controller
{
    private const DOCUMENT_COLUMNS = [
        'id_card' => 'id_card_photo',
        'workshop_photo' => 'workshop_photo',
        'business_permit' => 'business_permit',
        'mechanic_certificate' => 'mechanic_certificate',
    ];

    /**
     * GET /api/mitra/documents
     * Ambil status verifikasi & daftar berkas legalitas milik mitra yang sedang login.
     */
    public function index(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'mitra') {
            return response()->json([
                'success' => false,
                'message' => 'Hanya akun mitra yang dapat mengakses berkas verifikasi.',
            ], 403);
        }

        $verification = Verification::where('user_id', $user->id)
            ->latest('id')
            ->first();

        $documents = [];
        foreach (self::DOCUMENT_COLUMNS as $type => $column) {
            $storedPath = $verification?->$column;
            $hasFile = is_string($storedPath) && trim($storedPath) !== '';
            $documents[$type] = [
                'uploaded' => $hasFile,
                'filename' => $hasFile ? basename($storedPath) : null,
                'preview_url' => $hasFile ? "/api/mitra/documents/{$type}" : null,
            ];
        }

        return response()->json([
            'success' => true,
            'message' => 'Data dokumen legalitas bengkel berhasil dimuat.',
            'data' => [
                'verification_status' => $verification?->verification_status,
                'rejection_reason' => $verification?->rejection_reason,
                'verified_at' => $verification?->verified_at?->toIso8601String(),
                'id_card_number' => $verification?->id_card_number,
                'documents' => $documents,
            ],
        ], 200);
    }

    /**
     * GET /api/mitra/documents/{type}
     * Preview berkas legalitas milik mitra sendiri (owner-only).
     */
    public function show(Request $request, string $type)
    {
        $user = $request->user();

        if ($user->role !== 'mitra') {
            return response()->json([
                'success' => false,
                'message' => 'Hanya akun mitra yang dapat mengakses berkas verifikasi.',
            ], 403);
        }

        if (! array_key_exists($type, self::DOCUMENT_COLUMNS)) {
            return response()->json([
                'success' => false,
                'message' => 'Jenis dokumen tidak valid.',
                'errors' => [
                    'type' => ['Jenis dokumen harus salah satu dari: id_card, workshop_photo, business_permit, mechanic_certificate.'],
                ],
            ], 422);
        }

        $verification = Verification::where('user_id', $user->id)
            ->latest('id')
            ->first();

        $column = self::DOCUMENT_COLUMNS[$type];
        $storedPath = $verification?->$column;

        if (! is_string($storedPath) || trim($storedPath) === '' || str_contains($storedPath, '..')) {
            return response()->json([
                'success' => false,
                'message' => 'Dokumen belum diunggah.',
            ], 404);
        }

        $cleanPath = ltrim($storedPath, '/');

        if (Storage::disk('local')->exists($cleanPath)) {
            return Storage::disk('local')->response($cleanPath);
        }

        if (Storage::disk('public')->exists($cleanPath)) {
            return Storage::disk('public')->response($cleanPath);
        }

        return response()->json([
            'success' => false,
            'message' => 'Berkas dokumen tidak ditemukan.',
        ], 404);
    }

    /**
     * Unggah berkas legalitas mitra (KTP, NIB, Foto Bengkel, Sertifikat).
     */
    public function upload(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'mitra') {
            return response()->json([
                'success' => false,
                'message' => 'Hanya akun mitra yang dapat mengunggah berkas verifikasi.',
            ], 403);
        }

        $existingVerification = Verification::where('user_id', $user->id)
            ->latest('id')
            ->first();

        if ($existingVerification && $existingVerification->verification_status === 'approved') {
            return response()->json([
                'success' => false,
                'message' => 'Dokumen legalitas bengkel Anda sudah terverifikasi (approved) dan tidak dapat diubah langsung. Hubungi admin bila perlu pembaruan data.',
            ], 422);
        }

        $validator = Validator::make($request->all(), [
            'type' => ['required', 'string', 'in:id_card,business_permit,workshop_photo,mechanic_certificate'],
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'id_card_number' => [
                $request->type === 'id_card' ? 'required' : 'nullable',
                'digits:16',
                Rule::unique('verifications', 'id_card_number')->ignore($existingVerification?->id),
            ],
        ], [
            'type.required' => 'Jenis dokumen wajib diisi.',
            'type.in' => 'Jenis dokumen harus salah satu dari: id_card, business_permit, workshop_photo, mechanic_certificate.',
            'file.required' => 'Berkas dokumen wajib diunggah.',
            'file.file' => 'Berkas yang diunggah harus berupa file.',
            'file.mimes' => 'Format berkas harus berupa jpg, jpeg, png, atau webp.',
            'file.max' => 'Ukuran berkas maksimal 5 MB.',
            'id_card_number.required' => 'Nomor KTP (NIK) 16 digit wajib diisi saat mengunggah KTP.',
            'id_card_number.digits' => 'Nomor KTP (NIK) harus terdiri dari 16 digit angka.',
            'id_card_number.unique' => 'Nomor KTP (NIK) ini sudah terdaftar pada sistem.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi berkas gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $type = $request->type;

        // Jika data verifikasi belum ada sama sekali dan bukan unggah KTP, minta KTP/NIK terlebih dahulu
        if (! $existingVerification && $type !== 'id_card' && ! $request->filled('id_card_number')) {
            return response()->json([
                'success' => false,
                'message' => 'Harap unggah KTP Pemilik terlebih dahulu atau sertakan nomor NIK 16 digit.',
                'errors' => [
                    'id_card_number' => ['Nomor KTP (NIK) 16 digit wajib diisi untuk inisialisasi berkas.'],
                ],
            ], 422);
        }

        $file = $request->file('file');
        $extension = strtolower($file->extension() ?: $file->getClientOriginalExtension() ?: 'jpg');
        $fileName = "{$type}_{$user->id}_" . time() . '_' . bin2hex(random_bytes(4)) . ".{$extension}";
        $path = $file->storeAs('verifications', $fileName, 'local');

        $column = self::DOCUMENT_COLUMNS[$type];

        $verification = $existingVerification ?? new Verification(['user_id' => $user->id]);
        $oldPath = $existingVerification?->$column;

        if (! $verification->exists) {
            $verification->id_card_number = $request->input('id_card_number');
            $verification->id_card_photo = $column === 'id_card_photo' ? $path : null;
            $verification->workshop_photo = $column === 'workshop_photo' ? $path : null;
            $verification->verification_status = 'pending';
        } else {
            if ($request->filled('id_card_number')) {
                $verification->id_card_number = $request->input('id_card_number');
            }
        }

        $verification->$column = $path;

        if ($verification->verification_status === 'rejected') {
            $verification->verification_status = 'pending';
            $verification->rejection_reason = null;
            $verification->verified_at = null;
            $verification->created_at = now();
        }

        try {
            $verification->save();
        } catch (\Throwable $e) {
            $this->deleteManagedVerificationFile($path);
            throw $e;
        }

        if ($oldPath && $oldPath !== $path) {
            $this->deleteManagedVerificationFile($oldPath);
        }

        return response()->json([
            'success' => true,
            'message' => 'Dokumen berhasil diunggah.',
            'data' => [
                'type' => $type,
                'path' => $path,
                'verification_status' => $verification->verification_status,
            ],
        ], 200);
    }

    private function deleteManagedVerificationFile(?string $path): void
    {
        if (! is_string($path) || ! str_starts_with($path, 'verifications/')) {
            return;
        }

        if (Storage::disk('local')->exists($path)) {
            Storage::disk('local')->delete($path);
        }

        if (Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }
}
