<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class VehicleController extends Controller
{
    /**
     * Regex format plat nomor kendaraan bermotor Indonesia:
     * Contoh valid: B 1234 ABC, H 4821 TGH, AB 12 C, DK 9999 ZZ
     */
    public const PLATE_REGEX = '/^[a-zA-Z]{1,2}\s?[0-9]{1,4}\s?[a-zA-Z]{1,3}$/';

    /**
     * Tampilkan daftar kendaraan milik pengguna yang sedang login.
     */
    public function index(Request $request)
    {
        $vehicles = $request->user()->vehicles()->latest()->get();

        return response()->json([
            'success' => true,
            'message' => 'Daftar kendaraan berhasil dimuat.',
            'data' => $vehicles,
        ], 200);
    }

    /**
     * Tambah kendaraan baru milik pengguna.
     */
    public function store(Request $request)
    {
        // Standarisasi plat: hilangkan spasi ganda & ubah ke huruf kapital
        if ($request->has('plate')) {
            $normalizedPlate = strtoupper(preg_replace('/\s+/', ' ', trim($request->plate)));
            $request->merge(['plate' => $normalizedPlate]);
        }

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:100'],
            'plate' => [
                'required',
                'string',
                'max:20',
                'regex:' . self::PLATE_REGEX,
                'unique:vehicles,plate',
            ],
            'color' => ['nullable', 'string', 'max:50'],
            'photo' => $this->photoValidationRules($request),
            'is_primary' => ['nullable', 'boolean'],
        ], array_merge([
            'name.required' => 'Nama/tipe kendaraan wajib diisi.',
            'plate.required' => 'Nomor plat kendaraan wajib diisi.',
            'plate.unique' => 'Nomor plat kendaraan ini sudah terdaftar di sistem.',
            'plate.regex' => 'Format plat nomor tidak valid (Contoh format Indonesia: H 4821 TGH, B 1234 ABC).',
        ], $this->photoValidationMessages()));

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi kendaraan gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $photoPath = null;
        if ($request->hasFile('photo')) {
            $photoPath = $this->storeUploadedVehiclePhoto($request);
        } elseif (is_string($request->photo)) {
            $photoPath = $request->photo;
        }

        // Jika kendaraan ini diset sebagai primary, reset primary kendaraan lainnya
        if ($request->boolean('is_primary')) {
            $request->user()->vehicles()->update(['is_primary' => false]);
        } else {
            // Jika ini kendaraan pertama user, jadikan otomatis primary
            if ($request->user()->vehicles()->count() === 0) {
                $request->merge(['is_primary' => true]);
            }
        }

        $vehicle = $request->user()->vehicles()->create([
            'name' => $request->name,
            'plate' => $request->plate,
            'color' => $request->color,
            'photo' => $photoPath,
            'is_primary' => $request->boolean('is_primary', false),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Kendaraan berhasil ditambahkan.',
            'data' => $vehicle,
        ], 201);
    }

    /**
     * Tampilkan detail kendaraan tertentu.
     */
    public function show(Request $request, $id)
    {
        $vehicle = $request->user()->vehicles()->findOrFail($id);

        return response()->json([
            'success' => true,
            'message' => 'Detail kendaraan berhasil dimuat.',
            'data' => $vehicle,
        ], 200);
    }

    /**
     * Perbarui data kendaraan.
     */
    public function update(Request $request, $id)
    {
        $vehicle = $request->user()->vehicles()->findOrFail($id);

        if ($request->has('plate')) {
            $normalizedPlate = strtoupper(preg_replace('/\s+/', ' ', trim($request->plate)));
            $request->merge(['plate' => $normalizedPlate]);
        }

        $validator = Validator::make($request->all(), [
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'plate' => [
                'sometimes',
                'required',
                'string',
                'max:20',
                'regex:' . self::PLATE_REGEX,
                Rule::unique('vehicles', 'plate')->ignore($vehicle->id),
            ],
            'color' => ['nullable', 'string', 'max:50'],
            'photo' => $this->photoValidationRules($request),
            'is_primary' => ['nullable', 'boolean'],
        ], array_merge([
            'name.required' => 'Nama/tipe kendaraan wajib diisi.',
            'plate.required' => 'Nomor plat kendaraan wajib diisi.',
            'plate.unique' => 'Nomor plat kendaraan ini sudah digunakan kendaraan lain.',
            'plate.regex' => 'Format plat nomor tidak valid (Contoh format Indonesia: H 4821 TGH, B 1234 ABC).',
        ], $this->photoValidationMessages()));

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi kendaraan gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($request->hasFile('photo')) {
            // Hapus file lama jika ada di storage publik
            if ($vehicle->photo && Storage::disk('public')->exists($vehicle->photo)) {
                Storage::disk('public')->delete($vehicle->photo);
            }
            $vehicle->photo = $this->storeUploadedVehiclePhoto($request);
        } elseif ($request->filled('photo') && is_string($request->photo)) {
            $vehicle->photo = $request->photo;
        }

        if ($request->has('name')) {
            $vehicle->name = $request->name;
        }
        if ($request->has('plate')) {
            $vehicle->plate = $request->plate;
        }
        if ($request->has('color')) {
            $vehicle->color = $request->color;
        }
        if ($request->has('is_primary')) {
            if ($request->boolean('is_primary')) {
                $request->user()->vehicles()->where('id', '!=', $vehicle->id)->update(['is_primary' => false]);
            }
            $vehicle->is_primary = $request->boolean('is_primary');
        }

        $vehicle->save();

        return response()->json([
            'success' => true,
            'message' => 'Data kendaraan berhasil diperbarui.',
            'data' => $vehicle,
        ], 200);
    }

    /**
     * Hapus data kendaraan.
     */
    public function destroy(Request $request, $id)
    {
        $vehicle = $request->user()->vehicles()->findOrFail($id);

        if ($vehicle->photo && Storage::disk('public')->exists($vehicle->photo)) {
            Storage::disk('public')->delete($vehicle->photo);
        }

        $vehicle->delete();

        return response()->json([
            'success' => true,
            'message' => 'Kendaraan berhasil dihapus.',
        ], 200);
    }

    /**
     * Aturan validasi field photo (file gambar valid atau path string).
     */
    private function photoValidationRules(Request $request): array
    {
        return $request->hasFile('photo')
            ? ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']
            : ['nullable', 'string', 'max:255'];
    }

    /**
     * Pesan error validasi foto kendaraan.
     */
    private function photoValidationMessages(): array
    {
        return [
            'photo.image' => 'Foto kendaraan harus berupa gambar valid.',
            'photo.mimes' => 'Format foto kendaraan harus jpg, jpeg, png, atau webp.',
            'photo.max' => 'Ukuran foto kendaraan maksimal 5 MB.',
        ];
    }

    /**
     * Simpan file foto kendaraan dengan ekstensi aman berbasis MIME type.
     */
    private function storeUploadedVehiclePhoto(Request $request): string
    {
        $file = $request->file('photo');
        $extension = $file->extension() ?: 'jpg';
        $fileName = "vehicle_{$request->user()->id}_" . time() . '_' . bin2hex(random_bytes(4)) . '.' . $extension;

        return $file->storeAs('vehicles', $fileName, 'public');
    }
}
