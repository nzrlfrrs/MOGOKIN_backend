<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MitraCommissionInvoice;
use App\Models\Review;
use App\Models\User;
use App\Services\CallFeePricingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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

        $todayWib = now('Asia/Jakarta')->toDateString();

        $query = User::query()
            ->where('role', 'mitra')
            ->where('is_active', true)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->whereHas('latestVerification', function ($q) {
                $q->where('verification_status', 'approved');
            })
            ->whereNotExists(function ($sub) use ($todayWib) {
                $sub->select(DB::raw(1))
                    ->from('mitra_commission_invoices')
                    ->whereColumn('mitra_commission_invoices.mitra_id', 'users.id')
                    ->where(function ($w) use ($todayWib) {
                        $w->where('status', MitraCommissionInvoice::STATUS_OVERDUE)
                            ->orWhere(function ($pastDue) use ($todayWib) {
                                $pastDue->whereIn('status', [
                                    MitraCommissionInvoice::STATUS_UNPAID,
                                    MitraCommissionInvoice::STATUS_PENDING_REVIEW,
                                ])->whereDate('due_date', '<', $todayWib);
                            });
                    });
            });

        if ($online) {
            $query->where('is_online', true);
        }

        $mitras = $query->get();

        $mitraIds = $mitras->pluck('id')->all();
        $reviewStatsByMitra = empty($mitraIds)
            ? collect()
            : Review::query()
                ->join('service_requests', 'reviews.service_request_id', '=', 'service_requests.id')
                ->whereIn('service_requests.mitra_id', $mitraIds)
                ->groupBy('service_requests.mitra_id')
                ->selectRaw('service_requests.mitra_id as mitra_id, COUNT(*) as rating_count, AVG(reviews.rating) as avg_rating')
                ->get()
                ->keyBy('mitra_id');

        $pricingConfig = CallFeePricingService::getConfig();

        $data = $mitras->map(function (User $mitra) use ($lat, $lng, $reviewStatsByMitra, $pricingConfig) {
            $stats = $reviewStatsByMitra->get($mitra->id);
            $ratingCount = $stats ? (int) $stats->rating_count : 0;
            $avgRating = $ratingCount > 0 ? round((float) $stats->avg_rating, 1) : null;

            // Hitung jarak Haversine bila koordinat user dikirim.
            $distanceKm = null;
            if ($lat !== null && $lng !== null) {
                $distanceKm = CallFeePricingService::haversineKm(
                    (float) $lat,
                    (float) $lng,
                    (float) $mitra->latitude,
                    (float) $mitra->longitude
                );
            }

            $estimatedCallFee = $distanceKm !== null
                ? CallFeePricingService::calculateForDistance($distanceKm, $pricingConfig)['call_fee']
                : $pricingConfig['base_fee'];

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
                'operational_hours'   => $mitra->operational_hours ?: null,
                'emergency_24h'       => (bool) $mitra->emergency_24h,
                'has_qris'            => trim((string) ($mitra->qris_image ?? '')) !== '',
                'has_bank_account'    => trim((string) ($mitra->bank_account_number ?? '')) !== '',
                'distance_km'         => $distanceKm,
                'estimated_call_fee'  => (float) $estimatedCallFee,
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
            'pricing' => $pricingConfig,
            'data' => $data,
        ], 200);
    }
}
