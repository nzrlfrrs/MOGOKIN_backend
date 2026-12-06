<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use HasFactory;

    protected $fillable = [
        'service_request_id',
        'payment_method',
        'payment_status',
        'payment_proof',
        'amount',
        'platform_fee',
        'mitra_earnings',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'platform_fee' => 'decimal:2',
            'mitra_earnings' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * Hitung otomatis platform_fee dan mitra_earnings saat record payment dibuat.
     */
    protected static function booted(): void
    {
        static::creating(function (Payment $payment) {
            if ($payment->amount > 0) {
                if ($payment->platform_fee === null) {
                    $payment->platform_fee = \App\Services\FinancialService::calculatePlatformFee((float) $payment->amount);
                }
                if ($payment->mitra_earnings === null) {
                    $payment->mitra_earnings = \App\Services\FinancialService::calculateMitraEarnings((float) $payment->amount, (float) $payment->platform_fee);
                }
            }
        });
    }

    public function serviceRequest()
    {
        return $this->belongsTo(ServiceRequest::class);
    }

    /**
     * Cek apakah transaksi mengalami anomali pembagian hasil via FinancialService.
     */
    public function isAnomaly(): bool
    {
        return \App\Services\FinancialService::isAnomaly(
            (float) $this->amount,
            (float) $this->platform_fee,
            (float) $this->mitra_earnings
        );
    }

    /**
     * Format kode metode pembayaran database menjadi label ramah pengguna.
     */
    public static function methodLabel(?string $method): string
    {
        $normalized = strtolower(trim((string) $method));

        return match ($normalized) {
            '', 'tunai', 'cash' => 'Tunai',
            'qris' => 'QRIS',
            'transfer_bank', 'transfer bank' => 'Transfer Bank',
            default => ucwords(str_replace('_', ' ', $normalized)),
        };
    }

    /**
     * Rapikan catatan log lama yang masih memuat kode metode pembayaran mentah.
     */
    public static function sanitizeNotes(?string $notes): ?string
    {
        if ($notes === null) {
            return null;
        }

        return str_replace(
            ['TRANSFER_BANK', 'transfer_bank', 'via CASH', 'via cash', 'via TUNAI'],
            ['Transfer Bank', 'Transfer Bank', 'via Tunai', 'via Tunai', 'via Tunai'],
            $notes
        );
    }
}

