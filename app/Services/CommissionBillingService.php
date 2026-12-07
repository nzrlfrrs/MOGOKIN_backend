<?php

namespace App\Services;

use App\Models\MitraCommissionInvoice;
use App\Models\Payment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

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
            ? Carbon::createFromFormat('!Y-m', $periodMonth, 'Asia/Jakarta')->startOfMonth()
            : now('Asia/Jakarta')->subMonthNoOverflow()->startOfMonth();

        $periodKey = $target->format('Y-m');
        $start = $target->copy()->startOfMonth()->utc();
        $end = $target->copy()->endOfMonth()->utc();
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
            $isNewlyCreated = $existing === null;

            $invoice = MitraCommissionInvoice::updateOrCreate(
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

            if ($isNewlyCreated) {
                try {
                    $invoice->loadMissing('mitra');
                    if ($invoice->mitra) {
                        $formatted = number_format((float) $invoice->commission_amount, 0, ',', '.');
                        app(FcmService::class)->sendToUser(
                            $invoice->mitra,
                            'Tagihan Komisi 10% Terbit',
                            "Tagihan komisi periode {$invoice->periodLabel()} sebesar Rp {$formatted} telah terbit. Jatuh tempo {$dueDate->format('d M Y')}.",
                            [
                                'type' => 'commission_created',
                                'invoice_id' => (string) $invoice->id,
                                'period_month' => (string) $invoice->period_month,
                                'period_label' => (string) $invoice->periodLabel(),
                                'commission_amount' => (string) $invoice->commission_amount,
                                'amount_formatted' => "Rp {$formatted}",
                                'channel_id' => FcmService::CHANNEL_GENERAL,
                            ]
                        );
                    }
                } catch (\Throwable $e) {
                    Log::warning("Gagal mengirim notifikasi FCM tagihan komisi baru [{$invoice->id}]: ".$e->getMessage());
                }
            }

            $count++;
        }

        return $count;
    }

    public function enforceOverdue(?Carbon $asOf = null): int
    {
        $today = ($asOf ? $asOf->copy()->setTimezone('Asia/Jakarta') : now('Asia/Jakarta'))->toDateString();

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
                    $this->applyOverdueLockToMitra($invoice->mitra);
                }

                $affected++;
            }
        });

        foreach ($overdueInvoices as $invoice) {
            try {
                if ($invoice->mitra) {
                    $formatted = number_format((float) $invoice->commission_amount, 0, ',', '.');
                    app(FcmService::class)->sendToUser(
                        $invoice->mitra,
                        'Tagihan Komisi Jatuh Tempo',
                        "Tagihan komisi periode {$invoice->periodLabel()} melewati jatuh tempo. Akun sementara dibatasi hingga pelunasan diverifikasi.",
                        [
                            'type' => 'commission_overdue',
                            'invoice_id' => (string) $invoice->id,
                            'period_month' => (string) $invoice->period_month,
                            'period_label' => (string) $invoice->periodLabel(),
                            'commission_amount' => (string) $invoice->commission_amount,
                            'amount_formatted' => "Rp {$formatted}",
                            'channel_id' => FcmService::CHANNEL_GENERAL,
                        ]
                    );
                }
            } catch (\Throwable $e) {
                Log::warning("Gagal mengirim notifikasi FCM komisi overdue [{$invoice->id}]: ".$e->getMessage());
            }
        }

        return $affected;
    }

    public function approvePayment(MitraCommissionInvoice $invoice, int $adminId): MitraCommissionInvoice
    {
        $today = now('Asia/Jakarta')->toDateString();

        DB::transaction(function () use ($invoice, $adminId, $today) {
            $invoice->update([
                'status' => MitraCommissionInvoice::STATUS_PAID,
                'verified_by' => $adminId,
                'paid_at' => now(),
                'rejection_note' => null,
            ]);

            $mitra = $invoice->mitra()->lockForUpdate()->first();
            if (! $mitra) {
                return;
            }

            $stillHasUnresolvedOverdue = MitraCommissionInvoice::where('mitra_id', $mitra->id)
                ->where('id', '!=', $invoice->id)
                ->where(function ($query) use ($today) {
                    $query->where('status', MitraCommissionInvoice::STATUS_OVERDUE)
                        ->orWhere(function ($pastDue) use ($today) {
                            $pastDue->whereIn('status', [
                                MitraCommissionInvoice::STATUS_UNPAID,
                                MitraCommissionInvoice::STATUS_PENDING_REVIEW,
                            ])->whereDate('due_date', '<', $today);
                        });
                })
                ->exists();

            if (! $stillHasUnresolvedOverdue && $mitra->suspend_reason === MitraCommissionInvoice::OVERDUE_SUSPEND_REASON) {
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
        $isPastDue = $invoice->due_date && $invoice->due_date->lt(now('Asia/Jakarta')->startOfDay());

        $invoice->update([
            'status' => $isPastDue
                ? MitraCommissionInvoice::STATUS_OVERDUE
                : MitraCommissionInvoice::STATUS_UNPAID,
            'rejection_note' => trim($reason),
        ]);

        if ($isPastDue && $invoice->mitra && $invoice->mitra->role === 'mitra') {
            $this->applyOverdueLockToMitra($invoice->mitra);
        }

        return $invoice->fresh(['mitra']);
    }

    /**
     * Terapkan kunci komisi overdue ke akun mitra tanpa menimpa alasan suspend manual Admin.
     */
    private function applyOverdueLockToMitra(User $mitra): void
    {
        $hasManualAdminSuspend = ! $mitra->is_active
            && $mitra->suspend_reason !== null
            && $mitra->suspend_reason !== MitraCommissionInvoice::OVERDUE_SUSPEND_REASON;

        if ($hasManualAdminSuspend) {
            if ($mitra->is_online) {
                $mitra->update(['is_online' => false]);
            }

            return;
        }

        $mitra->update([
            'is_active' => false,
            'is_online' => false,
            'suspend_reason' => MitraCommissionInvoice::OVERDUE_SUSPEND_REASON,
            'suspended_by' => 'Sistem Otomatis',
            'suspended_at' => now(),
        ]);
    }

    public static function hasOverdueInvoice(User $user): bool
    {
        $today = now('Asia/Jakarta')->toDateString();

        return MitraCommissionInvoice::where('mitra_id', $user->id)
            ->where(function ($query) use ($today) {
                $query->where('status', MitraCommissionInvoice::STATUS_OVERDUE)
                    ->orWhere(function ($pastDue) use ($today) {
                        $pastDue->whereIn('status', [
                            MitraCommissionInvoice::STATUS_UNPAID,
                            MitraCommissionInvoice::STATUS_PENDING_REVIEW,
                        ])->whereDate('due_date', '<', $today);
                    });
            })
            ->exists();
    }
}
