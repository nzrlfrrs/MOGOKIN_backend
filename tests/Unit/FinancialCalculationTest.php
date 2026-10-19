<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class FinancialCalculationTest extends TestCase
{
    /**
     * Uji pembagian hasil 10% fee platform dan 90% hak mitra.
     */
    public function test_platform_fee_is_exactly_ten_percent_of_total_amount(): void
    {
        $totalAmount = 40000.00;
        $expectedPlatformFee = round($totalAmount * 0.10, 2);
        $expectedMitraEarnings = round($totalAmount - $expectedPlatformFee, 2);

        $this->assertEquals(4000.00, $expectedPlatformFee);
        $this->assertEquals(36000.00, $expectedMitraEarnings);
        $this->assertEquals($totalAmount, $expectedPlatformFee + $expectedMitraEarnings);
    }

    /**
     * Uji kalkulasi bagi hasil untuk nominal pecahan ganjil.
     */
    public function test_financial_split_precision_with_odd_amounts(): void
    {
        $totalAmount = 87550.00;
        $platformFee = round($totalAmount * 0.10, 2);
        $mitraEarnings = round($totalAmount - $platformFee, 2);

        $this->assertEquals(8755.00, $platformFee);
        $this->assertEquals(78795.00, $mitraEarnings);
        $this->assertEquals($totalAmount, $platformFee + $mitraEarnings);
    }
}
