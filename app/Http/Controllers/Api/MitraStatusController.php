<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CommissionBillingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class MitraStatusController extends Controller
{
    /**
     * Perbarui status siaga online/offline dan koordinat GPS mitra.
     */
    public function updateStatus(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'mitra') {
            return response()->json([
                'success' => false,
                'message' => 'Hanya akun mitra yang dapat memperbarui status siaga.',
            ], 403);
        }

        if (filter_var($request->input('is_online'), FILTER_VALIDATE_BOOLEAN) === true) {
            $verification = $user->latestVerification;
            if (! $verification || $verification->verification_status !== 'approved') {
                return response()->json([
                    'success' => false,
                    'message' => 'Akun bengkel Anda belum terverifikasi (approved) sehingga belum dapat mengaktifkan mode Online.',
                    'code' => 'mitra_unverified',
                ], 403);
            }
        }

        $validator = Validator::make($request->all(), [
            'is_online' => ['required', 'boolean'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ], [
            'is_online.required' => 'Status siaga (is_online) wajib diisi.',
            'is_online.boolean' => 'Status siaga harus bernilai boolean (true/false).',
            'latitude.numeric' => 'Latitude harus berupa angka koordinat.',
            'latitude.between' => 'Latitude harus berada dalam rentang -90 hingga 90.',
            'longitude.numeric' => 'Longitude harus berupa angka koordinat.',
            'longitude.between' => 'Longitude harus berada dalam rentang -180 hingga 180.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($request->boolean('is_online') && CommissionBillingService::hasOverdueInvoice($user)) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda terkunci karena memiliki tagihan komisi bulanan yang melewati jatuh tempo. Lunasi tagihan terlebih dahulu untuk kembali Online.',
                'code' => 'commission_overdue',
            ], 403);
        }

        $updateData = [
            'is_online' => $request->boolean('is_online'),
        ];

        if ($request->filled('latitude') && $request->filled('longitude')) {
            $updateData['latitude'] = $request->input('latitude');
            $updateData['longitude'] = $request->input('longitude');
        }

        $user->update($updateData);

        return response()->json([
            'success' => true,
            'message' => 'Status siaga mitra berhasil diperbarui.',
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'workshop_name' => $user->workshop_name,
                'is_online' => (bool) $user->is_online,
                'latitude' => $user->latitude !== null ? (float) $user->latitude : null,
                'longitude' => $user->longitude !== null ? (float) $user->longitude : null,
                'updated_at' => $user->updated_at->toIso8601String(),
            ],
        ], 200);
    }

    /**
     * Perbarui koordinat GPS realtime mitra tanpa mengubah status is_online.
     */
    public function updateLocation(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'mitra') {
            return response()->json([
                'success' => false,
                'message' => 'Hanya akun mitra yang dapat memperbarui lokasi realtime.',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ], [
            'latitude.required' => 'Latitude wajib diisi.',
            'latitude.numeric' => 'Latitude harus berupa angka koordinat.',
            'latitude.between' => 'Latitude harus berada dalam rentang -90 hingga 90.',
            'longitude.required' => 'Longitude wajib diisi.',
            'longitude.numeric' => 'Longitude harus berupa angka koordinat.',
            'longitude.between' => 'Longitude harus berada dalam rentang -180 hingga 180.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi koordinat gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user->update([
            'latitude' => (float) $request->input('latitude'),
            'longitude' => (float) $request->input('longitude'),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Lokasi realtime mitra berhasil diperbarui.',
            'data' => [
                'id' => $user->id,
                'is_online' => (bool) $user->is_online,
                'latitude' => (float) $user->latitude,
                'longitude' => (float) $user->longitude,
                'updated_at' => $user->updated_at->toIso8601String(),
            ],
        ], 200);
    }
}
