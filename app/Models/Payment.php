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
}

