<?php

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StorePaymentRequest extends FormRequest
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
            'payment_method' => 'required|in:cash,tunai,qris,transfer_bank',
            'payment_proof' => 'required_if:payment_method,qris,transfer_bank|nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
        ];
    }

    /**
     * Pesan validasi dalam bahasa Indonesia.
     */
    public function messages(): array
    {
        return [
            'payment_method.required' => 'Metode pembayaran wajib dipilih.',
            'payment_method.in' => 'Metode pembayaran yang dipilih tidak valid. Pilihan: cash, qris, transfer_bank.',
            'payment_proof.required_if' => 'Bukti pembayaran wajib diunggah untuk metode QRIS atau Transfer Bank.',
            'payment_proof.image' => 'Bukti pembayaran harus berupa berkas gambar yang valid.',
            'payment_proof.mimes' => 'Format bukti pembayaran harus jpg, jpeg, png, atau webp.',
            'payment_proof.max' => 'Ukuran foto bukti pembayaran maksimal 5 MB.',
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
