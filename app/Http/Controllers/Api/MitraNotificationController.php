<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MitraCommissionInvoice;
use App\Models\OrderMessage;
use App\Models\Payment;
use App\Models\Review;
use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Verification;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class MitraNotificationController extends Controller
{
    private const PROBLEM_LABELS = [
        'ban_bocor' => 'Ban Bocor',
        'aki_mati' => 'Aki Mati',
        'mesin_mogok' => 'Mesin Mogok',
        'overheat' => 'Panas Berlebih',
        'lainnya' => 'Masalah Lainnya',
    ];

    /**
     * GET /api/mitra/notifications
     * Daftar notifikasi terbaru untuk mitra beserta jumlah yang belum dibaca.
     */
    public function index(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'mitra') {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Endpoint ini hanya untuk mitra.',
            ], 403);
        }

        $items = $this->buildNotifications($user);
        $unreadCount = collect($items)->where('is_read', false)->count();

        return response()->json([
            'success' => true,
            'message' => 'Daftar notifikasi mitra berhasil dimuat.',
            'data' => [
                'unread_count' => $unreadCount,
                'read_at' => $user->notifications_read_at?->toIso8601String(),
                'notifications' => $items,
            ],
        ], 200);
    }

    /**
     * PATCH /api/mitra/notifications/read
     * Tandai notifikasi mitra sebagai sudah dibaca.
     */
    public function markRead(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'mitra') {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Endpoint ini hanya untuk mitra.',
            ], 403);
        }

        $notificationId = $request->input('notification_id');
        if (is_string($notificationId) && trim($notificationId) !== '') {
            $cacheKey = $this->readIdsCacheKey($user->id);
            $readIds = Cache::get($cacheKey, []);
            if (! in_array($notificationId, $readIds, true)) {
                $readIds[] = $notificationId;
                Cache::put($cacheKey, $readIds, now()->addDays(30));
            }
        } else {
            $readAt = now();
            $user->forceFill(['notifications_read_at' => $readAt])->save();
            Cache::forget($this->readIdsCacheKey($user->id));
        }

        $freshUser = $user->fresh();
        $items = $this->buildNotifications($freshUser);
        $unreadCount = collect($items)->where('is_read', false)->count();

        return response()->json([
            'success' => true,
            'message' => 'Notifikasi mitra telah ditandai terbaca.',
            'data' => [
                'unread_count' => $unreadCount,
                'read_at' => $freshUser->notifications_read_at?->toIso8601String(),
            ],
        ], 200);
    }

    private function readIdsCacheKey(int $userId): string
    {
        return "mitra_read_notification_ids_{$userId}";
    }

    /**
     * Bangun feed notifikasi mitra dari data aktual (order masuk, pembayaran,
     * perubahan status order mitra, dan status verifikasi bengkel).
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildNotifications(User $user): array
    {
        $readAt = $user->notifications_read_at;
        $readIds = Cache::get($this->readIdsCacheKey($user->id), []);
        $entries = [];

        $makeEntry = function (
            string $id,
            string $type,
            string $category,
            string $title,
            string $body,
            ?Carbon $timestamp,
            ?int $serviceRequestId = null,
            ?string $serviceCode = null,
            ?string $orderStatus = null,
            ?int $invoiceId = null
        ) use ($readAt, $readIds): array {
            $at = $timestamp ?? now();
            $isRead = in_array($id, $readIds, true)
                || ($readAt !== null && $at->lte($readAt));

            return [
                'id' => $id,
                'type' => $type,
                'category' => $category,
                'title' => $title,
                'body' => $body,
                'order_id' => $serviceRequestId !== null ? (string) $serviceRequestId : null,
                'service_request_id' => $serviceRequestId !== null ? (string) $serviceRequestId : null,
                'service_code' => $serviceCode,
                'order_status' => $orderStatus,
                'invoice_id' => $invoiceId !== null ? (string) $invoiceId : null,
                'is_read' => $isRead,
                'is_unread' => ! $isRead,
                'created_at' => $at->toIso8601String(),
                '_sort_ts' => $at->getTimestamp(),
            ];
        };

        // 1. Order masuk terbuka (mencari_montir dalam 60 menit terakhir, mitra online, tidak overdue, & dalam radius 15 km)
        $latestVerification = $user->latestVerification;
        $canReceiveIncoming = $latestVerification
            && $latestVerification->verification_status === 'approved'
            && (bool) $user->is_online
            && ! \App\Services\CommissionBillingService::hasOverdueInvoice($user);

        if ($canReceiveIncoming) {
            $mitraLat = $user->latitude !== null ? (float) $user->latitude : null;
            $mitraLng = $user->longitude !== null ? (float) $user->longitude : null;
            $radiusKm = 15.0;

            $incomingOrders = ServiceRequest::whereNull('mitra_id')
                ->whereHas('activeStatusLog', function ($q) {
                    $q->where('status', 'mencari_montir')
                        ->where('status_at', '>=', now()->subMinutes(60));
                })
                ->with([
                    'activeStatusLog',
                    'user:id,name',
                    'preferredMitra:id,is_active,is_online',
                    'preferredMitra.latestVerification',
                ])
                ->latest('id')
                ->take(10)
                ->get()
                ->reject(function ($order) use ($user, $mitraLat, $mitraLng, $radiusKm) {
                    $declinedIds = Cache::get("order_declined_mitras_{$order->id}", []);

                    if (in_array($user->id, $declinedIds, true)) {
                        return true;
                    }

                    if (
                        $order->isPreferredMitraExclusiveActive($declinedIds)
                        && (int) $order->preferred_mitra_id !== (int) $user->id
                    ) {
                        return true;
                    }

                    // Untuk broadcast terbuka (bukan bengkel pilihan), terapkan filter radius 15 km
                    if (
                        (int) $order->preferred_mitra_id !== (int) $user->id
                        && $mitraLat !== null
                        && $mitraLng !== null
                        && $order->pickup_latitude !== null
                        && $order->pickup_longitude !== null
                    ) {
                        $distanceKm = $this->haversineKm(
                            $mitraLat,
                            $mitraLng,
                            (float) $order->pickup_latitude,
                            (float) $order->pickup_longitude
                        );
                        if ($distanceKm > $radiusKm) {
                            return true;
                        }
                    }

                    return false;
                });

            foreach ($incomingOrders as $order) {
                $problemLabel = self::PROBLEM_LABELS[$order->problem_type] ?? 'Kendala Kendaraan';
                $address = $order->pickup_address ?: 'Lokasi pengendara';
                $at = $order->activeStatusLog?->status_at ?? $order->created_at;

                $entries[] = $makeEntry(
                    "order_incoming_{$order->id}",
                    'order_incoming',
                    'order',
                    "Order Masuk: {$problemLabel}",
                    "{$order->service_code} • {$address}",
                    $at ? Carbon::parse($at) : null,
                    $order->id,
                    $order->service_code,
                    'mencari_montir'
                );
            }
        }

        // 2. Pembayaran lunas & menunggu konfirmasi milik mitra
        $payments = Payment::whereIn('payment_status', ['paid', 'pending_confirmation'])
            ->whereHas('serviceRequest', function ($q) use ($user) {
                $q->where('mitra_id', $user->id);
            })
            ->with(['serviceRequest:id,service_code', 'serviceRequest.activeStatusLog'])
            ->orderByRaw('COALESCE(paid_at, updated_at, created_at) DESC')
            ->take(15)
            ->get();

        foreach ($payments as $payment) {
            $order = $payment->serviceRequest;
            $method = Payment::methodLabel($payment->payment_method);

            if ($payment->payment_status === 'pending_confirmation') {
                $amountFormatted = number_format((float) ($payment->amount ?? 0), 0, ',', '.');
                $at = $payment->updated_at ?? $payment->created_at;

                $entries[] = $makeEntry(
                    "payment_pending_{$payment->id}",
                    'payment_submitted',
                    'finance',
                    'Konfirmasi Pembayaran Masuk',
                    "Order {$order?->service_code} dibayar via {$method} (Rp{$amountFormatted}). Segera konfirmasi lunas.",
                    $at ? Carbon::parse($at) : null,
                    $order?->id,
                    $order?->service_code,
                    $order?->activeStatusLog?->status ?? 'menunggu_pembayaran'
                );
                continue;
            }

            $earningsFormatted = number_format((float) ($payment->mitra_earnings ?? 0), 0, ',', '.');
            $at = $payment->paid_at ?? $payment->updated_at ?? $payment->created_at;

            $entries[] = $makeEntry(
                "payment_{$payment->id}",
                'payment_received',
                'finance',
                'Pembayaran Diterima',
                "Order {$order?->service_code} lunas via {$method} • Pendapatan Rp{$earningsFormatted}",
                $at ? Carbon::parse($at) : null,
                $order?->id,
                $order?->service_code,
                $order?->activeStatusLog?->status
            );
        }

        // 3. Status penting pesanan milik mitra (diterima / dibatalkan)
        $statusLogs = ServiceStatusLog::whereIn('status', ['diterima', 'dibatalkan'])
            ->whereHas('serviceRequest', function ($q) use ($user) {
                $q->where('mitra_id', $user->id);
            })
            ->with(['serviceRequest:id,service_code,problem_type', 'serviceRequest.activeStatusLog'])
            ->latest('status_at')
            ->take(10)
            ->get();

        foreach ($statusLogs as $log) {
            $order = $log->serviceRequest;
            $isCancelled = $log->status === 'dibatalkan';
            $title = $isCancelled ? 'Pesanan Dibatalkan' : 'Pesanan Diterima';
            $cleanNotes = Payment::sanitizeNotes($log->notes);
            $body = $cleanNotes
                ?: ($isCancelled
                    ? "Order {$order?->service_code} dibatalkan."
                    : "Order {$order?->service_code} sedang ditangani.");
            $at = $log->status_at ?? $log->created_at;

            $entries[] = $makeEntry(
                "status_log_{$log->id}",
                $isCancelled ? 'order_cancelled' : 'order_accepted',
                'order',
                $title,
                $body,
                $at ? Carbon::parse($at) : null,
                $order?->id,
                $order?->service_code,
                $order?->activeStatusLog?->status ?? $log->status
            );
        }

        // 4. Riwayat status verifikasi bengkel
        $verifications = Verification::where('user_id', $user->id)
            ->latest('updated_at')
            ->take(5)
            ->get();

        foreach ($verifications as $verification) {
            $status = $verification->verification_status;
            if ($status === 'approved') {
                $title = 'Verifikasi Bengkel Disetujui';
                $body = 'Akun bengkel Anda telah terverifikasi dan siap menerima pesanan darurat.';
            } elseif ($status === 'rejected') {
                $title = 'Verifikasi Bengkel Ditolak';
                $reason = $verification->rejection_reason ?: 'Periksa kembali kelengkapan berkas legalitas Anda.';
                $body = "Alasan: {$reason}";
            } else {
                $title = 'Berkas Verifikasi Menunggu Tinjauan';
                $body = 'Dokumen bengkel Anda sedang dalam proses verifikasi oleh admin.';
            }
            $at = $verification->verified_at ?? $verification->updated_at ?? $verification->created_at;

            $entries[] = $makeEntry(
                "verification_{$verification->id}_{$status}",
                'verification_status',
                'account',
                $title,
                $body,
                $at ? Carbon::parse($at) : null
            );
        }

        $reviews = Review::whereHas('serviceRequest', function ($q) use ($user) {
            $q->where('mitra_id', $user->id);
        })
            ->with(['user:id,name', 'serviceRequest:id,service_code', 'serviceRequest.activeStatusLog'])
            ->latest('created_at')
            ->take(10)
            ->get();

        foreach ($reviews as $review) {
            $order = $review->serviceRequest;
            $customerName = $review->user?->name ?: 'Pelanggan';
            $commentSnippet = trim((string) $review->comment) !== ''
                ? ' • "' . Str::limit(trim((string) $review->comment), 70) . '"'
                : '';
            $at = $review->updated_at ?? $review->created_at;

            $entries[] = $makeEntry(
                "review_{$review->id}",
                'review_received',
                'account',
                "Ulasan Baru ★ {$review->rating}/5",
                "{$customerName} memberi rating {$review->rating} bintang pada order {$order?->service_code}{$commentSnippet}",
                $at ? Carbon::parse($at) : null,
                $order?->id,
                $order?->service_code,
                $order?->activeStatusLog?->status
            );
        }

        // 5b. Pesan chat belum terbaca dikelompokkan 1 entri per order
        $chatMessages = OrderMessage::where('sender_id', '!=', $user->id)
            ->whereNull('read_at')
            ->whereHas('serviceRequest', function ($q) use ($user) {
                $q->where('mitra_id', $user->id);
            })
            ->with([
                'serviceRequest:id,service_code',
                'serviceRequest.activeStatusLog',
                'sender:id,name',
            ])
            ->latest('created_at')
            ->latest('id')
            ->take(30)
            ->get();

        foreach ($chatMessages->groupBy('service_request_id')->take(10) as $group) {
            $latest = $group->first();
            $unreadMsgCount = $group->count();
            $order = $latest->serviceRequest;
            $senderName = $latest->sender?->name ?: 'Pelanggan';
            $snippet = Str::limit((string) $latest->body, 80);
            $body = $unreadMsgCount > 1
                ? "({$unreadMsgCount} pesan baru) {$snippet}"
                : $snippet;

            $entries[] = $makeEntry(
                "mitra_chat_order_{$order?->id}_{$latest->id}",
                'chat_message',
                'order',
                "Pesan Baru dari {$senderName}",
                $body,
                $latest->created_at ? Carbon::parse($latest->created_at) : null,
                $order?->id,
                $order?->service_code,
                $order?->activeStatusLog?->status
            );
        }

        $invoices = MitraCommissionInvoice::where('mitra_id', $user->id)
            ->latest('updated_at')
            ->take(10)
            ->get();

        foreach ($invoices as $invoice) {
            $amountFormatted = number_format((float) ($invoice->commission_amount ?? 0), 0, ',', '.');
            $dueDateStr = $invoice->due_date ? $invoice->due_date->format('d M Y') : '-';
            $isPaid = $invoice->status === MitraCommissionInvoice::STATUS_PAID;

            if ($isPaid) {
                $type = 'commission_settled';
                $title = 'Komisi Platform 10% Lunas';
                $body = "Tagihan komisi periode {$invoice->period_month} sebesar Rp{$amountFormatted} telah diverifikasi lunas.";
                $at = $invoice->paid_at ?? $invoice->updated_at ?? $invoice->created_at;
            } elseif ($invoice->status === MitraCommissionInvoice::STATUS_OVERDUE) {
                $type = 'commission_warning';
                $title = 'Tagihan Komisi 10% Melewati Jatuh Tempo';
                $body = "Komisi periode {$invoice->period_month} sebesar Rp{$amountFormatted} melewati jatuh tempo ({$dueDateStr}). Segera lunasi agar akun tidak terkunci.";
                $at = $invoice->updated_at ?? $invoice->created_at;
            } elseif ($invoice->status === MitraCommissionInvoice::STATUS_PENDING_REVIEW) {
                $type = 'commission_warning';
                $title = 'Bukti Komisi 10% Menunggu Verifikasi';
                $body = "Bukti transfer komisi periode {$invoice->period_month} sebesar Rp{$amountFormatted} sedang ditinjau admin.";
                $at = $invoice->proof_uploaded_at ?? $invoice->updated_at ?? $invoice->created_at;
            } else {
                $type = 'commission_warning';
                $title = 'Tagihan Komisi Platform 10%';
                $body = "Tagihan komisi periode {$invoice->period_month} sebesar Rp{$amountFormatted} jatuh tempo {$dueDateStr}.";
                $at = $invoice->updated_at ?? $invoice->created_at;
            }

            $entries[] = $makeEntry(
                "commission_{$invoice->id}_{$invoice->status}",
                $type,
                'finance',
                $title,
                $body,
                $at ? Carbon::parse($at) : null,
                null,
                null,
                null,
                $invoice->id
            );
        }

        usort($entries, fn (array $a, array $b) => $b['_sort_ts'] <=> $a['_sort_ts']);

        return array_map(function (array $item) {
            unset($item['_sort_ts']);

            return $item;
        }, array_slice($entries, 0, 30));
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
