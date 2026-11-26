<?php

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class StoreServiceRequestRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'vehicle_id' => ['required', 'integer', 'exists:vehicles,id'],
            'preferred_mitra_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where(
                    fn ($query) => $query->where('role', 'mitra')->where('is_active', true)
                ),
            ],
            'problem_type' => ['required', 'string', 'in:ban_bocor,aki_mati,mesin_mogok,overheat,lainnya'],
            'problem_description' => ['nullable', 'string', 'max:500'],
            'problem_photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'pickup_address' => ['required', 'string', 'max:255'],
            'pickup_latitude' => ['required', 'numeric', 'between:-90,90'],
            'pickup_longitude' => ['required', 'numeric', 'between:-180,180'],
        ];
    }

    /**
     * Custom validation messages in Indonesian.
     */
    public function messages(): array
    {
        return [
            'vehicle_id.required' => 'Kendaraan wajib dipilih.',
            'vehicle_id.exists' => 'Kendaraan yang dipilih tidak ditemukan di sistem.',
            'preferred_mitra_id.integer' => 'ID bengkel mitra yang dipilih tidak valid.',
            'preferred_mitra_id.exists' => 'Bengkel mitra yang dipilih tidak ditemukan atau sedang tidak aktif.',
            'problem_type.required' => 'Jenis kendala motor wajib dipilih.',
            'problem_type.in' => 'Jenis kendala harus salah satu dari: ban_bocor, aki_mati, mesin_mogok, overheat, atau lainnya.',
            'problem_description.max' => 'Deskripsi kendala maksimal 500 karakter.',
            'problem_photo.image' => 'Foto kendala harus berupa gambar valid.',
            'problem_photo.max' => 'Ukuran foto kendala maksimal 5 MB.',
            'pickup_address.required' => 'Alamat lokasi penjemputan wajib diisi.',
            'pickup_latitude.required' => 'Titik koordinat latitude lokasi penjemputan wajib diisi.',
            'pickup_latitude.between' => 'Titik koordinat latitude harus berada di rentang -90 sampai 90.',
            'pickup_longitude.required' => 'Titik koordinat longitude lokasi penjemputan wajib diisi.',
            'pickup_longitude.between' => 'Titik koordinat longitude harus berada di rentang -180 sampai 180.',
        ];
    }

    /**
     * Handle failed validation to return consistent JSON error response.
     */
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => 'Validasi pembuatan pesanan gagal.',
            'errors' => $validator->errors(),
        ], 422));
    }
}
