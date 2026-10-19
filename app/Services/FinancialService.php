<?php

namespace App\Services;

class FinancialService
{
    /**
     * Persentase default fee platform (10%).
     */
    public const PLATFORM_FEE_PERCENTAGE = 10.0;

    /**
     * Hitung nilai fee platform (10% dari total tagihan).
     */
    public static function calculatePlatformFee(float $amount, float $percentage = self::PLATFORM_FEE_PERCENTAGE): float
    {
        return round($amount * ($percentage / 100.0), 2);
    }

    /**
     * Hitung pendapatan bersih mitra (90% atau total dikurangi fee platform).
     */
    public static function calculateMitraEarnings(float $amount, ?float $platformFee = null): float
    {
        if ($platformFee === null) {
            $platformFee = self::calculatePlatformFee($amount);
        }

        return round($amount - $platformFee, 2);
    }

    /**
     * Bagi hasil transaksi (split settlement): platform 10% dan mitra 90%.
     *
     * @return array{amount: float, platform_fee: float, mitra_earnings: float}
     */
    public static function splitPayment(float $amount): array
    {
        $platformFee = self::calculatePlatformFee($amount);
        $mitraEarnings = self::calculateMitraEarnings($amount, $platformFee);

        return [
            'amount' => round($amount, 2),
            'platform_fee' => $platformFee,
            'mitra_earnings' => $mitraEarnings,
        ];
    }

    /**
     * Deteksi apakah terjadi anomali/selisih matematis pada pembagian hasil transaksi.
     */
    public static function isAnomaly(float $amount, float $platformFee, float $mitraEarnings, float $tolerance = 0.01): bool
    {
        $expectedFee = self::calculatePlatformFee($amount);
        $expectedMitra = self::calculateMitraEarnings($amount, $platformFee);

        $feeMismatch = abs($platformFee - $expectedFee) > $tolerance;
        $mitraMismatch = abs($mitraEarnings - $expectedMitra) > $tolerance;

        return $feeMismatch || $mitraMismatch;
    }

    /**
     * Dapatkan ekspresi SQL raw dan parameter binding untuk deteksi anomali formula.
     *
     * @return array{sql: string, bindings: array<int, float>}
     */
    public static function getAnomalyRawSql(): array
    {
        $multiplier = self::PLATFORM_FEE_PERCENTAGE / 100.0;

        return [
            'sql' => 'ABS(platform_fee - (amount * ?)) > 0.01 OR ABS(mitra_earnings - (amount - platform_fee)) > 0.01',
            'bindings' => [$multiplier],
        ];
    }
}

