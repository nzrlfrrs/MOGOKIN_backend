<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OrderMessage;
use App\Models\Payment;
use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class UserNotificationController extends Controller
{
    private const STATUS_TITLES = [
        'diterima' => 'Montir Menerima Pesanan',
        'menuju_lokasi' => 'Montir Sedang Menuju Lokasi',
        'tiba' => 'Montir Telah Tiba',
        'inspeksi' => 'Kendaraan Sedang Diinspeksi',
        'menunggu_pembayaran' => 'Nota Biaya Siap Dibayar',
        'selesai' => 'Pesanan Servis Selesai',
        'dibatalkan' => 'Pesanan Dibatalkan',
    ];

    public function index(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'user') {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Endpoint ini hanya untuk pengendara.',
            ], 403);
        }

        $items = $this->buildNotifications($user);
        $unreadCount = collect($items)->where('is_unread', true)->count();

        return response()->json([
            'success' => true,
            'message' => 'Daftar notifikasi pengendara berhasil dimuat.',
            'data' => [
                'unread_count' => $unreadCount,
                'read_at' => $user->notifications_read_at?->toIso8601String(),
                'notifications' => $items,
            ],
        ], 200);
    }

    public function markRead(Request $request, ?string $id = null)
    {
        $user = $request->user();

        if ($user->role !== 'user') {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Endpoint ini hanya untuk pengendara.',
            ], 403);
        }

        $notificationId = $id ?? $request->input('notification_id');
        if (is_string($notificationId) && trim($notificationId) !== '') {
            $cacheKey = $this->readIdsCacheKey($user->id);
            $readIds = Cache::get($cacheKey, []);
            $trimmed = trim($notificationId);
            if (! in_array($trimmed, $readIds, true)) {
                $readIds[] = $trimmed;
                Cache::put($cacheKey, $readIds, now()->addDays(30));
            }
        } else {
            $user->forceFill(['notifications_read_at' => now()])->save();
            Cache::forget($this->readIdsCacheKey($user->id));
        }

        $freshUser = $user->fresh();
        $items = $this->buildNotifications($freshUser);
        $unreadCount = collect($items)->where('is_unread', true)->count();

        return response()->json([
            'success' => true,
            'message' => 'Notifikasi pengendara telah ditandai terbaca.',
            'data' => [
                'unread_count' => $unreadCount,
                'read_at' => $freshUser->notifications_read_at?->toIso8601String(),
            ],
        ], 200);
    }

    public function markAllRead(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'user') {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Endpoint ini hanya untuk pengendara.',
            ], 403);
        }

        $user->forceFill(['notifications_read_at' => now()])->save();
        Cache::forget($this->readIdsCacheKey($user->id));

        $freshUser = $user->fresh();
        $items = $this->buildNotifications($freshUser);
        $unreadCount = collect($items)->where('is_unread', true)->count();

        return response()->json([
            'success' => true,
            'message' => 'Semua notifikasi pengendara telah ditandai terbaca.',
            'data' => [
                'unread_count' => $unreadCount,
                'read_at' => $freshUser->notifications_read_at?->toIso8601String(),
            ],
        ], 200);
    }

    private function readIdsCacheKey(int $userId): string
    {
        return "user_read_notification_ids_{$userId}";
    }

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
            ?int $orderId = null,
            ?string $serviceCode = null,
            ?string $orderStatus = null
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
                'order_id' => $orderId !== null ? (string) $orderId : null,
                'service_request_id' => $orderId !== null ? (string) $orderId : null,
                'service_code' => $serviceCode,
                'order_status' => $orderStatus,
                'is_read' => $isRead,
                'is_unread' => ! $isRead,
                'created_at' => $at->toIso8601String(),
                '_sort_ts' => $at->getTimestamp(),
            ];
        };

        $statusLogs = ServiceStatusLog::whereIn('status', array_keys(self::STATUS_TITLES))
            ->whereHas('serviceRequest', function ($q) use ($user) {
                $q->where('user_id', $user->id);
            })
            ->with([
                'serviceRequest:id,service_code,mitra_id',
                'serviceRequest.mitra:id,name,workshop_name',
                'serviceRequest.activeStatusLog',
            ])
            ->latest('status_at')
            ->take(15)
            ->get();

        foreach ($statusLogs as $log) {
            $order = $log->serviceRequest;
            $workshopName = $order?->mitra?->workshop_name ?: ($order?->mitra?->name ?: 'Bengkel Mitra');
            $title = self::STATUS_TITLES[$log->status] ?? 'Pembaruan Status Pesanan';
            $cleanNote = Payment::sanitizeNotes($log->notes);
            $body = $cleanNote ?: "Order {$order?->service_code} ({$workshopName}) kini berstatus {$log->status}.";
            $at = $log->status_at ?? $log->created_at;

            $entries[] = $makeEntry(
                "user_status_log_{$log->id}",
                'order_status',
                'order',
                $title,
                $body,
                $at ? Carbon::parse($at) : null,
                $order?->id,
                $order?->service_code,
                $order?->activeStatusLog?->status ?? $log->status
            );
        }

        $payments = Payment::where('payment_status', 'paid')
            ->whereHas('serviceRequest', function ($q) use ($user) {
                $q->where('user_id', $user->id);
            })
            ->with(['serviceRequest:id,service_code', 'serviceRequest.activeStatusLog'])
            ->latest('paid_at')
            ->take(10)
            ->get();

        foreach ($payments as $payment) {
            $order = $payment->serviceRequest;
            $amountFormatted = number_format((float) ($payment->amount ?? 0), 0, ',', '.');
            $method = Payment::methodLabel($payment->payment_method);
            $at = $payment->paid_at ?? $payment->updated_at ?? $payment->created_at;

            $entries[] = $makeEntry(
                "user_payment_{$payment->id}",
                'payment_confirmed',
                'payment',
                'Pembayaran Terkonfirmasi',
                "Pembayaran order {$order?->service_code} sebesar Rp{$amountFormatted} via {$method} telah lunas.",
                $at ? Carbon::parse($at) : null,
                $order?->id,
                $order?->service_code,
                $order?->activeStatusLog?->status
            );
        }

        $unreviewedOrders = ServiceRequest::where('user_id', $user->id)
            ->doesntHave('review')
            ->whereHas('activeStatusLog', function ($q) {
                $q->where('status', 'selesai');
            })
            ->with(['activeStatusLog', 'mitra:id,name,workshop_name'])
            ->latest('id')
            ->take(5)
            ->get();

        foreach ($unreviewedOrders as $order) {
            $workshopName = $order->mitra?->workshop_name ?: ($order->mitra?->name ?: 'montir');
            $at = $order->activeStatusLog?->status_at ?? $order->updated_at;

            $entries[] = $makeEntry(
                "user_review_prompt_{$order->id}",
                'review_prompt',
                'promo_info',
                'Beri Ulasan Layanan Bengkel',
                "Bagaimana pelayanan {$workshopName} untuk order {$order->service_code}? Bagikan ulasan Anda.",
                $at ? Carbon::parse($at) : null,
                $order->id,
                $order->service_code,
                'selesai'
            );
        }

        $chatMessages = OrderMessage::where('sender_id', '!=', $user->id)
            ->whereNull('read_at')
            ->whereHas('serviceRequest', function ($q) use ($user) {
                $q->where('user_id', $user->id);
            })
            ->with([
                'serviceRequest:id,service_code',
                'serviceRequest.activeStatusLog',
                'sender:id,name,workshop_name',
            ])
            ->latest('created_at')
            ->latest('id')
            ->take(30)
            ->get();

        foreach ($chatMessages->groupBy('service_request_id')->take(10) as $group) {
            $latest = $group->first();
            $unreadMsgCount = $group->count();
            $order = $latest->serviceRequest;
            $senderName = $latest->sender?->workshop_name ?: ($latest->sender?->name ?: 'Montir');
            $snippet = Str::limit((string) $latest->body, 80);
            $body = $unreadMsgCount > 1
                ? "({$unreadMsgCount} pesan baru) {$snippet}"
                : $snippet;

            $entries[] = $makeEntry(
                "user_chat_order_{$order?->id}_{$latest->id}",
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

        usort($entries, fn (array $a, array $b) => $b['_sort_ts'] <=> $a['_sort_ts']);

        return array_map(function (array $item) {
            unset($item['_sort_ts']);

            return $item;
        }, array_slice($entries, 0, 30));
    }
}
