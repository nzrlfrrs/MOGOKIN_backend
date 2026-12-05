<?php

namespace App\Services;

use App\Models\AppSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CallFeePricingService
{
    public const CACHE_KEY = 'mogokin_call_fee_pricing';

    public const KEY_BASE_FEE = 'call_fee_base_fee';
    public const KEY_BASE_DISTANCE_KM = 'call_fee_base_distance_km';
    public const KEY_PER_KM_RATE = 'call_fee_per_km_rate';

    public const DEFAULT_BASE_FEE = 10000;
    public const DEFAULT_BASE_DISTANCE_KM = 2.0;
    public const DEFAULT_PER_KM_RATE = 2500;

    public static function getConfig(): array
    {
        try {
            return Cache::remember(self::CACHE_KEY, now()->addMinutes(10), function () {
                return self::loadConfigFromDatabase();
            });
        } catch (\Throwable $e) {
            return self::defaultConfig();
        }
    }

    public static function defaultConfig(): array
    {
        return [
            'base_fee' => (float) self::DEFAULT_BASE_FEE,
            'base_distance_km' => (float) self::DEFAULT_BASE_DISTANCE_KM,
            'per_km_rate' => (float) self::DEFAULT_PER_KM_RATE,
            'is_flat_24h' => true,
        ];
    }

    private static function loadConfigFromDatabase(): array
    {
        $defaults = self::defaultConfig();

        try {
            if (! Schema::hasTable('app_settings')) {
                return $defaults;
            }

            $rows = AppSetting::whereIn('key', [
                self::KEY_BASE_FEE,
                self::KEY_BASE_DISTANCE_KM,
                self::KEY_PER_KM_RATE,
            ])->pluck('value', 'key');

            return [
                'base_fee' => isset($rows[self::KEY_BASE_FEE])
                    ? max(0.0, (float) $rows[self::KEY_BASE_FEE])
                    : $defaults['base_fee'],
                'base_distance_km' => isset($rows[self::KEY_BASE_DISTANCE_KM])
                    ? max(0.5, (float) $rows[self::KEY_BASE_DISTANCE_KM])
                    : $defaults['base_distance_km'],
                'per_km_rate' => isset($rows[self::KEY_PER_KM_RATE])
                    ? max(0.0, (float) $rows[self::KEY_PER_KM_RATE])
                    : $defaults['per_km_rate'],
                'is_flat_24h' => true,
            ];
        } catch (\Throwable $e) {
            return $defaults;
        }
    }

    public static function updateConfig(array $data, ?int $adminId = null): array
    {
        $baseFee = round(max(0.0, (float) ($data['base_fee'] ?? self::DEFAULT_BASE_FEE)), 0);
        $baseDistanceKm = round(max(0.5, (float) ($data['base_distance_km'] ?? self::DEFAULT_BASE_DISTANCE_KM)), 1);
        $perKmRate = round(max(0.0, (float) ($data['per_km_rate'] ?? self::DEFAULT_PER_KM_RATE)), 0);

        DB::transaction(function () use ($baseFee, $baseDistanceKm, $perKmRate, $adminId) {
            $pairs = [
                self::KEY_BASE_FEE => (string) (int) $baseFee,
                self::KEY_BASE_DISTANCE_KM => (string) $baseDistanceKm,
                self::KEY_PER_KM_RATE => (string) (int) $perKmRate,
            ];

            foreach ($pairs as $key => $value) {
                AppSetting::updateOrCreate(
                    ['key' => $key],
                    ['value' => $value, 'updated_by' => $adminId]
                );
            }
        });

        Cache::forget(self::CACHE_KEY);

        return self::getConfig();
    }

    public static function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadiusKm = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * (sin($dLng / 2) ** 2);

        $c = 2 * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));

        return round($earthRadiusKm * $c, 2);
    }

    public static function calculateForDistance(float $distanceKm, ?array $config = null): array
    {
        $cfg = $config ?? self::getConfig();
        $cleanDistance = max(0.0, round($distanceKm, 2));
        $baseDistance = (float) ($cfg['base_distance_km'] ?? self::DEFAULT_BASE_DISTANCE_KM);
        $baseFee = (float) ($cfg['base_fee'] ?? self::DEFAULT_BASE_FEE);
        $perKmRate = (float) ($cfg['per_km_rate'] ?? self::DEFAULT_PER_KM_RATE);

        $extraKm = $cleanDistance <= $baseDistance
            ? 0
            : (int) ceil($cleanDistance - $baseDistance);

        $callFee = round($baseFee + ($extraKm * $perKmRate), 2);

        return [
            'distance_km' => $cleanDistance,
            'extra_km' => $extraKm,
            'base_fee' => $baseFee,
            'base_distance_km' => $baseDistance,
            'per_km_rate' => $perKmRate,
            'call_fee' => $callFee,
            'is_flat_24h' => true,
        ];
    }

    public static function calculateFromCoords(
        ?float $lat1,
        ?float $lng1,
        ?float $lat2,
        ?float $lng2,
        ?array $config = null
    ): array {
        $hasCoords = $lat1 !== null && $lng1 !== null && $lat2 !== null && $lng2 !== null
            && ! ($lat1 == 0.0 && $lng1 == 0.0)
            && ! ($lat2 == 0.0 && $lng2 == 0.0);

        $distanceKm = $hasCoords
            ? self::haversineKm($lat1, $lng1, $lat2, $lng2)
            : 0.0;

        return self::calculateForDistance($distanceKm, $config);
    }
}
