<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Models\User;
use Illuminate\Http\Request;

class MitraPublicController extends Controller
{
    /**
     * GET /api/mitra
     *
     * Daftar bengkel mitra yang sudah terverifikasi dan punya koordinat,
     * dibuka tanpa login supaya layar "pilih bengkel" di HP tidak lagi
     * memakai daftar statis.
     */
    public function index(Request $request)
    {
        $limit  = min((int) $request->query('limit', 20), 50);
        $lat    = $request->query('lat')  ? (float) $request->query('lat')  : null;
        $lng    = $request->query('lng')  ? (float) $request->query('lng')  : null;
        $sort   = $request->query('sort', 'default'); // 'distance' | 'rating' | 'default'
        $online = $request->boolean('online_only', false);

        $query = User::query()
            ->where('role', 'mitra')
            ->where('is_active', true)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->whereHas('latestVerification', function ($q) {
                $q->where('verification_status', 'approved');
            });

        if ($online) {
            $query->where('is_online', true);
        }

        $mitras = $query->get();

        $data = $mitras->map(function (User $mitra) use ($lat, $lng) {
            $reviewsQuery = Review::whereHas('serviceRequest', function ($q) use ($mitra) {
                $q->where('mitra_id', $mitra->id);
            });
            $ratingCount = (int) $reviewsQuery->count();
            $avgRating = $ratingCount > 0 ? round((float) $reviewsQuery->avg('rating'), 1) : null;

            // Hitung jarak Haversine bila koordinat user dikirim.
            $distanceKm = null;
            if ($lat !== null && $lng !== null) {
                $R   = 6371;
                $dLat = deg2rad($mitra->latitude - $lat);
                $dLng = deg2rad($mitra->longitude - $lng);
                $a   = sin($dLat / 2) ** 2
                     + cos(deg2rad($lat)) * cos(deg2rad($mitra->latitude))
                     * sin($dLng / 2) ** 2;
                $distanceKm = round($R * 2 * atan2(sqrt($a), sqrt(1 - $a)), 2);
            }

            return [
                'id'                  => $mitra->id,
                'name'                => $mitra->name,
                'workshop_name'       => $mitra->workshop_name ?: $mitra->name,
                'workshop_address'    => $mitra->workshop_address,
                'latitude'            => (float) $mitra->latitude,
                'longitude'           => (float) $mitra->longitude,
                'is_online'           => (bool) $mitra->is_online,
                'rating'              => $avgRating,
                'rating_count'        => $ratingCount,
                'services'            => $mitra->description ?: null,
                'verification_status' => 'approved',
                'profile_photo'       => $mitra->profile_photo ?: null,
                'distance_km'         => $distanceKm,
            ];
        })->values();

        // Sort setelah map supaya distance_km sudah tersedia.
        if ($sort === 'distance' && $lat !== null && $lng !== null) {
            $data = $data->sortBy('distance_km')->values();
        } elseif ($sort === 'rating') {
            $data = $data->sortByDesc('rating')->values();
        }

        $data = $data->take($limit)->values();

        return response()->json([
            'success' => true,
            'message' => 'Daftar bengkel mitra terverifikasi',
            'data' => $data,
        ], 200);
    }
}
