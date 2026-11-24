<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreInspectionRequest;
use App\Http\Requests\Api\UpdateStatusRequest;
use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MitraOrderController extends Controller
{
    /**
     * Tampilkan daftar pesanan darurat terdekat yang membutuhkan montir.
     * Menggunakan perhitungan jarak Haversine berbasis koordinat real-time atau posisi bengkel.
     */
    public function nearby(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'mitra') {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Endpoint ini hanya untuk mitra.',
            ], 403);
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
                'user:id,name,phone',
                'vehicle',
                'activeStatusLog',
            ])
            ->get()
            ->reject(function ($order) use ($user) {
                $declinedIds = Cache::get("order_declined_mitras_{$order->id}", []);
                return in_array($user->id, $declinedIds, true);
            });

        $earthRadius = 6371; // Radius bumi dalam kilometer

        $nearbyOrders = $orders->map(function ($order) use ($latitude, $longitude, $earthRadius) {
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
            return $order;
        })->filter(function ($order) use ($radius) {
            return $order->distance <= $radius;
        })->sort(function ($a, $b) {
            return ($a->distance <=> $b->distance) ?: ($b->id <=> $a->id);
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

        if ($user->role !== 'mitra') {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Endpoint ini hanya untuk mitra.',
            ], 403);
        }

        $order = ServiceRequest::findOrFail($id);

        $accepted = DB::transaction(function () use ($id, $user) {
            $lockedOrder = ServiceRequest::where('id', $id)->lockForUpdate()->firstOrFail();

            $activeLog = ServiceStatusLog::where('service_request_id', $lockedOrder->id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            // Cek kondisi race jika sudah diambil mitra lain atau status bukan mencari_montir
            if ($lockedOrder->mitra_id !== null || !$activeLog || $activeLog->status !== 'mencari_montir') {
                return false;
            }

            // Assign mitra ke pesanan
            $lockedOrder->update(['mitra_id' => $user->id]);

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

            return $lockedOrder;
        });

        if ($accepted === false) {
            return response()->json([
                'success' => false,
                'message' => 'Order sudah diambil oleh mitra lain atau tidak tersedia.',
            ], 409);
        }

        $accepted->load([
            'user:id,name,phone',
            'vehicle',
            'mitra:id,name,phone,workshop_name,workshop_address,latitude,longitude',
            'activeStatusLog',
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

        if ($user->role !== 'mitra') {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Endpoint ini hanya untuk mitra.',
            ], 403);
        }

        $validated = $request->validate([
            'reason' => 'nullable|string|max:255',
        ]);

        $order = ServiceRequest::with([
            'user:id,name,phone',
            'vehicle',
            'activeStatusLog',
        ])->findOrFail($id);

        if (!$order->activeStatusLog) {
            return response()->json([
                'success' => false,
                'message' => 'Status aktif pesanan tidak ditemukan.',
            ], 409);
        }

        $reason = $validated['reason'] ?? null;
        $note = "Ditolak mitra {$user->name}";
        if ($reason !== null && $reason !== '') {
            $note .= ": {$reason}";
        }
        $order->activeStatusLog->update(['notes' => $note]);

        // ponytail: daftar penolak disimpan di cache 24 jam (pindah ke tabel order_declines jika perlu multi-node non-shared cache)
        $cacheKey = "order_declined_mitras_{$order->id}";
        $declinedIds = Cache::get($cacheKey, []);
        if (!in_array($user->id, $declinedIds, true)) {
            $declinedIds[] = $user->id;
            Cache::put($cacheKey, $declinedIds, now()->addHours(24));
        }

        Log::info("Mitra [{$user->id}] {$user->name} menolak pesanan [{$order->id}] {$order->service_code}.");

        return response()->json([
            'success' => true,
            'message' => 'Pesanan berhasil ditolak. Pesanan tetap tersedia untuk mitra lain.',
            'data' => $order,
        ], 200);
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

        $order = ServiceRequest::with(['activeStatusLog'])->findOrFail($id);

        // Otorisasi: hanya mitra penangan order yang berhak
        if ($order->mitra_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki hak akses untuk mengubah status pesanan ini.',
            ], 403);
        }

        $currentStatus = $order->activeStatusLog?->status;
        $newStatus = $request->status;

        // Cegah perubahan jika order sudah selesai atau dibatalkan sebelumnya
        if (in_array($currentStatus, ['selesai', 'dibatalkan'])) {
            return response()->json([
                'success' => false,
                'message' => 'Pesanan ini sudah berada pada status akhir dan tidak dapat diubah lagi.',
            ], 422);
        }

        // Cegah lompatan status yang harus melewati endpoint khusus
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

        // Validasi alur transisi maju satu langkah atau pembatalan
        $validTransitions = [
            'diterima' => 'menuju_lokasi',
            'menuju_lokasi' => 'tiba',
            'tiba' => 'inspeksi',
        ];

        if ($newStatus !== 'dibatalkan') {
            if (!isset($validTransitions[$currentStatus]) || $validTransitions[$currentStatus] !== $newStatus) {
                return response()->json([
                    'success' => false,
                    'message' => "Transisi status dari '{$currentStatus}' ke '{$newStatus}' tidak diizinkan. Alur harus bertahap.",
                ], 422);
            }
        }

        DB::transaction(function () use ($order, $newStatus, $request) {
            // Nonaktifkan status log aktif sebelumnya
            ServiceStatusLog::where('service_request_id', $order->id)
                ->where('is_active', true)
                ->update(['is_active' => false]);

            // Tambahkan status log baru
            ServiceStatusLog::create([
                'service_request_id' => $order->id,
                'status' => $newStatus,
                'is_active' => true,
                'status_at' => now(),
                'notes' => $request->notes ?? "Status diperbarui menjadi {$newStatus}.",
            ]);

            if ($newStatus === 'dibatalkan' && $request->filled('notes')) {
                $order->update(['cancellation_reason' => $request->notes]);
            }
        });

        $order->load([
            'user:id,name,phone',
            'vehicle',
            'mitra:id,name,phone,workshop_name,workshop_address,latitude,longitude',
            'activeStatusLog',
            'statusLogs' => fn($q) => $q->orderBy('status_at', 'desc')->orderBy('id', 'desc'),
        ]);

        return response()->json([
            'success' => true,
            'message' => "Status pesanan berhasil diperbarui menjadi {$newStatus}.",
            'data' => $order,
        ], 200);
    }

    /**
     * Mitra menginput hasil diagnosis inspeksi, biaya panggilan, dan rincian item servis.
     * Mengubah status otomatis menjadi 'menunggu_pembayaran'.
     */
    public function storeInspection(StoreInspectionRequest $request, $id)
    {
        $user = $request->user();

        if ($user->role !== 'mitra') {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Endpoint ini hanya untuk mitra.',
            ], 403);
        }

        $order = ServiceRequest::with(['activeStatusLog'])->findOrFail($id);

        // Otorisasi: hanya mitra penangan order
        if ($order->mitra_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki hak akses untuk menginput inspeksi pesanan ini.',
            ], 403);
        }

        // Validasi: Status pesanan harus dalam tahap 'inspeksi'
        $currentStatus = $order->activeStatusLog?->status;
        if ($currentStatus !== 'inspeksi') {
            return response()->json([
                'success' => false,
                'message' => 'Inspeksi hanya dapat dilakukan saat status pesanan adalah inspeksi.',
            ], 422);
        }

        // Hitung biaya jasa dan sparepart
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

        $callFee = (float) $request->call_fee;
        $totalAmount = $callFee + $serviceFee;

        // Simpan foto inspeksi jika diunggah
        $photoPath = $order->inspection_photo;
        if ($request->hasFile('inspection_photo')) {
            $file = $request->file('inspection_photo');
            $fileName = "inspection_{$order->id}_" . time() . '.' . $file->getClientOriginalExtension();
            $photoPath = $file->storeAs('inspection_photos', $fileName, 'public');
        } elseif (is_string($request->inspection_photo)) {
            $photoPath = $request->inspection_photo;
        }

        DB::transaction(function () use ($order, $request, $photoPath, $callFee, $serviceFee, $totalAmount, $itemsData) {
            // Update pesanan dengan diagnosis & rincian total biaya
            $order->update([
                'diagnosis' => $request->diagnosis,
                'inspection_photo' => $photoPath,
                'call_fee' => $callFee,
                'service_fee' => $serviceFee,
                'total_amount' => $totalAmount,
            ]);

            // Hapus rincian servis lama jika ada, lalu masukkan rincian baru
            $order->serviceItems()->delete();
            foreach ($itemsData as $item) {
                $order->serviceItems()->create($item);
            }

            // Nonaktifkan log status aktif sebelumnya
            ServiceStatusLog::where('service_request_id', $order->id)
                ->where('is_active', true)
                ->update(['is_active' => false]);

            // Buat log status baru 'menunggu_pembayaran'
            ServiceStatusLog::create([
                'service_request_id' => $order->id,
                'status' => 'menunggu_pembayaran',
                'is_active' => true,
                'status_at' => now(),
                'notes' => 'Inspeksi selesai dilakukan. Nota rincian biaya telah diterbitkan, menunggu pembayaran pelanggan.',
            ]);
        });

        $order->load([
            'user:id,name,phone',
            'vehicle',
            'mitra:id,name,phone,workshop_name,workshop_address,latitude,longitude',
            'serviceItems',
            'activeStatusLog',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Hasil inspeksi dan rincian biaya berhasil disimpan. Menunggu pembayaran pelanggan.',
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
            ->with('payment')
            ->orderBy('id', 'desc')
            ->get();

        $transactionCount = $completedOrders->count();
        $totalEarnings = (float) $completedOrders->sum(function ($order) {
            return (float) ($order->payment->mitra_earnings ?? 0);
        });

        $recentTransactions = $completedOrders->take(10)->map(function ($order) {
            return [
                'service_code' => $order->service_code,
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
                'recent_transactions' => $recentTransactions,
            ],
        ], 200);
    }
}
