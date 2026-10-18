<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Verification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class MitraDocumentController extends Controller
{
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

        $validator = Validator::make($request->all(), [
            'type' => ['required', 'string', 'in:id_card,business_permit,workshop_photo,mechanic_certificate'],
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'id_card_number' => ['nullable', 'string', 'max:50'],
        ], [
            'type.required' => 'Jenis dokumen wajib diisi.',
            'type.in' => 'Jenis dokumen harus salah satu dari: id_card, business_permit, workshop_photo, mechanic_certificate.',
            'file.required' => 'Berkas dokumen wajib diunggah.',
            'file.file' => 'Berkas yang diunggah harus berupa file.',
            'file.mimes' => 'Format berkas harus berupa jpg, jpeg, png, atau webp.',
            'file.max' => 'Ukuran berkas maksimal 5 MB.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi berkas gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $type = $request->type;
        $file = $request->file('file');
        $fileName = "{$type}_{$user->id}_" . time() . '.' . $file->getClientOriginalExtension();
        $path = $file->storeAs('verifications', $fileName, 'local');

        $column = match ($type) {
            'id_card' => 'id_card_photo',
            'workshop_photo' => 'workshop_photo',
            'business_permit' => 'business_permit',
            'mechanic_certificate' => 'mechanic_certificate',
        };

        $verification = Verification::firstOrNew(['user_id' => $user->id]);

        if (! $verification->exists) {
            $verification->id_card_number = $request->input('id_card_number', 'KTP-' . $user->id . '-' . time());
            $verification->id_card_photo = $column === 'id_card_photo' ? $path : 'pending';
            $verification->workshop_photo = $column === 'workshop_photo' ? $path : 'pending';
            $verification->verification_status = 'pending';
        }

        $verification->$column = $path;

        // Jika sebelumnya ditolak, kembalikan ke status pending saat dokumen baru diunggah
        if ($verification->verification_status === 'rejected') {
            $verification->verification_status = 'pending';
            $verification->rejection_reason = null;
        }

        $verification->save();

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
}
