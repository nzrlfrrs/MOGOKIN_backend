<?php

namespace App\Services;

use App\Models\MitraCommissionInvoice;
use App\Models\Payment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class CommissionBillingService
{
    public const GRACE_PERIOD_DAY = 5;

    public static function paymentDestination(): array
    {
        return [
            'bank_name' => 'Bank BRI',
            'account_number' => '0029-01-004512-30-9',
            'account_holder' => 'PT MOGOKIN NUSANTARA (PBL POLINES)',
            'qris_note' => 'Transfer tepat sesuai nominal fee 10%, lalu unggah foto bukti setor agar akun tetap aktif.',
        ];
    }

    public function generateForMonth(?string $periodMonth = null): int
    {
        $target = $periodMonth
            ? Carbon::createFromFormat('Y-m', $periodMonth)->startOfMonth()
            : now()->subMonthNoOverflow()->startOfMonth();

        $periodKey = $target->format('Y-m');
        $start = $target->copy()->startOfMonth();
        $end = $target->copy()->endOfMonth();
        $dueDate = $target->copy()->addMonthNoOverflow()->day(self::GRACE_PERIOD_DAY)->startOfDay();

        $rows = Payment::query()
            ->join('service_requests', 'service_requests.id', '=', 'payments.service_request_id')
            ->where('payments.payment_status', 'paid')
            ->whereNotNull('service_requests.mitra_id')
            ->whereBetween(DB::raw('COALESCE(payments.paid_at, payments.created_at)'), [$start, $end])
            ->groupBy('service_requests.mitra_id')
            ->select([
                'service_requests.mitra_id as mitra_id',
                DB::raw('COUNT(payments.id) as total_orders'),
                DB::raw('SUM(payments.amount) as total_revenue'),
                DB::raw('SUM(payments.platform_fee) as commission_amount'),
            ])
            ->get();

        $count = 0;

        foreach ($rows as $row) {
            $commissionAmount = round((float) $row->commission_amount, 2);
            if ($commissionAmount <= 0) {
                continue;
            }

            $existing = MitraCommissionInvoice::where('mitra_id', $row->mitra_id)
                ->where('period_month', $periodKey)
                ->first();

            if ($existing && in_array($existing->status, [
                MitraCommissionInvoice::STATUS_PAID,
                MitraCommissionInvoice::STATUS_PENDING_REVIEW,
            ], true)) {
                continue;
            }

            $status = $existing?->status ?? MitraCommissionInvoice::STATUS_UNPAID;

            MitraCommissionInvoice::updateOrCreate(
                [
                    'mitra_id' => (int) $row->mitra_id,
                    'period_month' => $periodKey,
                ],
                [
                    'total_orders' => (int) $row->total_orders,
                    'total_revenue' => round((float) $row->total_revenue, 2),
                    'commission_amount' => $commissionAmount,
                    'due_date' => $dueDate->toDateString(),
                    'status' => $status,
                ]
            );

            $count++;
        }

        return $count;
    }

    public function enforceOverdue(?Carbon $asOf = null): int
    {
        $today = ($asOf ?? now())->toDateString();

        $overdueInvoices = MitraCommissionInvoice::with('mitra')
            ->where('status', MitraCommissionInvoice::STATUS_UNPAID)
            ->whereDate('due_date', '<', $today)
            ->get();

        $affected = 0;

        DB::transaction(function () use ($overdueInvoices, &$affected) {
            foreach ($overdueInvoices as $invoice) {
                $invoice->update([
                    'status' => MitraCommissionInvoice::STATUS_OVERDUE,
                ]);

                if ($invoice->mitra && $invoice->mitra->role === 'mitra') {
                    $invoice->mitra->update([
                        'is_active' => false,
                        'is_online' => false,
                        'suspend_reason' => MitraCommissionInvoice::OVERDUE_SUSPEND_REASON,
                        'suspended_by' => 'Sistem Otomatis',
                        'suspended_at' => now(),
                    ]);
                }

                $affected++;
            }
        });

        return $affected;
    }

    public function approvePayment(MitraCommissionInvoice $invoice, int $adminId): MitraCommissionInvoice
    {
        DB::transaction(function () use ($invoice, $adminId) {
            $invoice->update([
                'status' => MitraCommissionInvoice::STATUS_PAID,
                'verified_by' => $adminId,
                'paid_at' => now(),
                'rejection_note' => null,
            ]);

            $mitra = $invoice->mitra;
            if (! $mitra) {
                return;
            }

            $stillOverdue = MitraCommissionInvoice::where('mitra_id', $mitra->id)
                ->where('status', MitraCommissionInvoice::STATUS_OVERDUE)
                ->exists();

            if (! $stillOverdue && $mitra->suspend_reason === MitraCommissionInvoice::OVERDUE_SUSPEND_REASON) {
                $mitra->update([
                    'is_active' => true,
                    'suspend_reason' => null,
                    'suspended_by' => null,
                    'suspended_at' => null,
                ]);
            }
        });

        return $invoice->fresh(['mitra', 'verifier']);
    }

    public function rejectPayment(MitraCommissionInvoice $invoice, string $reason): MitraCommissionInvoice
    {
        $isPastDue = $invoice->due_date && $invoice->due_date->lt(now()->startOfDay());

        $invoice->update([
            'status' => $isPastDue
                ? MitraCommissionInvoice::STATUS_OVERDUE
                : MitraCommissionInvoice::STATUS_UNPAID,
            'rejection_note' => trim($reason),
        ]);

        if ($isPastDue && $invoice->mitra && $invoice->mitra->role === 'mitra') {
            $invoice->mitra->update([
                'is_active' => false,
                'is_online' => false,
                'suspend_reason' => MitraCommissionInvoice::OVERDUE_SUSPEND_REASON,
                'suspended_by' => 'Sistem Otomatis',
                'suspended_at' => now(),
            ]);
        }

        return $invoice->fresh(['mitra']);
    }

    public static function hasOverdueInvoice(User $user): bool
    {
        return MitraCommissionInvoice::where('mitra_id', $user->id)
            ->where('status', MitraCommissionInvoice::STATUS_OVERDUE)
            ->exists();
    }
}
