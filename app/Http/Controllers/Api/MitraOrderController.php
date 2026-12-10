<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreInspectionRequest;
use App\Http\Requests\Api\UpdateStatusRequest;
use App\Jobs\OptimizeUploadedImageJob;
use App\Models\OrderMessage;
use App\Models\Payment;
use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Services\CallFeePricingService;
use App\Services\CommissionBillingService;
use App\Services\FcmService;
use App\Services\FinancialService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MitraOrderController extends Controller
{
    private function authorizeVerifiedActiveMitra($user)
    {
        if ($user->role !== 'mitra') {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Endpoint ini hanya untuk mitra.',
            ], 403);
        }

        if (! $user->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Akun mitra Anda sedang nonaktif.',
            ], 403);
        }

        $verification = $user->latestVerification;
        if (! $verification || $verification->verification_status !== 'approved') {
            return response()->json([
                'success' => false,
                'message' => 'Akun bengkel Anda belum terverifikasi (approved).',
            ], 403);
        }

        if (CommissionBillingService::hasOverdueInvoice($user)) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda terkunci karena memiliki tagihan komisi bulanan yang melewati jatuh tempo. Lunasi tagihan terlebih dahulu untuk menerima pesanan.',
                'code' => 'commission_overdue',
            ], 403);
        }

        return null;
    }

    /**
     * GET /api/mitra/orders/active
     * Kembalikan status daring terbaru & pesanan aktif yang sedang ditangani mitra
     * untuk sinkronisasi multi-device.
     */
    public function active(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'mitra') {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Endpoint ini hanya untuk mitra.',
            ], 403);
        }

        $activeOrder = ServiceRequest::where('mitra_id', $user->id)
            ->whereHas('activeStatusLog', function ($q) {
                $q->whereIn('status', [
                    'diterima',
                    'menuju_lokasi',
                    'tiba',
                    'inspeksi',
                    'menunggu_pembayaran',
                ]);
            })
            ->with([
                'user:id,name,phone,profile_photo',
                'vehicle',
                'mitra:id,name,phone,workshop_name,workshop_address,latitude,longitude,bank_name,bank_account_number,bank_account_holder,qris_image,profile_photo',
                'serviceItems',
                'activeStatusLog',
                'statusLogs' => fn ($q) => $q->reorder('status_at', 'desc')->orderBy('id', 'desc'),
                'payment',
            ])
            ->latest('id')
            ->first();

        if ($activeOrder !== null) {
            $unreadMessagesCount = OrderMessage::where('service_request_id', $activeOrder->id)
                ->where('sender_id', '!=', $user->id)
                ->whereNull('read_at')
                ->count();
            $activeOrder->setAttribute('unread_messages_count', (int) $unreadMessagesCount);
        }

        return response()->json([
            'success' => true,
            'message' => 'Status dan pesanan aktif mitra berhasil dimuat.',
            'data' => [
                'is_online' => (bool) $user->is_online,
                'active_order' => $activeOrder,
            ],
        ], 200);
    }

    public function nearby(Request $request)
    {
        $user = $request->user();

        if ($denied = $this->authorizeVerifiedActiveMitra($user)) {
            return $denied;
        }

        // Tentukan titik acuan lokasi mitra (query params atau fallback profil bengkel)
        $latitude = $request->query('latitude');
        $longitude = $request->query('longitude');

        if (!$request->filled(['latitude', 'longitude'])) {
            $latitude = $user->latitude;
            $longitude = $user->longitude;
        }

        if (is_null($latitude) || is_null($longitude)) {
            return response()->json([
                'success' => false,
                'message' => 'Koordinat lokasi mitra tidak ditemukan. Harap aktifkan GPS atau perbarui profil bengkel Anda.',
            ], 422);
        }

        $latitude = (float) $latitude;
        $longitude = (float) $longitude;
        $radius = (float) $request->query('radius', 15); // default 15 km

        // Ambil order belum diambil montir yang masih aktif mencari_montir dalam 60 menit terakhir
        $cutoff = now()->subMinutes(60);
        $orders = ServiceRequest::whereNull('mitra_id')
            ->whereHas('activeStatusLog', function ($q) use ($cutoff) {
                $q->where('status', 'mencari_montir')
                    ->where('status_at', '>=', $cutoff);
            })
            ->with([
                'user:id,name,phone,profile_photo',
                'vehicle',
                'activeStatusLog',
                'preferredMitra:id,name,workshop_name,is_active,is_online,profile_photo',
                'preferredMitra.latestVerification',
            ])
            ->get()
            ->reject(function ($order) use ($user) {
                $declinedIds = Cache::get("order_declined_mitras_{$order->id}", []);
                if (in_array($user->id, $declinedIds, true)) {
                    return true;
                }

                // Selama jendela prioritas eksklusif bengkel pilihan masih aktif,
                // hanya bengkel pilihan yang melihat penawaran ini di radar.
                if (
                    $order->isPreferredMitraExclusiveActive($declinedIds) &&
                    (int) $order->preferred_mitra_id !== (int) $user->id
                ) {
                    return true;
                }

                return false;
            });

        $earthRadius = 6371; // Radius bumi dalam kilometer

        $nearbyOrders = $orders->map(function ($order) use ($latitude, $longitude, $earthRadius, $user) {
            $lat1 = deg2rad((float) $order->pickup_latitude);
            $lon1 = deg2rad((float) $order->pickup_longitude);
            $lat2 = deg2rad($latitude);
            $lon2 = deg2rad($longitude);

            $dLat = $lat2 - $lat1;
            $dLon = $lon2 - $lon1;

            $a = sin($dLat / 2) * sin($dLat / 2) +
                 cos($lat1) * cos($lat2) *
                 sin($dLon / 2) * sin($dLon / 2);
            $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
            $distance = $earthRadius * $c;

            $order->distance = round($distance, 2);
            $order->setAttribute(
                'is_preferred_for_me',
                $order->preferred_mitra_id !== null && (int) $order->preferred_mitra_id === (int) $user->id
            );

            return $order;
        })->filter(function ($order) use ($radius) {
            return $order->is_preferred_for_me || $order->distance <= $radius;
        })->sort(function ($a, $b) {
            return (($b->is_preferred_for_me ? 1 : 0) <=> ($a->is_preferred_for_me ? 1 : 0))
                ?: ($a->distance <=> $b->distance)
                ?: ($b->id <=> $a->id);
        })->values();

        return response()->json([
            'success' => true,
            'message' => 'Daftar pesanan darurat terdekat berhasil dimuat.',
            'data' => $nearbyOrders,
        ], 200);
    }

    /**
     * Mitra menerima / mengambil pesanan darurat.
     * Dilengkapi penanganan race condition (409 Conflict) jika diambil mitra lain lebih dulu.
     */
    public function accept(Request $request, $id)
    {
        $user = $request->user();

        if ($denied = $this->authorizeVerifiedActiveMitra($user)) {
            return $denied;
        }

        $order = ServiceRequest::findOrFail($id);

        $txResult = DB::transaction(function () use ($id, $user) {
            // Cegah 1 akun mitra menerima lebih dari 1 order aktif secara bersamaan (termasuk multi-device)
            $mitraOngoingOrder = ServiceRequest::where('mitra_id', $user->id)
                ->where('id', '!=', $id)
                ->whereHas('activeStatusLog', fn ($q) => $q->whereIn('status', [
                    'diterima',
                    'menuju_lokasi',
                    'tiba',
                    'inspeksi',
                    'menunggu_pembayaran',
                ]))
                ->lockForUpdate()
                ->first();

            if ($mitraOngoingOrder) {
                return [
                    'error' => "Anda masih menangani pesanan aktif ({$mitraOngoingOrder->service_code}). Selesaikan pesanan tersebut sebelum menerima pesanan baru.",
                    'active_order' => $mitraOngoingOrder,
                ];
            }

            $lockedOrder = ServiceRequest::where('id', $id)->lockForUpdate()->firstOrFail();

            $activeLog = ServiceStatusLog::where('service_request_id', $lockedOrder->id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            // Cek kondisi race jika sudah diambil mitra lain atau status bukan mencari_montir
            if ($lockedOrder->mitra_id !== null || !$activeLog || $activeLog->status !== 'mencari_montir') {
                return ['error' => 'Order sudah diambil oleh mitra lain atau tidak tersedia.'];
            }

            // Hormati jendela prioritas bengkel pilihan pelanggan
            $declinedIds = Cache::get("order_declined_mitras_{$lockedOrder->id}", []);
            if (
                $lockedOrder->isPreferredMitraExclusiveActive($declinedIds) &&
                (int) $lockedOrder->preferred_mitra_id !== (int) $user->id
            ) {
                return ['error' => 'Pesanan ini sedang diprioritaskan untuk bengkel pilihan pelanggan.'];
            }

            // Hitung & kunci biaya panggilan otomatis berbasis jarak (Gojek/ShopeeFood model, flat 24 jam)
            $callFeePricing = CallFeePricingService::calculateFromCoords(
                $user->latitude !== null ? (float) $user->latitude : null,
                $user->longitude !== null ? (float) $user->longitude : null,
                $lockedOrder->pickup_latitude !== null ? (float) $lockedOrder->pickup_latitude : null,
                $lockedOrder->pickup_longitude !== null ? (float) $lockedOrder->pickup_longitude : null
            );

            // Assign mitra dan kunci call_fee ke pesanan
            $lockedOrder->update([
                'mitra_id' => $user->id,
                'call_fee' => $callFeePricing['call_fee'],
            ]);

            // Nonaktifkan log aktif sebelumnya
            $activeLog->update(['is_active' => false]);

            // Buat log status baru 'diterima'
            ServiceStatusLog::create([
                'service_request_id' => $lockedOrder->id,
                'status' => 'diterima',
                'is_active' => true,
                'status_at' => now(),
                'notes' => 'Pesanan diterima oleh montir/bengkel ' . ($user->workshop_name ?: $user->name),
            ]);

            return ['order' => $lockedOrder];
        });

        if (isset($txResult['error'])) {
            $payload = [
                'success' => false,
                'message' => $txResult['error'],
            ];
            if (isset($txResult['active_order'])) {
                $payload['data'] = [
                    'active_order_id' => $txResult['active_order']->id,
                    'service_code' => $txResult['active_order']->service_code,
                ];
            }

            return response()->json($payload, 409);
        }

        $accepted = $txResult['order'];

        $accepted->load([
            'user:id,name,phone,profile_photo',
            'vehicle',
            'mitra:id,name,phone,workshop_name,workshop_address,latitude,longitude,bank_name,bank_account_number,bank_account_holder,qris_image,profile_photo',
            'activeStatusLog',
            'statusLogs' => fn ($q) => $q->reorder('status_at', 'desc')->orderBy('id', 'desc'),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Pesanan berhasil diterima.',
            'data' => $accepted,
        ], 200);
    }

    /**
     * Mitra menolak pesanan darurat.
     * Pesanan tetap berstatus 'mencari_montir' dan tersedia untuk montir lain.
     */
    public function decline(Request $request, $id)
    {
        $user = $request->user();

        if ($denied = $this->authorizeVerifiedActiveMitra($user)) {
            return $denied;
        }

        $validated = $request->validate([
            'reason' => 'nullable|string|max:255',
        ]);

        $order = ServiceRequest::with([
            'user:id,name,phone,profile_photo',
            'vehicle',
            'preferredMitra:id,is_active,is_online',
            'preferredMitra.latestVerification',
            'activeStatusLog',
        ])->findOrFail($id);

        if (
            $order->mitra_id !== null ||
            ! $order->activeStatusLog ||
            $order->activeStatusLog->status !== 'mencari_montir'
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Pesanan sudah diambil atau tidak lagi dalam status mencari montir.',
            ], 409);
        }

        $cacheKey = "order_declined_mitras_{$order->id}";
        $declinedIds = Cache::get($cacheKey, []);
        if (
            $order->isPreferredMitraExclusiveActive($declinedIds) &&
            (int) $order->preferred_mitra_id !== (int) $user->id
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Pesanan ini sedang diprioritaskan untuk bengkel pilihan pelanggan.',
            ], 403);
        }

        $reason = $validated['reason'] ?? null;
        $note = "Ditolak mitra {$user->name}";
        if ($reason !== null && $reason !== '') {
            $note .= ": {$reason}";
        }
        $order->activeStatusLog->update(['notes' => $note]);

        // ponytail: daftar penolak disimpan di cache 24 jam (pindah ke tabel order_declines jika perlu multi-node non-shared cache)
        if (!in_array($user->id, $declinedIds, true)) {
            $declinedIds[] = $user->id;
            Cache::put($cacheKey, $declinedIds, now()->addHours(24));
        }

        $trimmedReason = is_string($reason) ? trim($reason) : '';
        if ($trimmedReason !== '') {
            Cache::put("order_last_decline_reason_{$order->id}", $trimmedReason, now()->addHours(24));
        }

        $pickupLat = $order->pickup_latitude !== null ? (float) $order->pickup_latitude : null;
        $pickupLng = $order->pickup_longitude !== null ? (float) $order->pickup_longitude : null;
        $radiusKm = 15.0;

        $remainingCandidates = User::where('role', 'mitra')
            ->where('is_active', true)
            ->where('is_online', true)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->whereHas('latestVerification', fn ($q) => $q->where('verification_status', 'approved'))
            ->whereNotIn('id', $declinedIds)
            ->get()
            ->filter(function (User $candidate) use ($pickupLat, $pickupLng, $radiusKm) {
                if ($pickupLat === null || $pickupLng === null) {
                    return true;
                }

                return $this->haversineKm(
                    $pickupLat,
                    $pickupLng,
                    (float) $candidate->latitude,
                    (float) $candidate->longitude
                ) <= $radiusKm;
            })
            ->values();

        $allMitrasDeclined = $remainingCandidates->isEmpty();
        if ($allMitrasDeclined) {
            Cache::put("order_all_mitras_declined_{$order->id}", true, now()->addHours(24));
        } else {
            Cache::forget("order_all_mitras_declined_{$order->id}");

            if ((int) $order->preferred_mitra_id === (int) $user->id) {
                $this->notifyFallbackBroadcastMitras($order, $remainingCandidates);
            }
        }

        $order->setAttribute('all_mitras_declined', $allMitrasDeclined);
        $order->setAttribute('last_decline_reason', Cache::get("order_last_decline_reason_{$order->id}"));

        Log::info("Mitra [{$user->id}] {$user->name} menolak pesanan [{$order->id}] {$order->service_code}.");

        return response()->json([
            'success' => true,
            'message' => 'Pesanan berhasil ditolak. Pesanan tetap tersedia untuk mitra lain.',
            'data' => $order,
        ], 200);
    }

    private function notifyFallbackBroadcastMitras(ServiceRequest $order, $candidates): void
    {
        try {
            $fcmService = app(FcmService::class);
            $pickupAddress = trim((string) ($order->pickup_address ?? 'lokasi pelanggan'));
            $problemLabel = ucwords(str_replace('_', ' ', (string) $order->problem_type));
            $pickupLat = $order->pickup_latitude !== null ? (float) $order->pickup_latitude : null;
            $pickupLng = $order->pickup_longitude !== null ? (float) $order->pickup_longitude : null;

            $basePayload = [
                'type' => 'incoming_order',
                'service_request_id' => (string) $order->id,
                'service_code' => (string) $order->service_code,
                'problem_type' => (string) $order->problem_type,
                'pickup_address' => $pickupAddress,
                'channel_id' => FcmService::CHANNEL_EMERGENCY,
            ];

            foreach ($candidates as $mitra) {
                $distanceKm = ($pickupLat !== null && $pickupLng !== null && $mitra->latitude !== null && $mitra->longitude !== null)
                    ? $this->haversineKm($pickupLat, $pickupLng, (float) $mitra->latitude, (float) $mitra->longitude)
                    : null;

                $payload = array_merge($basePayload, [
                    'distance_km' => $distanceKm !== null ? number_format($distanceKm, 1, '.', '') : '',
                    'eta_minutes' => $distanceKm !== null ? (string) max(1, (int) ceil(($distanceKm / 25.0) * 60)) : '',
                ]);

                $fcmService->sendToUser(
                    $mitra,
                    'Pesanan Darurat Baru',
                    "{$problemLabel} di {$pickupAddress} ({$order->service_code}). Segera buka aplikasi untuk menerima.",
                    $payload
                );
            }
        } catch (\Throwable $e) {
            Log::warning("Gagal mengirim FCM fallback broadcast order [{$order->id}]: ".$e->getMessage());
        }
    }

    private function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $earthRadius * 2 * atan2(sqrt($a), sqrt(max(0.0, 1 - $a)));
    }

    /**
     * Perbarui status alur pesanan secara bertahap oleh mitra yang ditugaskan.
     */
    public function updateStatus(UpdateStatusRequest $request, $id)
    {
        $user = $request->user();

        if ($user->role !== 'mitra') {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Endpoint ini hanya untuk mitra.',
            ], 403);
        }

        $newStatus = $request->status;

        if ($newStatus === 'selesai') {
            return response()->json([
                'success' => false,
                'message' => 'Gunakan payment endpoint untuk set status selesai.',
            ], 422);
        }

        if ($newStatus === 'menunggu_pembayaran') {
            return response()->json([
                'success' => false,
                'message' => 'Gunakan inspection endpoint untuk set status menunggu pembayaran.',
            ], 422);
        }

        $result = DB::transaction(function () use ($id, $user, $newStatus, $request) {
            $lockedOrder = ServiceRequest::where('id', $id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->mitra_id !== $user->id) {
                return ['error' => 'Anda tidak memiliki hak akses untuk mengubah status pesanan ini.', 'status' => 403];
            }

            $activeLog = ServiceStatusLog::where('service_request_id', $lockedOrder->id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            $currentStatus = $activeLog?->status;

            if (in_array($currentStatus, ['selesai', 'dibatalkan'])) {
                return ['error' => 'Pesanan ini sudah berada pada status akhir dan tidak dapat diubah lagi.', 'status' => 422];
            }

            if ($newStatus === 'dibatalkan' && $currentStatus === 'menunggu_pembayaran') {
                return [
                    'error' => 'Pesanan tidak dapat dibatalkan oleh mitra setelah inspeksi selesai dan memasuki tahap menunggu pembayaran.',
                    'status' => 422,
                ];
            }

            $validTransitions = [
                'diterima' => 'menuju_lokasi',
                'menuju_lokasi' => 'tiba',
                'tiba' => 'inspeksi',
            ];

            if ($newStatus !== 'dibatalkan') {
                if (! isset($validTransitions[$currentStatus]) || $validTransitions[$currentStatus] !== $newStatus) {
                    return ['error' => "Transisi status dari '{$currentStatus}' ke '{$newStatus}' tidak diizinkan. Alur harus bertahap.", 'status' => 422];
                }
            }

            ServiceStatusLog::where('service_request_id', $lockedOrder->id)
                ->where('is_active', true)
                ->update(['is_active' => false]);

            ServiceStatusLog::create([
                'service_request_id' => $lockedOrder->id,
                'status' => $newStatus,
                'is_active' => true,
                'status_at' => now(),
                'notes' => $request->notes ?? ('Status diperbarui menjadi ' . ServiceStatusLog::statusLabel($newStatus) . '.'),
            ]);

            if ($newStatus === 'dibatalkan' && $request->filled('notes')) {
                $lockedOrder->update(['cancellation_reason' => $request->notes]);
            }

            // Sinkronisasi koordinat GPS terbaru montir saat update status (khususnya tiba di TKP)
            $latInput = $request->input('latitude');
            $lngInput = $request->input('longitude');
            if ($latInput !== null && $lngInput !== null) {
                $lat = (float) $latInput;
                $lng = (float) $lngInput;
                if (abs($lat) > 0.0001 || abs($lng) > 0.0001) {
                    $user->forceFill([
                        'latitude' => $lat,
                        'longitude' => $lng,
                    ])->save();
                }
            }

            if ($newStatus === 'tiba' && $lockedOrder->pickup_latitude !== null && $lockedOrder->pickup_longitude !== null) {
                $tkpLat = (float) $lockedOrder->pickup_latitude;
                $tkpLng = (float) $lockedOrder->pickup_longitude;
                $currentLat = $user->latitude !== null ? (float) $user->latitude : null;
                $currentLng = $user->longitude !== null ? (float) $user->longitude : null;
                $shouldSnapToTkp = $currentLat === null
                    || $currentLng === null
                    || (abs($currentLat) <= 0.0001 && abs($currentLng) <= 0.0001)
                    || $this->haversineKm($currentLat, $currentLng, $tkpLat, $tkpLng) <= 0.15;

                if ($shouldSnapToTkp) {
                    $user->forceFill([
                        'latitude' => $tkpLat,
                        'longitude' => $tkpLng,
                    ])->save();
                }
            }

            return ['order' => $lockedOrder];
        });

        if (isset($result['error'])) {
            return response()->json([
                'success' => false,
                'message' => $result['error'],
            ], $result['status']);
        }

        $order = $result['order'];
        $order->load([
            'user:id,name,phone,profile_photo',
            'vehicle',
            'mitra:id,name,phone,workshop_name,workshop_address,latitude,longitude,bank_name,bank_account_number,bank_account_holder,qris_image,profile_photo',
            'activeStatusLog',
            'statusLogs' => fn ($q) => $q->reorder('status_at', 'desc')->orderBy('id', 'desc'),
        ]);

        return response()->json([
            'success' => true,
            'message' => "Status pesanan berhasil diperbarui menjadi {$newStatus}.",
            'data' => $order,
        ], 200);
    }

    public function storeInspection(StoreInspectionRequest $request, $id)
    {
        $user = $request->user();

        if ($user->role !== 'mitra') {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Endpoint ini hanya untuk mitra.',
            ], 403);
        }

        $serviceFee = 0;
        $itemsData = [];
        foreach ($request->service_items as $item) {
            $subtotal = (float) $item['item_price'] * (int) $item['quantity'];
            $serviceFee += $subtotal;
            $itemsData[] = [
                'item_name' => $item['item_name'],
                'item_price' => $item['item_price'],
                'quantity' => $item['quantity'],
                'subtotal' => $subtotal,
            ];
        }

        $uploadedPhotoPaths = [];
        if ($request->hasFile('inspection_photos')) {
            foreach ($request->file('inspection_photos') as $index => $file) {
                if (! $file) {
                    continue;
                }
                $extension = $file->extension() ?: 'jpg';
                $fileName = "inspection_{$id}_{$index}_" . time() . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
                $uploadedPhotoPaths[] = $file->storeAs('inspection_photos', $fileName, 'public');
            }
        } elseif ($request->hasFile('inspection_photo')) {
            $file = $request->file('inspection_photo');
            $extension = $file->extension() ?: 'jpg';
            $fileName = "inspection_{$id}_" . time() . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
            $uploadedPhotoPaths[] = $file->storeAs('inspection_photos', $fileName, 'public');
        }

        try {
            $result = DB::transaction(function () use ($id, $user, $request, $uploadedPhotoPaths, $serviceFee, $itemsData) {
                $lockedOrder = ServiceRequest::where('id', $id)->lockForUpdate()->firstOrFail();

                if ($lockedOrder->mitra_id !== $user->id) {
                    return ['error' => 'Anda tidak memiliki hak akses untuk menginput inspeksi pesanan ini.', 'status' => 403];
                }

                $activeLog = ServiceStatusLog::where('service_request_id', $lockedOrder->id)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first();

                if ($activeLog?->status !== 'inspeksi') {
                    return ['error' => 'Inspeksi hanya dapat dilakukan saat status pesanan adalah inspeksi.', 'status' => 422];
                }

                // Server source of truth: gunakan tarif jarak yang sudah dikunci saat accept(),
                // atau hitung dari koordinat bila pesanan lama belum memiliki call_fee.
                $lockedCallFee = (float) $lockedOrder->call_fee > 0
                    ? (float) $lockedOrder->call_fee
                    : (float) CallFeePricingService::calculateFromCoords(
                        $user->latitude !== null ? (float) $user->latitude : null,
                        $user->longitude !== null ? (float) $user->longitude : null,
                        $lockedOrder->pickup_latitude !== null ? (float) $lockedOrder->pickup_latitude : null,
                        $lockedOrder->pickup_longitude !== null ? (float) $lockedOrder->pickup_longitude : null
                    )['call_fee'];
                $totalAmount = round($lockedCallFee + $serviceFee, 2);

                if ($totalAmount <= 0) {
                    return [
                        'error' => 'Total tagihan servis harus lebih dari Rp0 sebelum melanjutkan ke pembayaran.',
                        'status' => 422,
                    ];
                }

                $updatePayload = [
                    'diagnosis' => $request->diagnosis,
                    'call_fee' => $lockedCallFee,
                    'service_fee' => $serviceFee,
                    'total_amount' => $totalAmount,
                ];

                if (! empty($uploadedPhotoPaths)) {
                    $updatePayload['inspection_photo'] = $uploadedPhotoPaths[0];
                    $updatePayload['inspection_photos'] = $uploadedPhotoPaths;
                }

                $lockedOrder->update($updatePayload);

                $lockedOrder->serviceItems()->delete();
                foreach ($itemsData as $item) {
                    $lockedOrder->serviceItems()->create($item);
                }

                ServiceStatusLog::where('service_request_id', $lockedOrder->id)
                    ->where('is_active', true)
                    ->update(['is_active' => false]);

                ServiceStatusLog::create([
                    'service_request_id' => $lockedOrder->id,
                    'status' => 'menunggu_pembayaran',
                    'is_active' => true,
                    'status_at' => now(),
                    'notes' => 'Inspeksi selesai dilakukan. Nota rincian biaya telah diterbitkan, menunggu pembayaran pelanggan.',
                ]);

                return ['order' => $lockedOrder];
            });
        } catch (\Throwable $e) {
            if (! empty($uploadedPhotoPaths)) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($uploadedPhotoPaths);
            }
            throw $e;
        }

        if (isset($result['error'])) {
            if (! empty($uploadedPhotoPaths)) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($uploadedPhotoPaths);
            }

            return response()->json([
                'success' => false,
                'message' => $result['error'],
            ], $result['status']);
        }

        $order = $result['order'];
        foreach ($uploadedPhotoPaths as $uploadedPath) {
            OptimizeUploadedImageJob::dispatch('public', $uploadedPath);
        }
        $order->load([
            'user:id,name,phone,profile_photo',
            'vehicle',
            'mitra:id,name,phone,workshop_name,workshop_address,latitude,longitude,bank_name,bank_account_number,bank_account_holder,qris_image,profile_photo',
            'serviceItems',
            'activeStatusLog',
            'statusLogs' => fn ($q) => $q->reorder('status_at', 'desc')->orderBy('id', 'desc'),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Hasil inspeksi dan rincian biaya berhasil disimpan. Menunggu pembayaran pelanggan.',
            'data' => $order,
        ], 200);
    }

    /**
     * POST /api/mitra/orders/{id}/confirm-payment
     * Mitra mengonfirmasi pembayaran non-tunai (QRIS / Transfer Bank) yang telah diunggah pengendara.
     */
    public function confirmPayment(Request $request, $id)
    {
        $user = $request->user();

        if ($user->role !== 'mitra') {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Endpoint ini hanya untuk mitra.',
            ], 403);
        }

        if (! $user->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Akun mitra Anda sedang nonaktif.',
            ], 403);
        }

        $result = DB::transaction(function () use ($id, $user) {
            $order = ServiceRequest::with(['activeStatusLog'])
                ->lockForUpdate()
                ->findOrFail($id);

            if ($order->mitra_id !== $user->id) {
                return [
                    'status' => 403,
                    'error' => 'Akses ditolak. Anda bukan mitra yang ditugaskan untuk pesanan ini.',
                ];
            }

            $payment = Payment::where('service_request_id', $order->id)
                ->lockForUpdate()
                ->first();

            if (! $payment) {
                return [
                    'status' => 422,
                    'error' => 'Belum ada permintaan pembayaran dari pengendara.',
                ];
            }

            if ($payment->payment_status === 'paid') {
                return [
                    'status' => 409,
                    'error' => 'Pembayaran pesanan ini sudah dikonfirmasi sebelumnya.',
                ];
            }

            if ($payment->payment_status !== 'pending_confirmation') {
                return [
                    'status' => 422,
                    'error' => 'Status pembayaran tidak berada dalam tahap menunggu konfirmasi.',
                ];
            }

            $split = FinancialService::splitPayment((float) $order->total_amount);

            $payment->update([
                'payment_status' => 'paid',
                'amount' => $split['amount'],
                'platform_fee' => $split['platform_fee'],
                'mitra_earnings' => $split['mitra_earnings'],
                'paid_at' => now(),
            ]);

            ServiceStatusLog::where('service_request_id', $order->id)
                ->where('is_active', true)
                ->update(['is_active' => false]);

            ServiceStatusLog::create([
                'service_request_id' => $order->id,
                'status' => 'selesai',
                'is_active' => true,
                'status_at' => now(),
                'notes' => 'Pembayaran via ' . Payment::methodLabel($payment->payment_method) . ' telah dikonfirmasi oleh montir. Pesanan servis selesai.',
            ]);

            return ['order' => $order];
        });

        if (isset($result['error'])) {
            return response()->json([
                'success' => false,
                'message' => $result['error'],
            ], $result['status']);
        }

        $order = $result['order'];
        $order->load([
            'user:id,name,phone,profile_photo',
            'vehicle',
            'mitra:id,name,phone,workshop_name,workshop_address,latitude,longitude,bank_name,bank_account_number,bank_account_holder,qris_image,profile_photo',
            'serviceItems',
            'activeStatusLog',
            'statusLogs' => function ($q) {
                $q->reorder('status_at', 'desc')->orderBy('id', 'desc');
            },
            'payment',
            'review',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Pembayaran berhasil dikonfirmasi. Pesanan servis telah selesai.',
            'data' => $order,
        ], 200);
    }

    /**
     * Tampilkan ringkasan pendapatan mitra dari order yang sudah selesai dan terbayar.
     */
    public function earnings(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'mitra') {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Endpoint ini hanya untuk mitra.',
            ], 403);
        }

        $completedOrders = ServiceRequest::where('mitra_id', $user->id)
            ->whereHas('payment', function ($q) {
                $q->where('payment_status', 'paid');
            })
            ->with([
                'payment',
                'user:id,name,profile_photo',
                'vehicle:id,name,plate',
            ])
            ->orderBy('id', 'desc')
            ->get();

        $nowWib = now('Asia/Jakarta');
        $transactionCount = $completedOrders->count();
        $totalEarnings = (float) $completedOrders->sum(function ($order) {
            return (float) ($order->payment->mitra_earnings ?? 0);
        });
        $todayEarnings = (float) $completedOrders->filter(function ($order) use ($nowWib) {
            $paidAt = $order->payment?->paid_at;
            if (! $paidAt) {
                return false;
            }
            return $paidAt->copy()->setTimezone('Asia/Jakarta')->isSameDay($nowWib);
        })->sum(fn ($order) => (float) ($order->payment->mitra_earnings ?? 0));

        $monthlyEarnings = (float) $completedOrders->filter(function ($order) use ($nowWib) {
            $paidAt = $order->payment?->paid_at;
            if (! $paidAt) {
                return false;
            }
            $paidWib = $paidAt->copy()->setTimezone('Asia/Jakarta');
            return $paidWib->year === $nowWib->year && $paidWib->month === $nowWib->month;
        })->sum(fn ($order) => (float) ($order->payment->mitra_earnings ?? 0));

        $recentTransactions = $completedOrders->take(20)->map(function ($order) {
            $vehicleLabel = $order->vehicle
                ? collect([$order->vehicle->name, $order->vehicle->plate])
                    ->filter(fn ($part) => is_string($part) && trim($part) !== '')
                    ->implode(' • ')
                : null;

            return [
                'id' => $order->id,
                'service_request_id' => $order->id,
                'service_code' => $order->service_code,
                'customer_name' => $order->user?->name,
                'vehicle_label' => $vehicleLabel !== '' ? $vehicleLabel : null,
                'problem_type' => $order->problem_type,
                'pickup_address' => $order->pickup_address,
                'service_fee' => (float) $order->service_fee,
                'call_fee' => (float) $order->call_fee,
                'total_amount' => (float) $order->total_amount,
                'mitra_earnings' => (float) ($order->payment->mitra_earnings ?? 0),
                'payment_method' => $order->payment->payment_method ?? null,
                'paid_at' => $order->payment->paid_at ? $order->payment->paid_at->toIso8601String() : null,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'message' => 'Ringkasan pendapatan mitra berhasil dimuat.',
            'data' => [
                'transaction_count' => $transactionCount,
                'total_earnings' => $totalEarnings,
                'today_earnings' => $todayEarnings,
                'monthly_earnings' => $monthlyEarnings,
                'recent_transactions' => $recentTransactions,
            ],
        ], 200);
    }
}
