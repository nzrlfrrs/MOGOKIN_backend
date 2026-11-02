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
        $limit = min((int) $request->query('limit', 20), 50);

        $mitras = User::query()
            ->where('role', 'mitra')
            ->where('is_active', true)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->whereHas('latestVerification', function ($q) {
                $q->where('verification_status', 'approved');
            })
            ->take($limit)
            ->get();

        $data = $mitras->map(function (User $mitra) {
            $reviewsQuery = Review::whereHas('serviceRequest', function ($q) use ($mitra) {
                $q->where('mitra_id', $mitra->id);
            });
            $ratingCount = (int) $reviewsQuery->count();
            $avgRating = $ratingCount > 0 ? round((float) $reviewsQuery->avg('rating'), 1) : null;

            return [
                'id' => $mitra->id,
                'name' => $mitra->name,
                'workshop_name' => $mitra->workshop_name ?: $mitra->name,
                'workshop_address' => $mitra->workshop_address,
                'latitude' => (float) $mitra->latitude,
                'longitude' => (float) $mitra->longitude,
                'is_online' => (bool) $mitra->is_online,
                'rating' => $avgRating,
                'rating_count' => $ratingCount,
                'services' => $mitra->description ?: null,
                'verification_status' => 'approved',
            ];
        })->values();

        return response()->json([
            'success' => true,
            'message' => 'Daftar bengkel mitra terverifikasi',
            'data' => $data,
        ], 200);
    }
}
