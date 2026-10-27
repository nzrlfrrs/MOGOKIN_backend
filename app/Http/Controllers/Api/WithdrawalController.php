<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Withdrawal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class WithdrawalController extends Controller
{
    /**
     * GET /api/mitra/withdrawals
     * Tampilkan riwayat penarikan saldo mitra, urut terbaru dulu.
     */
    public function index(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'mitra') {
            return response()->json([
                'success' => false,
                'message' => 'Hanya mitra yang dapat mengakses riwayat penarikan saldo.',
            ], 403);
        }

        $withdrawals = Withdrawal::where('user_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($w) {
                return [
                    'id' => $w->id,
                    'amount' => (float) $w->amount,
                    'status' => $w->status,
                    'bank_name' => $w->bank_name,
                    'bank_account_number' => $w->bank_account_number,
                    'bank_account_holder' => $w->bank_account_holder,
                    'note' => $w->note,
                    'processed_at' => $w->processed_at ? $w->processed_at->toIso8601String() : null,
                    'created_at' => $w->created_at->toIso8601String(),
                ];
            });

        return response()->json([
            'success' => true,
            'message' => 'Riwayat penarikan saldo berhasil dimuat.',
            'data' => $withdrawals,
        ], 200);
    }

    /**
     * POST /api/mitra/withdrawals
     * Ajukan penarikan saldo mitra secara aman (atomic transaction dengan lockForUpdate).
     */
    public function store(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'mitra') {
            return response()->json([
                'success' => false,
                'message' => 'Hanya mitra yang dapat mengajukan penarikan saldo.',
            ], 403);
        }

        // 1. Validasi nominal penarikan
        $validator = Validator::make($request->all(), [
            'amount' => ['required', 'numeric', 'min:50000'],
        ], [
            'amount.required' => 'Nominal penarikan saldo wajib diisi.',
            'amount.numeric' => 'Nominal penarikan harus berupa angka.',
            'amount.min' => 'Minimal penarikan saldo adalah Rp 50.000.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        // 2. Cek kelengkapan rekening bank mitra
        if (empty($user->bank_name) || empty($user->bank_account_number) || empty($user->bank_account_holder)) {
            return response()->json([
                'success' => false,
                'message' => 'Anda belum mengatur rekening pencairan. Silakan lengkapi rekening bank terlebih dahulu.',
            ], 422);
        }

        $requestedAmount = (float) $request->input('amount');

        // 3. Eksekusi di dalam DB Transaction dengan Lock
        try {
            $result = DB::transaction(function () use ($user, $requestedAmount) {
                // Kunci baris user pemilik saldo agar proses penarikan dilakukan secara serial & bebas race-condition
                \App\Models\User::where('id', $user->id)->lockForUpdate()->first();

                // Hitung total penarikan aktif yang sudah diajukan mitra
                $totalWithdrawn = (float) Withdrawal::where('user_id', $user->id)
                    ->whereIn('status', ['pending', 'processing', 'paid'])
                    ->sum('amount');

                // Hitung total hak pendapatan mitra dari pesanan yang sudah lunas (paid)
                $totalEarnings = (float) Payment::whereHas('serviceRequest', function ($q) use ($user) {
                    $q->where('mitra_id', $user->id);
                })->where('payment_status', 'paid')->sum('mitra_earnings');

                $availableBalance = $totalEarnings - $totalWithdrawn;

                if ($requestedAmount > $availableBalance) {
                    $formattedBalance = number_format(max(0, $availableBalance), 0, ',', '.');
                    return [
                        'error' => true,
                        'status' => 422,
                        'message' => "Saldo tidak mencukupi. Saldo tersedia saat ini: Rp {$formattedBalance}.",
                    ];
                }

                // Buat baris penarikan baru dengan snapshot rekening saat ini
                $withdrawal = Withdrawal::create([
                    'user_id' => $user->id,
                    'amount' => $requestedAmount,
                    'bank_name' => $user->bank_name,
                    'bank_account_number' => $user->bank_account_number,
                    'bank_account_holder' => $user->bank_account_holder,
                    'status' => 'pending',
                    'note' => null,
                ]);

                $newAvailable = $availableBalance - $requestedAmount;

                return [
                    'error' => false,
                    'withdrawal' => $withdrawal,
                    'available_balance' => $newAvailable,
                ];
            });

            if ($result['error']) {
                return response()->json([
                    'success' => false,
                    'message' => $result['message'],
                ], $result['status']);
            }

            $w = $result['withdrawal'];

            return response()->json([
                'success' => true,
                'message' => 'Permintaan penarikan saldo berhasil diajukan.',
                'data' => [
                    'id' => $w->id,
                    'amount' => (float) $w->amount,
                    'status' => $w->status,
                    'bank_name' => $w->bank_name,
                    'bank_account_number' => $w->bank_account_number,
                    'bank_account_holder' => $w->bank_account_holder,
                    'created_at' => $w->created_at->toIso8601String(),
                    'available_balance' => (float) $result['available_balance'],
                ],
            ], 201);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memproses penarikan saldo: ' . $e->getMessage(),
            ], 500);
        }
    }
}
