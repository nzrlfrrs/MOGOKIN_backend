<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class MitraProfileController extends Controller
{
    /**
     * PUT /api/mitra/bank-account
     * Simpan / perbarui rekening pencairan saldo mitra.
     */
    public function updateBankAccount(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'mitra') {
            return response()->json([
                'success' => false,
                'message' => 'Hanya mitra yang dapat mengatur rekening pencairan.',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'bank_name' => ['required', 'string', 'max:50'],
            'bank_account_number' => ['required', 'string', 'regex:/^[0-9]{8,20}$/'],
            'bank_account_holder' => ['required', 'string', 'max:100'],
        ], [
            'bank_name.required' => 'Nama bank wajib diisi.',
            'bank_name.string' => 'Nama bank harus berupa teks.',
            'bank_name.max' => 'Nama bank maksimal 50 karakter.',
            'bank_account_number.required' => 'Nomor rekening wajib diisi.',
            'bank_account_number.regex' => 'Nomor rekening harus berupa 8 hingga 20 digit angka.',
            'bank_account_holder.required' => 'Nama pemilik rekening wajib diisi.',
            'bank_account_holder.string' => 'Nama pemilik rekening harus berupa teks.',
            'bank_account_holder.max' => 'Nama pemilik rekening maksimal 100 karakter.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user->update([
            'bank_name' => $request->input('bank_name'),
            'bank_account_number' => $request->input('bank_account_number'),
            'bank_account_holder' => $request->input('bank_account_holder'),
        ]);

        $fresh = $user->fresh();

        return response()->json([
            'success' => true,
            'message' => 'Rekening pencairan berhasil disimpan.',
            'data' => [
                'bank_name' => $fresh->bank_name,
                'bank_account_number' => $fresh->bank_account_number,
                'bank_account_holder' => $fresh->bank_account_holder,
            ],
        ], 200);
    }

    /**
     * PUT /api/mitra/operating-hours
     * Perbarui jadwal jam operasional mingguan dan layanan 24 jam darurat.
     */
    public function updateOperatingHours(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'mitra') {
            return response()->json([
                'success' => false,
                'message' => 'Hanya mitra yang dapat mengatur jam operasional.',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'operational_hours' => ['required', 'array'],
            'emergency_24h' => ['required', 'boolean'],
        ], [
            'operational_hours.required' => 'Jadwal jam operasional wajib diisi.',
            'operational_hours.array' => 'Format jam operasional harus berupa objek jadwal.',
            'emergency_24h.required' => 'Status layanan darurat 24 jam wajib diisi.',
            'emergency_24h.boolean' => 'Status layanan darurat 24 jam harus bernilai true atau false.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $validDays = ['senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu', 'minggu'];
        $hours = $request->input('operational_hours', []);
        $dayErrors = [];

        foreach ($validDays as $day) {
            if (!isset($hours[$day]) || !is_array($hours[$day])) {
                $dayErrors["operational_hours.{$day}"] = ["Jadwal untuk hari {$day} wajib disediakan."];
                continue;
            }

            $dayData = $hours[$day];

            if (!array_key_exists('is_open', $dayData) || !is_bool($dayData['is_open'])) {
                $dayErrors["operational_hours.{$day}.is_open"] = ["Status buka (is_open) hari {$day} harus bernilai boolean."];
                continue;
            }

            if ($dayData['is_open']) {
                $openValid = !empty($dayData['open'])
                    && is_string($dayData['open'])
                    && preg_match('/^(?:2[0-3]|[01][0-9]):[0-5][0-9]$/', $dayData['open']);
                $closeValid = !empty($dayData['close'])
                    && is_string($dayData['close'])
                    && preg_match('/^(?:2[0-3]|[01][0-9]):[0-5][0-9]$/', $dayData['close']);

                if (!$openValid) {
                    $dayErrors["operational_hours.{$day}.open"] = ["Jam buka hari {$day} harus berformat JJ:MM (contoh: 08:00)."];
                }
                if (!$closeValid) {
                    $dayErrors["operational_hours.{$day}.close"] = ["Jam tutup hari {$day} harus berformat JJ:MM (contoh: 17:00)."];
                }
                if ($openValid && $closeValid && strcmp($dayData['close'], $dayData['open']) <= 0) {
                    $dayErrors["operational_hours.{$day}.close"] = ["Jam tutup hari {$day} harus lebih besar dari jam buka."];
                }
            }
        }

        if (!empty($dayErrors)) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors' => $dayErrors,
            ], 422);
        }

        $user->update([
            'operational_hours' => $hours,
            'emergency_24h' => $request->boolean('emergency_24h'),
        ]);

        $fresh = $user->fresh();

        return response()->json([
            'success' => true,
            'message' => 'Jam operasional berhasil diperbarui.',
            'data' => [
                'operational_hours' => $fresh->operational_hours,
                'emergency_24h' => (bool) $fresh->emergency_24h,
            ],
        ], 200);
    }
}
