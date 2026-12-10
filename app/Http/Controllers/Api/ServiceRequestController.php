<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StorePaymentRequest;
use App\Http\Requests\Api\StoreReviewRequest;
use App\Http\Requests\Api\StoreServiceRequestRequest;
use App\Jobs\OptimizeUploadedImageJob;
use App\Models\OrderMessage;
use App\Models\Payment;
use App\Models\Review;
use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\CallFeePricingService;
use App\Services\CommissionBillingService;
use App\Services\FcmService;
use App\Services\FinancialService;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
                'mitra:id,name,phone,workshop_name,workshop_address,latitude,longitude,bank_name,bank_account_number,bank_account_holder,qris_image,profile_photo',
                'preferredMitra:id,name,phone,workshop_name,workshop_address,latitude,longitude,profile_photo',
                'activeStatusLog',
                'statusLogs' => fn($q) => $q->reorder('status_at', 'desc')->orderBy('id', 'desc'),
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

            if (CommissionBillingService::hasOverdueInvoice($preferredMitra)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Bengkel mitra yang dipilih sedang tidak dapat menerima pesanan. Pilih bengkel lain atau cari montir terdekat.',
                    'errors' => [
                        'preferred_mitra_id' => ['Bengkel mitra yang dipilih sedang tidak dapat menerima pesanan.'],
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
        $txResult = null;
        $maxSequenceAttempts = 5;

        try {
            for ($attempt = 1; $attempt <= $maxSequenceAttempts; $attempt++) {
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

                        // Serialisasi alokasi nomor urut harian pada PostgreSQL agar aman
                        // meski 0 baris tersedia (order pertama hari itu) atau beban serentak.
                        if (DB::getDriverName() === 'pgsql') {
                            DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('mogokin:service_code:' . $todayStr)]);
                        }

                        $latestToday = ServiceRequest::where('service_code', 'like', "{$prefix}%")
                            ->orderBy('id', 'desc')
                            ->lockForUpdate()
                            ->first();

                        $sequence = 1;
                        if ($latestToday && preg_match('/-(\d{4})$/', $latestToday->service_code, $matches)) {
                            $sequence = (int) $matches[1] + 1;
                        }
                        $serviceCode = sprintf('%s%04d', $prefix, $sequence);

                        $pricingConfig = CallFeePricingService::getConfig();
                        $initialCallFee = $preferredMitra
                            ? CallFeePricingService::calculateFromCoords(
                                $preferredMitra->latitude !== null ? (float) $preferredMitra->latitude : null,
                                $preferredMitra->longitude !== null ? (float) $preferredMitra->longitude : null,
                                (float) $request->pickup_latitude,
                                (float) $request->pickup_longitude,
                                $pricingConfig
                            )['call_fee']
                            : $pricingConfig['base_fee'];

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
                            'call_fee' => $initialCallFee,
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
                    break;
                } catch (UniqueConstraintViolationException|QueryException $e) {
                    $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
                    $isServiceCodeCollision = ($e instanceof UniqueConstraintViolationException || in_array($sqlState, ['23505', '23000'], true))
                        && str_contains(strtolower($e->getMessage()), 'service_code');

                    if (! $isServiceCodeCollision || $attempt >= $maxSequenceAttempts) {
                        throw $e;
                    }
                }
            }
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
        if ($photoPath) {
            OptimizeUploadedImageJob::dispatch('public', $photoPath);
        }
        $serviceRequest->load([
            'vehicle',
            'preferredMitra:id,name,phone,workshop_name,workshop_address,latitude,longitude,profile_photo',
            'activeStatusLog',
        ]);

        $this->notifyMitrasForIncomingOrder($serviceRequest, $preferredMitra);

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
            'user:id,name,phone,email,profile_photo',
            'vehicle',
            'mitra:id,name,phone,workshop_name,workshop_address,latitude,longitude,bank_name,bank_account_number,bank_account_holder,qris_image,profile_photo',
            'preferredMitra:id,name,phone,workshop_name,workshop_address,latitude,longitude,is_active,is_online,profile_photo',
            'preferredMitra.latestVerification',
            'serviceItems',
            'activeStatusLog',
            'statusLogs' => fn($q) => $q->reorder('status_at', 'desc')->orderBy('id', 'desc'),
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

        $unreadMessagesCount = OrderMessage::where('service_request_id', $order->id)
            ->where('sender_id', '!=', $user->id)
            ->whereNull('read_at')
            ->count();

        $order->setAttribute('all_mitras_declined', $allMitrasDeclined);
        $order->setAttribute('last_decline_reason', $lastDeclineReason);
        $order->setAttribute('is_broadcast_fallback', $isBroadcastFallback);
        $order->setAttribute('unread_messages_count', (int) $unreadMessagesCount);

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
                'mitra:id,name,phone,workshop_name,workshop_address,latitude,longitude,profile_photo',
                'activeStatusLog',
            ]);

            return [
                'status' => 200,
                'order' => $order,
                'response' => [
                    'success' => true,
                    'message' => 'Pesanan darurat berhasil dibatalkan.',
                    'data' => $order,
                ],
            ];
        });

        if (($result['status'] ?? 500) === 200 && isset($result['order'])) {
            /** @var ServiceRequest $cancelledOrder */
            $cancelledOrder = $result['order'];
            if ($cancelledOrder->mitra_id) {
                try {
                    $mitra = User::find($cancelledOrder->mitra_id);
                    if ($mitra) {
                        app(FcmService::class)->sendToUser(
                            $mitra,
                            'Pesanan Dibatalkan Pengendara',
                            "Pesanan {$cancelledOrder->service_code} dibatalkan pengendara: {$reason}",
                            [
                                'type' => 'order_cancelled_mitra',
                                'service_request_id' => (string) $cancelledOrder->id,
                                'service_code' => (string) $cancelledOrder->service_code,
                                'reason' => (string) $reason,
                                'channel_id' => FcmService::CHANNEL_GENERAL,
                            ]
                        );
                    }
                } catch (\Throwable $e) {
                    Log::warning("Gagal mengirim notifikasi FCM pembatalan ke mitra order [{$cancelledOrder->id}]: ".$e->getMessage());
                }
            }
        }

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
                        'message' => 'Permintaan konfirmasi pembayaran sudah dikirim dan sedang menunggu konfirmasi montir.',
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
                $pendingMessage = $uploadedProofPath !== null
                    ? 'Bukti pembayaran berhasil dikirim. Menunggu konfirmasi montir.'
                    : 'Permintaan konfirmasi pembayaran berhasil dikirim. Menunggu konfirmasi montir.';

                return [
                    'status' => 201,
                    'order_id' => $order->id,
                    'mitra_id' => $order->mitra_id,
                    'service_code' => $order->service_code,
                    'amount' => $split['amount'],
                    'has_proof' => $uploadedProofPath !== null,
                    'response' => [
                        'success' => true,
                        'message' => $pendingMessage,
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
                'notes' => 'Pembayaran lunas via ' . Payment::methodLabel($method) . '. Pesanan servis telah selesai.',
            ]);

            return [
                'status' => 201,
                'order_id' => $order->id,
                'mitra_id' => $order->mitra_id,
                'service_code' => $order->service_code,
                'amount' => $split['amount'],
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

        if (($result['status'] ?? 500) === 201 && ! empty($result['mitra_id'])) {
            try {
                $mitra = User::find($result['mitra_id']);
                if ($mitra) {
                    $amount = (float) ($result['amount'] ?? 0);
                    $formatted = number_format($amount, 0, ',', '.');
                    $methodLabel = Payment::methodLabel($method);
                    $hasProof = (bool) ($result['has_proof'] ?? false);
                    $title = $requiresConfirmation
                        ? ($hasProof ? 'Bukti Pembayaran Diterima' : 'Konfirmasi Pembayaran Masuk')
                        : 'Pembayaran Tunai Diterima';
                    $body = $requiresConfirmation
                        ? ($hasProof
                            ? "Pengendara mengunggah bukti bayar ({$methodLabel}) untuk {$result['service_code']} sebesar Rp {$formatted}. Segera konfirmasi lunas."
                            : "Pengendara menyatakan telah membayar ({$methodLabel}) untuk {$result['service_code']} sebesar Rp {$formatted}. Cek mutasi lalu konfirmasi lunas.")
                        : "Pengendara membayar tunai untuk {$result['service_code']} sebesar Rp {$formatted}. Pesanan selesai.";

                    app(FcmService::class)->sendToUser(
                        $mitra,
                        $title,
                        $body,
                        [
                            'type' => 'payment_submitted',
                            'service_request_id' => (string) $result['order_id'],
                            'service_code' => (string) ($result['service_code'] ?? ''),
                            'payment_method' => (string) $method,
                            'payment_status' => $requiresConfirmation ? 'pending_confirmation' : 'paid',
                            'amount' => (string) $amount,
                            'amount_formatted' => "Rp {$formatted}",
                            'channel_id' => FcmService::CHANNEL_GENERAL,
                        ]
                    );
                }
            } catch (\Throwable $e) {
                Log::warning("Gagal mengirim notifikasi FCM pembayaran order [{$result['order_id']}]: ".$e->getMessage());
            }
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

        $completedAt = $order->activeStatusLog?->status_at;
        if (! $completedAt || now()->greaterThan($completedAt->copy()->addHours(24))) {
            return response()->json([
                'success' => false,
                'message' => 'Batas waktu ulasan adalah 24 jam setelah pesanan selesai.',
            ], 422);
        }

        $review = Review::create([
            'service_request_id' => $order->id,
            'user_id' => $user->id,
            'rating' => $request->rating,
            'comment' => $request->comment,
        ]);

        if ($order->mitra_id) {
            try {
                $mitra = User::find($order->mitra_id);
                if ($mitra) {
                    app(FcmService::class)->sendToUser(
                        $mitra,
                        'Ulasan Baru Diterima',
                        "Pelanggan memberi rating {$review->rating}/5 untuk pesanan {$order->service_code}.",
                        [
                            'type' => 'review_received',
                            'service_request_id' => (string) $order->id,
                            'service_code' => (string) $order->service_code,
                            'rating' => (string) $review->rating,
                            'channel_id' => FcmService::CHANNEL_GENERAL,
                        ]
                    );
                }
            } catch (\Throwable $e) {
                Log::warning("Gagal mengirim notifikasi FCM ulasan order [{$order->id}]: ".$e->getMessage());
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Ulasan kepuasan layanan berhasil disimpan.',
            'data' => $review,
        ], 201);
    }

    /**
     * Pelanggan mengubah ulasan & rating bintang dalam batas waktu maksimal 24 jam (2x12 jam).
     */
    public function updateReview(StoreReviewRequest $request, $id)
    {
        $user = $request->user();
        $order = ServiceRequest::with(['activeStatusLog', 'review'])->findOrFail($id);

        if ($order->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki hak akses untuk mengubah ulasan pada pesanan ini.',
            ], 403);
        }

        if ($order->activeStatusLog?->status !== 'selesai') {
            return response()->json([
                'success' => false,
                'message' => 'Ulasan hanya dapat diubah untuk pesanan yang telah selesai.',
            ], 422);
        }

        $review = $order->review;
        if (! $review) {
            return response()->json([
                'success' => false,
                'message' => 'Ulasan belum ditemukan untuk pesanan ini.',
            ], 404);
        }

        $completedAt = $order->activeStatusLog?->status_at ?? $review->created_at;
        if (! $completedAt || now()->greaterThan($completedAt->copy()->addHours(24))) {
            return response()->json([
                'success' => false,
                'message' => 'Batas waktu edit ulasan adalah 24 jam setelah pesanan selesai.',
            ], 422);
        }

        $review->update([
            'rating' => $request->rating,
            'comment' => $request->comment,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Ulasan berhasil diperbarui.',
            'data' => $review->fresh(),
        ], 200);
    }

    /**
     * Kirim push FCM incoming_order ke mitra pilihan atau broadcast ke mitra online terverifikasi dalam radius 15 km.
     */
    private function notifyMitrasForIncomingOrder(ServiceRequest $order, ?User $preferredMitra): void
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

            if ($preferredMitra) {
                $distanceKm = ($pickupLat !== null && $pickupLng !== null && $preferredMitra->latitude !== null && $preferredMitra->longitude !== null)
                    ? $this->haversineKm($pickupLat, $pickupLng, (float) $preferredMitra->latitude, (float) $preferredMitra->longitude)
                    : null;

                $fcmService->sendToUser(
                    $preferredMitra,
                    'Pesanan Darurat Khusus Bengkel Anda',
                    "{$problemLabel} di {$pickupAddress} ({$order->service_code}). Segera buka aplikasi untuk menerima.",
                    $this->withDistanceAndEta($basePayload, $distanceKm)
                );

                return;
            }

            $radiusKm = 15.0;

            $candidates = User::query()
                ->where('role', 'mitra')
                ->where('is_active', true)
                ->where('is_online', true)
                ->whereNotNull('latitude')
                ->whereNotNull('longitude')
                ->whereHas('latestVerification', fn ($q) => $q->where('verification_status', 'approved'))
                ->get();

            foreach ($candidates as $mitra) {
                $distance = null;
                if ($pickupLat !== null && $pickupLng !== null) {
                    $distance = $this->haversineKm(
                        $pickupLat,
                        $pickupLng,
                        (float) $mitra->latitude,
                        (float) $mitra->longitude
                    );
                    if ($distance > $radiusKm) {
                        continue;
                    }
                }

                $fcmService->sendToUser(
                    $mitra,
                    'Pesanan Darurat Baru',
                    "{$problemLabel} di {$pickupAddress} ({$order->service_code}). Segera buka aplikasi untuk menerima.",
                    $this->withDistanceAndEta($basePayload, $distance)
                );
            }
        } catch (\Throwable $e) {
            Log::warning("Gagal mengirim notifikasi FCM order baru [{$order->id}]: ".$e->getMessage());
        }
    }

    /**
     * @param  array<string, string>  $payload
     * @return array<string, string>
     */
    private function withDistanceAndEta(array $payload, ?float $distanceKm): array
    {
        if ($distanceKm === null) {
            return array_merge($payload, [
                'distance_km' => '',
                'eta_minutes' => '',
            ]);
        }

        $etaMinutes = max(1, (int) ceil(($distanceKm / 25.0) * 60));

        return array_merge($payload, [
            'distance_km' => number_format($distanceKm, 1, '.', ''),
            'eta_minutes' => (string) $etaMinutes,
        ]);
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
}
