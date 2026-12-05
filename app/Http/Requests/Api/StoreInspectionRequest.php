<?php

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreInspectionRequest extends FormRequest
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
            'diagnosis' => 'required|string|max:500',
            'inspection_photo' => 'nullable|file|image|mimes:jpg,jpeg,png,webp|max:5120',
            'inspection_photos' => 'nullable|array|max:4',
            'inspection_photos.*' => 'file|image|mimes:jpg,jpeg,png,webp|max:5120',
            'call_fee' => 'nullable|numeric|min:0',
            'service_items' => 'required|array|min:1',
            'service_items.*.item_name' => 'required|string|max:100',
            'service_items.*.item_price' => 'required|numeric|min:0',
            'service_items.*.quantity' => 'required|integer|min:1',
        ];
    }

    /**
     * Pesan validasi kustom dalam Bahasa Indonesia.
     */
    public function messages(): array
    {
        return [
            'diagnosis.required' => 'Hasil diagnosis kendala wajib diisi.',
            'diagnosis.max' => 'Diagnosis maksimal 500 karakter.',
            'inspection_photo.image' => 'Foto inspeksi harus berupa berkas gambar.',
            'inspection_photo.mimes' => 'Format foto inspeksi harus berupa jpg, jpeg, png, atau webp.',
            'inspection_photo.max' => 'Ukuran foto inspeksi maksimal 5MB.',
            'inspection_photos.array' => 'Daftar foto inspeksi harus berupa array berkas.',
            'inspection_photos.max' => 'Foto diagnosa/inspeksi maksimal 4 foto.',
            'inspection_photos.*.image' => 'Setiap foto inspeksi harus berupa berkas gambar.',
            'inspection_photos.*.mimes' => 'Format setiap foto inspeksi harus berupa jpg, jpeg, png, atau webp.',
            'inspection_photos.*.max' => 'Ukuran setiap foto inspeksi maksimal 5MB.',
            'call_fee.required' => 'Biaya panggilan wajib diisi.',
            'call_fee.numeric' => 'Biaya panggilan harus berupa angka.',
            'call_fee.min' => 'Biaya panggilan tidak boleh bernilai negatif.',
            'service_items.required' => 'Rincian item servis atau suku cadang wajib disertakan.',
            'service_items.array' => 'Format rincian item servis harus berupa daftar/array.',
            'service_items.min' => 'Minimal harus ada 1 item servis atau jasa perbaikan.',
            'service_items.*.item_name.required' => 'Nama item servis wajib diisi.',
            'service_items.*.item_price.required' => 'Harga item servis wajib diisi.',
            'service_items.*.item_price.numeric' => 'Harga item servis harus berupa angka.',
            'service_items.*.quantity.required' => 'Jumlah (kuantitas) item servis wajib diisi.',
            'service_items.*.quantity.integer' => 'Jumlah item servis harus berupa bilangan bulat.',
            'service_items.*.quantity.min' => 'Jumlah item servis minimal 1.',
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
