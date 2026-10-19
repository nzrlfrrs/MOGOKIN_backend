<?php

namespace Tests\Unit;

use App\Models\Payment;
use App\Services\FinancialService;
use PHPUnit\Framework\TestCase;

class FinancialCalculationTest extends TestCase
{
    /**
     * Uji pemanggilan kode produksi FinancialService::calculatePlatformFee dan calculateMitraEarnings.
     */
    public function test_financial_service_calculates_split_accurately(): void
    {
        $amount = 40000.00;

        $fee = FinancialService::calculatePlatformFee($amount);
        $mitra = FinancialService::calculateMitraEarnings($amount, $fee);

        $this->assertSame(4000.00, $fee);
        $this->assertSame(36000.00, $mitra);
        $this->assertSame($amount, $fee + $mitra);
    }

    /**
     * Uji FinancialService::splitPayment untuk nominal pecahan ganjil.
     */
    public function test_financial_service_split_payment_with_odd_amounts(): void
    {
        $amount = 87550.00;

        $split = FinancialService::splitPayment($amount);

        $this->assertSame(87550.00, $split['amount']);
        $this->assertSame(8755.00, $split['platform_fee']);
        $this->assertSame(78795.00, $split['mitra_earnings']);
        $this->assertSame($amount, $split['platform_fee'] + $split['mitra_earnings']);
    }

    /**
     * Uji FinancialService::isAnomaly mendeteksi selisih pembagian hasil secara akurat.
     */
    public function test_financial_service_detects_anomaly(): void
    {
        $amount = 100000.00;

        // Kondisi normal (10% fee = 10rb, 90% mitra = 90rb) -> bukan anomali
        $this->assertFalse(FinancialService::isAnomaly($amount, 10000.00, 90000.00));

        // Fee platform sengaja dibuat menyimpang (misal 5rb) -> terdeteksi anomali
        $this->assertTrue(FinancialService::isAnomaly($amount, 5000.00, 95000.00));

        // Hak mitra menyimpang (misal 80rb bukannya 90rb) -> terdeteksi anomali
        $this->assertTrue(FinancialService::isAnomaly($amount, 10000.00, 80000.00));
    }

    /**
     * Uji integrasi method isAnomaly pada Model Payment terhadap kode produksi FinancialService.
     */
    public function test_payment_model_evaluates_anomaly_via_financial_service(): void
    {
        $payment = new Payment([
            'amount' => 280000.00,
            'platform_fee' => 28000.00,
            'mitra_earnings' => 252000.00,
        ]);

        $this->assertFalse($payment->isAnomaly());

        // Ubah fee menjadi tidak sesuai
        $payment->platform_fee = 10000.00;
        $this->assertTrue($payment->isAnomaly());
    }
}
