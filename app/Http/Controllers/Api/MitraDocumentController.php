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

        $existingVerification = Verification::where('user_id', $user->id)->first();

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
        $fileName = "{$type}_{$user->id}_" . time() . '.' . $file->getClientOriginalExtension();
        $path = $file->storeAs('verifications', $fileName, 'local');

        $column = match ($type) {
            'id_card' => 'id_card_photo',
            'workshop_photo' => 'workshop_photo',
            'business_permit' => 'business_permit',
            'mechanic_certificate' => 'mechanic_certificate',
        };

        $verification = $existingVerification ?? new Verification(['user_id' => $user->id]);

        if (! $verification->exists) {
            $verification->id_card_number = $request->input('id_card_number');
            $verification->id_card_photo = $column === 'id_card_photo' ? $path : 'pending';
            $verification->workshop_photo = $column === 'workshop_photo' ? $path : 'pending';
            $verification->verification_status = 'pending';
        } else {
            if ($request->filled('id_card_number')) {
                $verification->id_card_number = $request->input('id_card_number');
            }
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
