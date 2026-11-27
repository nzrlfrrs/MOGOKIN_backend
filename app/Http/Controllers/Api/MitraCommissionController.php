<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MitraCommissionInvoice;
use App\Services\CommissionBillingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class MitraCommissionController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'mitra') {
            return response()->json([
                'success' => false,
                'message' => 'Hanya akun mitra yang dapat mengakses tagihan komisi.',
            ], 403);
        }

        $invoices = MitraCommissionInvoice::where('mitra_id', $user->id)
            ->orderByDesc('period_month')
            ->orderByDesc('id')
            ->get();

        $todayWib = \Carbon\Carbon::today('Asia/Jakarta');
        $overdueCount = $invoices->filter(function (MitraCommissionInvoice $inv) use ($todayWib) {
            if ($inv->status === MitraCommissionInvoice::STATUS_OVERDUE) {
                return true;
            }

            return in_array($inv->status, [
                MitraCommissionInvoice::STATUS_UNPAID,
                MitraCommissionInvoice::STATUS_PENDING_REVIEW,
            ], true) && $inv->due_date !== null && $inv->due_date->lt($todayWib);
        })->count();
        $totalUnpaidAmount = (float) $invoices
            ->whereIn('status', [
                MitraCommissionInvoice::STATUS_UNPAID,
                MitraCommissionInvoice::STATUS_OVERDUE,
                MitraCommissionInvoice::STATUS_PENDING_REVIEW,
            ])
            ->sum('commission_amount');

        $currentInvoice = $invoices->firstWhere('status', MitraCommissionInvoice::STATUS_OVERDUE)
            ?? $invoices->firstWhere('status', MitraCommissionInvoice::STATUS_UNPAID)
            ?? $invoices->firstWhere('status', MitraCommissionInvoice::STATUS_PENDING_REVIEW)
            ?? $invoices->first();

        return response()->json([
            'success' => true,
            'message' => 'Daftar tagihan komisi bulanan mitra.',
            'data' => [
                'is_overdue_locked' => $overdueCount > 0,
                'overdue_count' => $overdueCount,
                'total_unpaid_amount' => round($totalUnpaidAmount, 2),
                'payment_destination' => CommissionBillingService::paymentDestination(),
                'current_invoice' => $currentInvoice?->toApiArray(),
                'invoices' => $invoices->map(fn (MitraCommissionInvoice $inv) => $inv->toApiArray())->values()->all(),
            ],
        ]);
    }

    public function uploadProof(Request $request, int $id)
    {
        $user = $request->user();

        if ($user->role !== 'mitra') {
            return response()->json([
                'success' => false,
                'message' => 'Hanya akun mitra yang dapat mengunggah bukti setor komisi.',
            ], 403);
        }

        $invoice = MitraCommissionInvoice::where('id', $id)
            ->where('mitra_id', $user->id)
            ->first();

        if (! $invoice) {
            return response()->json([
                'success' => false,
                'message' => 'Tagihan komisi tidak ditemukan.',
            ], 404);
        }

        if ($invoice->status === MitraCommissionInvoice::STATUS_PAID) {
            return response()->json([
                'success' => false,
                'message' => 'Tagihan komisi ini sudah berstatus lunas.',
            ], 422);
        }

        $validator = Validator::make($request->all(), [
            'proof' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'proof.required' => 'Foto bukti transfer wajib diunggah.',
            'proof.file' => 'Bukti transfer harus berupa file gambar.',
            'proof.mimes' => 'Format bukti transfer harus jpg, jpeg, png, atau webp.',
            'proof.max' => 'Ukuran file bukti transfer maksimal 5 MB.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi bukti transfer gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $file = $request->file('proof');
        $fileName = "commission_{$invoice->id}_{$user->id}_" . time() . '.' . $file->getClientOriginalExtension();
        $path = $file->storeAs('commission_proofs', $fileName, 'local');

        $invoice->update([
            'payment_proof' => $path,
            'proof_uploaded_at' => now(),
            'status' => MitraCommissionInvoice::STATUS_PENDING_REVIEW,
            'rejection_note' => null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Bukti setor berhasil diunggah dan sedang menunggu verifikasi admin.',
            'data' => $invoice->fresh()->toApiArray(),
        ]);
    }
}
