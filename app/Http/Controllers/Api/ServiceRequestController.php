<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StorePaymentRequest;
use App\Http\Requests\Api\StoreReviewRequest;
use App\Http\Requests\Api\StoreServiceRequestRequest;
use App\Models\Payment;
use App\Models\Review;
use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\FinancialService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ServiceRequestController extends Controller
{
    /**
     * Tampilkan riwayat order servis milik pengendara yang sedang login.
     */
    public function index(Request $request)
    {
        $user = $request->user();

        $query = ServiceRequest::where('user_id', $user->id)
            ->with([
                'vehicle',
                'mitra:id,name,phone,workshop_name,workshop_address,latitude,longitude,bank_name,bank_account_number,bank_account_holder,qris_image',
                'preferredMitra:id,name,phone,workshop_name,workshop_address,latitude,longitude',
                'activeStatusLog',
                'serviceItems',
                'payment',
                'review',
            ])
            ->latest('created_at');

        // Filter opsional berdasarkan status aktif saat ini
        if ($request->filled('status')) {
            $status = $request->query('status');
            $query->whereHas('activeStatusLog', function ($q) use ($status) {
                $q->where('status', $status);
            });
        }

        $orders = $query->get();

        return response()->json([
            'success' => true,
            'message' => 'Daftar pesanan berhasil dimuat.',
            'data' => $orders,
        ], 200);
    }

    /**
     * Pengendara membuat pesanan darurat servis motor baru.
     */
    public function store(StoreServiceRequestRequest $request)
    {
        $user = $request->user();

        // 1. Validasi kepemilikan kendaraan
        $vehicle = Vehicle::find($request->vehicle_id);
        if ($vehicle->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki izin menggunakan kendaraan ini untuk membuat order.',
            ], 403);
        }

        // 1b. Validasi bengkel pilihan (opsional): harus mitra aktif yang sudah disetujui
        $preferredMitra = null;
        if ($request->filled('preferred_mitra_id')) {
            $preferredMitra = User::with('latestVerification')->find((int) $request->preferred_mitra_id);
            if (
                ! $preferredMitra ||
                $preferredMitra->role !== 'mitra' ||
                ! $preferredMitra->is_active ||
                $preferredMitra->latestVerification?->verification_status !== 'approved'
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Bengkel mitra yang dipilih belum terverifikasi atau sedang tidak aktif.',
                    'errors' => [
                        'preferred_mitra_id' => ['Bengkel mitra yang dipilih belum terverifikasi atau sedang tidak aktif.'],
                    ],
                ], 422);
            }

            if (! $preferredMitra->is_online) {
                return response()->json([
                    'success' => false,
                    'message' => 'Bengkel mitra yang dipilih sedang offline. Pilih bengkel lain atau cari montir terdekat.',
                    'errors' => [
                        'preferred_mitra_id' => ['Bengkel mitra yang dipilih sedang offline.'],
                    ],
                ], 422);
            }
        }

        // 2. Simpan foto kendala (opsional)
        $photoPath = null;
        if ($request->hasFile('problem_photo')) {
            $file = $request->file('problem_photo');
            $extension = $file->extension() ?: 'jpg';
            $fileName = "problem_{$user->id}_" . time() . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
            $photoPath = $file->storeAs('problem_photos', $fileName, 'public');
        }

        // 3. Database Transaction: Cek order aktif + Batalkan pencarian lama + Generate sequence + Insert order
        try {
            $txResult = DB::transaction(function () use ($user, $vehicle, $request, $photoPath, $preferredMitra) {
            // Cegah double active order pada pengendara (termasuk multi-device)
            $ongoingOrder = ServiceRequest::where('user_id', $user->id)
                ->whereHas('activeStatusLog', fn ($q) => $q->whereIn('status', [
                    'diterima',
                    'menuju_lokasi',
                    'tiba',
                    'inspeksi',
                    'menunggu_pembayaran',
                ]))
                ->lockForUpdate()
                ->first();

            if ($ongoingOrder) {
                return ['conflict' => $ongoingOrder];
            }

            // Cegah order mencari_montir menumpuk di radar mitra saat user memesan ulang
            $staleSearchingOrders = ServiceRequest::where('user_id', $user->id)
                ->whereNull('mitra_id')
                ->whereHas('activeStatusLog', fn ($q) => $q->where('status', 'mencari_montir'))
                ->lockForUpdate()
                ->get();

            foreach ($staleSearchingOrders as $staleOrder) {
                $staleReason = 'Digantikan oleh pesanan darurat terbaru.';
                ServiceStatusLog::where('service_request_id', $staleOrder->id)
                    ->where('is_active', true)
                    ->update(['is_active' => false]);

                ServiceStatusLog::create([
                    'service_request_id' => $staleOrder->id,
                    'status' => 'dibatalkan',
                    'is_active' => true,
                    'status_at' => now(),
                    'notes' => $staleReason,
                ]);

                $staleOrder->update(['cancellation_reason' => $staleReason]);
            }

            $todayStr = now()->format('Ymd');
            $prefix = "MGN-{$todayStr}-";

            // Kunci baris terakhir hari ini dengan lockForUpdate untuk mencegah nomor urut bentrok
            $latestToday = ServiceRequest::where('service_code', 'like', "{$prefix}%")
                ->orderBy('id', 'desc')
                ->lockForUpdate()
                ->first();

            $sequence = 1;
            if ($latestToday && preg_match('/-(\d{4})$/', $latestToday->service_code, $matches)) {
                $sequence = (int) $matches[1] + 1;
            }
            $serviceCode = sprintf('%s%04d', $prefix, $sequence);

            $order = ServiceRequest::create([
                'service_code' => $serviceCode,
                'user_id' => $user->id,
                'mitra_id' => null,
                'preferred_mitra_id' => $preferredMitra?->id,
                'vehicle_id' => $vehicle->id,
                'problem_type' => $request->problem_type,
                'problem_description' => $request->problem_description,
                'problem_photo' => $photoPath,
                'diagnosis' => null,
                'inspection_photo' => null,
                'pickup_address' => $request->pickup_address,
                'pickup_latitude' => $request->pickup_latitude,
                'pickup_longitude' => $request->pickup_longitude,
                'call_fee' => 0,
                'service_fee' => 0,
                'total_amount' => 0,
                'cancellation_reason' => null,
            ]);

            $initialNote = $preferredMitra
                ? 'Pesanan baru dibuat dan diprioritaskan ke bengkel ' . ($preferredMitra->workshop_name ?: $preferredMitra->name) . '.'
                : 'Pesanan baru dibuat, sistem sedang mencari montir bengkel terdekat.';

            // Status awal wajib 'mencari_montir' dengan is_active=true
            ServiceStatusLog::create([
                'service_request_id' => $order->id,
                'status' => 'mencari_montir',
                'is_active' => true,
                'status_at' => now(),
                'notes' => $initialNote,
            ]);

                return ['order' => $order];
            });
        } catch (\Throwable $e) {
            if ($photoPath) {
                Storage::disk('public')->delete($photoPath);
            }
            throw $e;
        }

        if (isset($txResult['conflict'])) {
            if ($photoPath) {
                Storage::disk('public')->delete($photoPath);
            }
            $ongoingOrder = $txResult['conflict'];

            return response()->json([
                'success' => false,
                'message' => "Anda masih memiliki pesanan aktif ({$ongoingOrder->service_code}). Selesaikan atau batalkan pesanan tersebut terlebih dahulu.",
                'data' => [
                    'active_order_id' => $ongoingOrder->id,
                    'service_code' => $ongoingOrder->service_code,
                ],
            ], 409);
        }

        $serviceRequest = $txResult['order'];
        $serviceRequest->load([
            'vehicle',
            'preferredMitra:id,name,phone,workshop_name,workshop_address,latitude,longitude',
            'activeStatusLog',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Pesanan servis darurat berhasil dibuat. Mencari montir terdekat...',
            'data' => $serviceRequest,
        ], 201);
    }

    /**
     * Tampilkan detail pesanan lengkap beserta riwayat log status, nota rincian, bayar & ulasan.
     */
    public function show(Request $request, $id)
    {
        $user = $request->user();

        $order = ServiceRequest::with([
            'user:id,name,phone,email',
            'vehicle',
            'mitra:id,name,phone,workshop_name,workshop_address,latitude,longitude,bank_name,bank_account_number,bank_account_holder,qris_image',
            'preferredMitra:id,name,phone,workshop_name,workshop_address,latitude,longitude,is_active,is_online',
            'preferredMitra.latestVerification',
            'serviceItems',
            'activeStatusLog',
            'statusLogs' => fn($q) => $q->orderBy('status_at', 'desc')->orderBy('id', 'desc'),
            'payment',
            'review',
        ])->findOrFail($id);

        // Otorisasi: Hanya pemilik order (user_id) atau mitra yang menangani (mitra_id) yang boleh melihat
        if ($order->user_id !== $user->id && $order->mitra_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki hak akses untuk melihat pesanan ini.',
            ], 403);
        }

        $isSearching = $order->mitra_id === null
            && $order->activeStatusLog?->status === 'mencari_montir';
        $declinedIds = $isSearching
            ? Cache::get("order_declined_mitras_{$order->id}", [])
            : [];
        $allMitrasDeclined = $isSearching
            && (bool) Cache::get("order_all_mitras_declined_{$order->id}", false);
        $lastDeclineReason = $isSearching
            ? Cache::get("order_last_decline_reason_{$order->id}")
            : null;
        $isBroadcastFallback = $isSearching
            && $order->preferred_mitra_id !== null
            && ! $order->isPreferredMitraExclusiveActive($declinedIds);

        $order->setAttribute('all_mitras_declined', $allMitrasDeclined);
        $order->setAttribute('last_decline_reason', $lastDeclineReason);
        $order->setAttribute('is_broadcast_fallback', $isBroadcastFallback);

        return response()->json([
            'success' => true,
            'message' => 'Detail pesanan berhasil dimuat.',
            'data' => $order,
        ], 200);
    }

    /**
     * Pengendara membatalkan pesanan darurat sebelum tahap inspeksi/pembayaran.
     */
    public function cancel(Request $request, $id)
    {
        $user = $request->user();

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $reason = trim((string) ($validated['reason'] ?? ''));
        if ($reason === '') {
            $reason = 'Dibatalkan oleh pengendara.';
        }

        $result = DB::transaction(function () use ($id, $user, $reason) {
            $order = ServiceRequest::with(['activeStatusLog'])
                ->lockForUpdate()
                ->findOrFail($id);

            if ($order->user_id !== $user->id) {
                return [
                    'status' => 403,
                    'response' => [
                        'success' => false,
                        'message' => 'Anda tidak memiliki hak akses untuk membatalkan pesanan ini.',
                    ],
                ];
            }

            $currentStatus = $order->activeStatusLog?->status;
            $cancellable = ['mencari_montir', 'diterima', 'menuju_lokasi', 'tiba'];

            if (!in_array($currentStatus, $cancellable, true)) {
                return [
                    'status' => 422,
                    'response' => [
                        'success' => false,
                        'message' => 'Pesanan pada tahap ini tidak dapat dibatalkan oleh pengendara.',
                    ],
                ];
            }

            ServiceStatusLog::where('service_request_id', $order->id)
                ->where('is_active', true)
                ->update(['is_active' => false]);

            ServiceStatusLog::create([
                'service_request_id' => $order->id,
                'status' => 'dibatalkan',
                'is_active' => true,
                'status_at' => now(),
                'notes' => $reason,
            ]);

            $order->update(['cancellation_reason' => $reason]);
            $order->load([
                'vehicle',
                'mitra:id,name,phone,workshop_name,workshop_address,latitude,longitude',
                'activeStatusLog',
            ]);

            return [
                'status' => 200,
                'response' => [
                    'success' => true,
                    'message' => 'Pesanan darurat berhasil dibatalkan.',
                    'data' => $order,
                ],
            ];
        });

        return response()->json($result['response'], $result['status']);
    }

    /**
     * Pelanggan melakukan pembayaran tagihan pesanan servis.
     * Menggunakan FinancialService::splitPayment untuk otomatis membagi 10% platform & 90% mitra.
     */
    public function storePayment(StorePaymentRequest $request, $id)
    {
        $user = $request->user();

        // Normalisasi metode bayar (cash -> tunai agar sesuai check constraint database)
        $method = strtolower($request->payment_method);
        if ($method === 'cash') {
            $method = 'tunai';
        }

        $requiresConfirmation = in_array($method, ['qris', 'transfer_bank'], true);
        $uploadedProofPath = null;
        if ($request->hasFile('payment_proof')) {
            $file = $request->file('payment_proof');
            $safeExtension = $file->extension() ?: 'jpg';
            $fileName = "payment_proof_{$id}_" . time() . '_' . bin2hex(random_bytes(4)) . '.' . $safeExtension;
            $uploadedProofPath = $file->storeAs('payment_proofs', $fileName, 'public');
        }

        try {
            $result = DB::transaction(function () use ($id, $user, $method, $requiresConfirmation, $uploadedProofPath) {
                $order = ServiceRequest::with(['activeStatusLog', 'payment', 'mitra'])
                    ->lockForUpdate()
                    ->findOrFail($id);

            // Otorisasi: hanya pemilik pesanan (pelanggan) yang berhak bayar
            if ($order->user_id !== $user->id) {
                return [
                    'status' => 403,
                    'response' => [
                        'success' => false,
                        'message' => 'Anda tidak memiliki hak akses untuk melakukan pembayaran pesanan ini.',
                    ],
                ];
            }

            // Validasi: Cegah pembayaran ganda hanya bila status sudah paid atau sedang menunggu konfirmasi
            // (record pending/failed boleh diperbarui agar tidak deadlock 409).
            if ($order->payment()->where('payment_status', 'paid')->exists()) {
                return [
                    'status' => 409,
                    'response' => [
                        'success' => false,
                        'message' => 'Pesanan ini sudah dibayar sebelumnya.',
                    ],
                ];
            }

            if ($order->payment()->where('payment_status', 'pending_confirmation')->exists()) {
                return [
                    'status' => 409,
                    'response' => [
                        'success' => false,
                        'message' => 'Bukti pembayaran sudah dikirim dan sedang menunggu konfirmasi montir.',
                    ],
                ];
            }

            // Validasi: Status harus menunggu_pembayaran
            $currentStatus = $order->activeStatusLog?->status;
            if ($currentStatus !== 'menunggu_pembayaran') {
                return [
                    'status' => 422,
                    'response' => [
                        'success' => false,
                        'message' => 'Pembayaran hanya dapat dilakukan saat pesanan berada dalam status menunggu pembayaran.',
                    ],
                ];
            }

            if ((float) $order->total_amount <= 0) {
                return [
                    'status' => 422,
                    'response' => [
                        'success' => false,
                        'message' => 'Total tagihan belum ditentukan atau bernilai 0.',
                    ],
                ];
            }

            if ($method === 'qris' && trim((string) ($order->mitra?->qris_image ?? '')) === '') {
                return [
                    'status' => 422,
                    'response' => [
                        'success' => false,
                        'message' => 'QRIS bengkel belum tersedia. Silakan pilih metode pembayaran lain.',
                    ],
                ];
            }

            if ($method === 'transfer_bank' && trim((string) ($order->mitra?->bank_account_number ?? '')) === '') {
                return [
                    'status' => 422,
                    'response' => [
                        'success' => false,
                        'message' => 'Nomor rekening bengkel belum tersedia. Silakan pilih metode pembayaran lain.',
                    ],
                ];
            }

            $totalAmount = (float) $order->total_amount;
            $split = FinancialService::splitPayment($totalAmount);

            $paymentRecord = Payment::updateOrCreate(
                ['service_request_id' => $order->id],
                [
                    'payment_method' => $method,
                    'payment_status' => $requiresConfirmation ? 'pending_confirmation' : 'paid',
                    'payment_proof' => $uploadedProofPath ?? $order->payment?->payment_proof,
                    'amount' => $split['amount'],
                    'platform_fee' => $split['platform_fee'],
                    'mitra_earnings' => $split['mitra_earnings'],
                    'paid_at' => $requiresConfirmation ? null : now(),
                ]
            );

            if ($requiresConfirmation) {
                return [
                    'status' => 201,
                    'response' => [
                        'success' => true,
                        'message' => 'Bukti pembayaran berhasil dikirim. Menunggu konfirmasi montir.',
                        'data' => $paymentRecord,
                    ],
                ];
            }

            // Metode tunai: langsung lunas dan pindahkan status order ke 'selesai'
            ServiceStatusLog::where('service_request_id', $order->id)
                ->where('is_active', true)
                ->update(['is_active' => false]);

            ServiceStatusLog::create([
                'service_request_id' => $order->id,
                'status' => 'selesai',
                'is_active' => true,
                'status_at' => now(),
                'notes' => 'Pembayaran lunas via ' . strtoupper($method) . '. Pesanan servis telah selesai.',
            ]);

            return [
                'status' => 201,
                'response' => [
                    'success' => true,
                    'message' => 'Pembayaran berhasil diproses. Pesanan servis telah selesai.',
                    'data' => $paymentRecord,
                ],
            ];
            });
        } catch (\Throwable $e) {
            if ($uploadedProofPath) {
                Storage::disk('public')->delete($uploadedProofPath);
            }
            throw $e;
        }

        if ($result['status'] >= 400 && $uploadedProofPath) {
            Storage::disk('public')->delete($uploadedProofPath);
        }

        return response()->json($result['response'], $result['status']);
    }

    /**
     * Pelanggan memberikan ulasan & rating bintang untuk pesanan yang telah selesai.
     */
    public function storeReview(StoreReviewRequest $request, $id)
    {
        $user = $request->user();
        $order = ServiceRequest::with(['activeStatusLog', 'review'])->findOrFail($id);

        // Otorisasi: hanya pemilik order yang berhak mengulas
        if ($order->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki hak akses untuk memberikan ulasan pada pesanan ini.',
            ], 403);
        }

        // Validasi: Status order harus selesai
        $currentStatus = $order->activeStatusLog?->status;
        if ($currentStatus !== 'selesai') {
            return response()->json([
                'success' => false,
                'message' => 'Ulasan hanya dapat diberikan setelah pesanan berstatus selesai.',
            ], 422);
        }

        // Validasi: Maksimal 1 ulasan per order (409 Conflict jika sudah diulas)
        if ($order->review()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Anda sudah memberikan ulasan untuk pesanan ini sebelumnya.',
            ], 409);
        }

        $review = Review::create([
            'service_request_id' => $order->id,
            'user_id' => $user->id,
            'rating' => $request->rating,
            'comment' => $request->comment,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Ulasan kepuasan layanan berhasil disimpan.',
            'data' => $review,
        ], 201);
    }
}
