<?php

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class UpdateStatusRequest extends FormRequest
{
    /**
     * Tentukan apakah pengguna berwenang melakukan permintaan ini.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Aturan validasi yang berlaku untuk permintaan ini.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => 'required|in:menuju_lokasi,tiba,inspeksi,menunggu_pembayaran,dibatalkan',
            'notes' => 'nullable|string|max:255',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
        ];
    }

    /**
     * Pesan validasi dalam bahasa Indonesia.
     */
    public function messages(): array
    {
        return [
            'status.required' => 'Status pesanan wajib dipilih.',
            'status.in' => 'Status yang dipilih tidak valid.',
            'notes.string' => 'Catatan harus berupa teks.',
            'notes.max' => 'Catatan status maksimal 255 karakter.',
            'latitude.numeric' => 'Latitude lokasi montir tidak valid.',
            'latitude.between' => 'Latitude lokasi montir harus berada di antara -90 hingga 90.',
            'longitude.numeric' => 'Longitude lokasi montir tidak valid.',
            'longitude.between' => 'Longitude lokasi montir harus berada di antara -180 hingga 180.',
        ];
    }

    /**
     * Format respon jika validasi gagal sesuai standar JSON API MOGOKIN.
     */
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => 'Validasi gagal. Periksa kembali isian formulir.',
            'errors' => $validator->errors(),
        ], 422));
    }
}
