<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OrderMessage;
use App\Models\ServiceRequest;
use App\Services\FcmService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class MessageController extends Controller
{
    /**
     * Tampilkan daftar percakapan (order) milik pengendara atau mitra.
     * Menyertakan informasi lawan bicara, pesan terakhir, dan jumlah pesan belum dibaca.
     */
    public function conversations(Request $request)
    {
        $user = $request->user();

        $orders = ServiceRequest::where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                  ->orWhere('mitra_id', $user->id);
            })
            ->where(function ($q) {
                $q->whereNotNull('mitra_id')
                  ->orWhereHas('messages');
            })
            ->with([
                'user:id,name,phone,email,profile_photo',
                'mitra:id,name,phone,workshop_name,workshop_address,profile_photo',
                'activeStatusLog',
                'latestMessage.sender:id,name,role,workshop_name',
            ])
            ->withCount([
                'messages as unread_count' => function ($q) use ($user) {
                    $q->where('sender_id', '!=', $user->id)
                      ->whereNull('read_at');
                },
            ])
            ->get();

        $data = $orders->map(function ($order) use ($user) {
            $isCustomer = ($user->id === $order->user_id);
            $partner = $isCustomer ? $order->mitra : $order->user;

            $partnerData = $partner ? [
                'id' => $partner->id,
                'name' => $partner->name,
                'workshop_name' => $partner->workshop_name,
                'phone' => $partner->phone,
                'role' => $partner->role ?? ($isCustomer ? 'mitra' : 'user'),
                'profile_photo' => $partner->profile_photo,
            ] : null;

            $lastMessage = $order->latestMessage ? [
                'id' => $order->latestMessage->id,
                'service_request_id' => $order->latestMessage->service_request_id,
                'sender_id' => $order->latestMessage->sender_id,
                'body' => $order->latestMessage->body,
                'read_at' => $order->latestMessage->read_at,
                'created_at' => $order->latestMessage->created_at,
                'sender' => $order->latestMessage->sender ? [
                    'id' => $order->latestMessage->sender->id,
                    'name' => $order->latestMessage->sender->name,
                    'role' => $order->latestMessage->sender->role,
                    'workshop_name' => $order->latestMessage->sender->workshop_name,
                ] : null,
            ] : null;

            return [
                'id' => $order->id,
                'service_request_id' => $order->id,
                'service_code' => $order->service_code,
                'problem_type' => $order->problem_type,
                'status' => $order->activeStatusLog?->status,
                'partner' => $partnerData,
                'name' => $partner?->name,
                'workshop_name' => $partner?->workshop_name,
                'last_message' => $lastMessage,
                'unread_count' => (int) $order->unread_count,
                'last_activity_at' => $order->latestMessage?->created_at ?? $order->updated_at,
            ];
        })->sortByDesc('last_activity_at')->values();

        return response()->json([
            'success' => true,
            'message' => 'Daftar percakapan berhasil dimuat.',
            'data' => $data,
        ], 200);
    }

    /**
     * Tampilkan riwayat pesan pada pesanan servis tertentu (lama ke baru).
     * Otomatis menandai pesan dari lawan bicara sebagai terbaca.
     */
    public function indexByOrder(Request $request, $id)
    {
        $user = $request->user();
        $order = ServiceRequest::findOrFail($id);

        // Otorisasi: hanya pemilik pesanan atau mitra bertugas yang boleh mengakses
        if ($order->user_id !== $user->id && $order->mitra_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki hak akses untuk melihat pesan pada pesanan ini.',
            ], 403);
        }

        // Tandai pesan belum terbaca dari lawan bicara sebagai terbaca
        OrderMessage::where('service_request_id', $order->id)
            ->where('sender_id', '!=', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        // Muat riwayat pesan urut lama ke baru
        $messages = OrderMessage::where('service_request_id', $order->id)
            ->with('sender:id,name,role,workshop_name,profile_photo')
            ->orderBy('created_at', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Riwayat pesan berhasil dimuat.',
            'data' => $messages,
        ], 200);
    }

    /**
     * Kirim pesan baru dalam pesanan servis darurat.
     */
    public function store(Request $request, $id)
    {
        $user = $request->user();
        $order = ServiceRequest::with('activeStatusLog')->findOrFail($id);

        if ($order->user_id !== $user->id && $order->mitra_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki hak akses untuk mengirim pesan pada pesanan ini.',
            ], 403);
        }

        $currentStatus = $order->activeStatusLog?->status;
        $chattableStatuses = [
            'diterima',
            'menuju_lokasi',
            'tiba',
            'inspeksi',
            'menunggu_pembayaran',
        ];
        if (! in_array($currentStatus, $chattableStatuses, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Pesan hanya dapat dikirim saat pesanan sedang ditangani oleh montir.',
            ], 422);
        }

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
        ], [
            'body.required' => 'Isi pesan wajib diisi.',
            'body.string' => 'Isi pesan harus berupa teks.',
            'body.max' => 'Isi pesan maksimal 1000 karakter.',
        ]);

        $message = OrderMessage::create([
            'service_request_id' => $order->id,
            'sender_id' => $user->id,
            'body' => $validated['body'],
            'read_at' => null,
        ]);

        $message->load('sender:id,name,role,workshop_name,profile_photo');

        try {
            $order->loadMissing(['user', 'mitra']);
            $recipient = $user->id === $order->user_id ? $order->mitra : $order->user;
            if ($recipient) {
                $senderName = $user->role === 'mitra'
                    ? ($user->workshop_name ?: $user->name)
                    : $user->name;
                $preview = mb_strimwidth(trim($message->body), 0, 120, '...');

                app(FcmService::class)->sendDataOnlyToUser(
                    $recipient,
                    [
                        'type' => 'chat_message',
                        'title' => (string) $senderName,
                        'body' => $preview,
                        'service_request_id' => (string) $order->id,
                        'service_code' => (string) ($order->service_code ?? ''),
                        'message_id' => (string) $message->id,
                        'sender_id' => (string) $user->id,
                        'sender_name' => (string) $senderName,
                        'recipient_role' => (string) $recipient->role,
                        'sent_at_ms' => (string) ($message->created_at?->getTimestampMs() ?? now()->getTimestampMs()),
                        'message_preview' => $preview,
                        'channel_id' => FcmService::CHANNEL_CHAT,
                    ]
                );
            }
        } catch (\Throwable $e) {
            Log::warning("Gagal mengirim notifikasi FCM chat order [{$order->id}]: ".$e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Pesan berhasil dikirim.',
            'data' => $message,
        ], 201);
    }
}
