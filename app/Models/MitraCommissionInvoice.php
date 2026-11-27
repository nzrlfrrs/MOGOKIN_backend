<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MitraCommissionInvoice extends Model
{
    public const STATUS_UNPAID = 'unpaid';
    public const STATUS_PENDING_REVIEW = 'pending_review';
    public const STATUS_PAID = 'paid';
    public const STATUS_OVERDUE = 'overdue';

    public const OVERDUE_SUSPEND_REASON = 'Tunggakan komisi bulanan';

    public const STATUS_LABELS = [
        self::STATUS_UNPAID => 'Belum Dibayar',
        self::STATUS_PENDING_REVIEW => 'Menunggu Verifikasi',
        self::STATUS_PAID => 'Lunas',
        self::STATUS_OVERDUE => 'Menunggak',
    ];

    protected $fillable = [
        'mitra_id',
        'period_month',
        'total_orders',
        'total_revenue',
        'commission_amount',
        'due_date',
        'status',
        'payment_proof',
        'proof_uploaded_at',
        'verified_by',
        'paid_at',
        'rejection_note',
    ];

    protected function casts(): array
    {
        return [
            'total_orders' => 'integer',
            'total_revenue' => 'decimal:2',
            'commission_amount' => 'decimal:2',
            'due_date' => 'date',
            'proof_uploaded_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function mitra(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mitra_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function periodLabel(): string
    {
        $months = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        try {
            $date = Carbon::createFromFormat('!Y-m', $this->period_month, 'Asia/Jakarta')->startOfMonth();
            return ($months[$date->month] ?? $date->format('M')) . ' ' . $date->year;
        } catch (\Throwable) {
            return $this->period_month;
        }
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'period_month' => $this->period_month,
            'period_label' => $this->periodLabel(),
            'total_orders' => (int) $this->total_orders,
            'total_revenue' => (float) $this->total_revenue,
            'commission_amount' => (float) $this->commission_amount,
            'due_date' => $this->due_date?->format('Y-m-d'),
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'has_payment_proof' => ! empty($this->payment_proof),
            'proof_uploaded_at' => $this->proof_uploaded_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'rejection_note' => $this->rejection_note,
        ];
    }
}
