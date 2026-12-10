<?php

namespace App\Services;

use App\Jobs\SendFcmPushJob;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Messaging\AndroidConfig;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification;
use Throwable;

class FcmService
{
    public const CHANNEL_EMERGENCY = 'mogokin_emergency_orders';

    public const CHANNEL_CHAT = 'mogokin_chat';

    public const CHANNEL_GENERAL = 'mogokin_general';

    public const RICH_STYLE_MITRA_SOS_CARD = 'mitra_sos_card';

    public const RICH_STYLE_MITRA_BIG_PICTURE = 'mitra_big_picture';

    /**
     * Daftar tipe notifikasi push Mitra yang dikirim via jalur FCM data-only
     * (Android priority: high, tanpa blok `notification`) agar Android dapat merender
     * Hybrid Rich Notification di background.
     *
     * @var array<string, array{rich_style: string, illustration_key: string, sub_text: string}>
     */
    public const MITRA_RICH_DATA_TYPES = [
        'incoming_order' => [
            'rich_style' => self::RICH_STYLE_MITRA_SOS_CARD,
            'illustration_key' => 'emergency',
            'sub_text' => 'Order Darurat Masuk',
        ],
        'payment_proof_uploaded' => [
            'rich_style' => self::RICH_STYLE_MITRA_BIG_PICTURE,
            'illustration_key' => 'payment',
            'sub_text' => 'Pembayaran Pelanggan',
        ],
        'payment_submitted' => [
            'rich_style' => self::RICH_STYLE_MITRA_BIG_PICTURE,
            'illustration_key' => 'payment',
            'sub_text' => 'Pembayaran Pelanggan',
        ],
        'review_received' => [
            'rich_style' => self::RICH_STYLE_MITRA_BIG_PICTURE,
            'illustration_key' => 'review',
            'sub_text' => 'Ulasan Pelanggan',
        ],
        'commission_paid' => [
            'rich_style' => self::RICH_STYLE_MITRA_BIG_PICTURE,
            'illustration_key' => 'commission',
            'sub_text' => 'Tagihan Komisi 10%',
        ],
        'commission_rejected' => [
            'rich_style' => self::RICH_STYLE_MITRA_BIG_PICTURE,
            'illustration_key' => 'commission',
            'sub_text' => 'Tagihan Komisi 10%',
        ],
        'commission_invoice' => [
            'rich_style' => self::RICH_STYLE_MITRA_BIG_PICTURE,
            'illustration_key' => 'commission',
            'sub_text' => 'Tagihan Komisi 10%',
        ],
        'commission_created' => [
            'rich_style' => self::RICH_STYLE_MITRA_BIG_PICTURE,
            'illustration_key' => 'commission',
            'sub_text' => 'Tagihan Komisi 10%',
        ],
        'commission_overdue' => [
            'rich_style' => self::RICH_STYLE_MITRA_BIG_PICTURE,
            'illustration_key' => 'commission',
            'sub_text' => 'Tagihan Komisi 10%',
        ],
    ];

    protected ?Messaging $messaging = null;

    public function __construct($messaging = null)
    {
        if ($messaging instanceof Messaging) {
            $this->messaging = $messaging;
        }
    }

    public static function resolveChannelId(array $data): string
    {
        if (! empty($data['channel_id']) && is_string($data['channel_id'])) {
            return $data['channel_id'];
        }

        return match ((string) ($data['type'] ?? '')) {
            'incoming_order' => self::CHANNEL_EMERGENCY,
            'chat_message' => self::CHANNEL_CHAT,
            default => self::CHANNEL_GENERAL,
        };
    }

    public static function isMitraRichDataType(string $type): bool
    {
        return array_key_exists($type, self::MITRA_RICH_DATA_TYPES);
    }

    /**
     * Lengkapi payload `data` untuk Hybrid Rich Notification Mitra.
     *
     * @return array<string, mixed>
     */
    public static function buildMitraRichDataPayload(string $title, string $body, array $data): array
    {
        $type = (string) ($data['type'] ?? '');
        $defaults = self::MITRA_RICH_DATA_TYPES[$type] ?? [
            'rich_style' => self::RICH_STYLE_MITRA_BIG_PICTURE,
            'illustration_key' => 'commission',
            'sub_text' => 'Notifikasi Mitra',
        ];

        $channelId = self::resolveChannelId($data);

        return array_merge($data, [
            'title' => isset($data['title']) && (string) $data['title'] !== '' ? (string) $data['title'] : $title,
            'body' => isset($data['body']) && (string) $data['body'] !== '' ? (string) $data['body'] : $body,
            'channel_id' => $channelId,
            'rich_style' => isset($data['rich_style']) && (string) $data['rich_style'] !== '' ? (string) $data['rich_style'] : $defaults['rich_style'],
            'sub_text' => isset($data['sub_text']) && (string) $data['sub_text'] !== '' ? (string) $data['sub_text'] : $defaults['sub_text'],
            'illustration_key' => isset($data['illustration_key']) && (string) $data['illustration_key'] !== '' ? (string) $data['illustration_key'] : $defaults['illustration_key'],
        ]);
    }

    protected function hasValidCredentials(): bool
    {
        $credentials = config('services.fcm.credentials')
            ?: config('services.firebase.credentials')
            ?: config('firebase.projects.app.credentials');

        if (empty($credentials)) {
            Log::warning('FCM credentials are not configured.');

            return false;
        }

        if (is_string($credentials) && ! str_starts_with(trim($credentials), '{')) {
            $path = file_exists($credentials) ? $credentials : base_path($credentials);
            if (! file_exists($path)) {
                Log::warning("FCM credentials file not found: {$credentials}");

                return false;
            }
        }

        return true;
    }

    /**
     * @return list<string>
     */
    protected function resolveDeviceTokens(User $user): array
    {
        $deviceTokens = $user->tokens()
            ->whereNotNull('fcm_token')
            ->where('fcm_token', '!=', '')
            ->pluck('fcm_token')
            ->all();

        if (! empty($user->fcm_token)) {
            $deviceTokens[] = $user->fcm_token;
        }

        return array_values(array_unique(array_filter($deviceTokens)));
    }

    /**
     * @return array<string, string>
     */
    protected function stringifyData(array $data): array
    {
        $stringData = [];
        foreach ($data as $key => $value) {
            $stringData[(string) $key] = is_scalar($value) ? (string) $value : (string) json_encode($value);
        }

        return $stringData;
    }

    protected function shouldDispatchAsync(): bool
    {
        return $this->messaging === null
            && (bool) config('services.fcm.async', true)
            && config('queue.default', 'sync') !== 'sync';
    }

    /**
     * Kirim notifikasi push FCM ke user tertentu (otomatis via queue worker saat produksi).
     */
    public function sendToUser(User $user, string $title, string $body, array $data = []): bool
    {
        $type = (string) ($data['type'] ?? '');
        if (self::isMitraRichDataType($type)) {
            return $this->sendDataOnlyToUser(
                $user,
                self::buildMitraRichDataPayload($title, $body, $data)
            );
        }

        if (! $this->hasValidCredentials()) {
            return false;
        }

        $deviceTokens = $this->resolveDeviceTokens($user);

        if (empty($deviceTokens)) {
            Log::warning("User [{$user->id}] tidak memiliki fcm_token.");

            return false;
        }

        if ($this->shouldDispatchAsync()) {
            SendFcmPushJob::dispatch($user->id, $title, $body, $data, false);

            return true;
        }

        return $this->deliverNowToUser($user, $title, $body, $data);
    }

    /**
     * Eksekusi pengiriman FCM secara langsung ke Firebase (dipanggil worker antrean atau mode sync).
     */
    public function deliverNowToUser(User $user, string $title, string $body, array $data = []): bool
    {
        if (! $this->hasValidCredentials()) {
            return false;
        }

        $deviceTokens = $this->resolveDeviceTokens($user);

        if (empty($deviceTokens)) {
            Log::warning("User [{$user->id}] tidak memiliki fcm_token.");

            return false;
        }

        try {
            $messaging = $this->messaging ?? app('firebase.messaging');

            $channelId = self::resolveChannelId($data);
            $stringData = $this->stringifyData($data);
            $stringData['channel_id'] ??= $channelId;

            $sentAny = false;
            foreach ($deviceTokens as $token) {
                try {
                    if (class_exists(CloudMessage::class)) {
                        $message = CloudMessage::new()
                            ->withToken($token)
                            ->withNotification(Notification::create($title, $body))
                            ->withData($stringData);

                        if (class_exists(AndroidConfig::class)) {
                            $message = $message->withAndroidConfig(AndroidConfig::fromArray([
                                'priority' => 'high',
                                'notification' => [
                                    'channel_id' => $channelId,
                                ],
                            ]));
                        }

                        $messaging->send($message);
                    } else {
                        $messaging->send([
                            'token' => $token,
                            'notification' => ['title' => $title, 'body' => $body],
                            'android' => [
                                'priority' => 'high',
                                'notification' => ['channel_id' => $channelId],
                            ],
                            'data' => $stringData,
                        ]);
                    }
                    $sentAny = true;
                } catch (Throwable $e) {
                    Log::warning("Gagal mengirim notifikasi FCM ke perangkat user [{$user->id}]: ".$e->getMessage());
                }
            }

            return $sentAny;
        } catch (Throwable $e) {
            Log::warning("Gagal mengirim notifikasi FCM ke user [{$user->id}]: ".$e->getMessage());

            return false;
        }
    }

    /**
     * Kirim pesan FCM data-only (tanpa blok `notification`) dengan Android priority `high`
     * agar background handler Android dapat merender custom Live Order Progress Notification.
     */
    public function sendDataOnlyToUser(User $user, array $data): bool
    {
        if (! $this->hasValidCredentials()) {
            return false;
        }

        $deviceTokens = $this->resolveDeviceTokens($user);

        if (empty($deviceTokens)) {
            Log::warning("User [{$user->id}] tidak memiliki fcm_token.");

            return false;
        }

        if ($this->shouldDispatchAsync()) {
            SendFcmPushJob::dispatch($user->id, '', '', $data, true);

            return true;
        }

        return $this->deliverNowDataOnlyToUser($user, $data);
    }

    /**
     * Eksekusi pengiriman FCM data-only secara langsung ke Firebase.
     */
    public function deliverNowDataOnlyToUser(User $user, array $data): bool
    {
        if (! $this->hasValidCredentials()) {
            return false;
        }

        $deviceTokens = $this->resolveDeviceTokens($user);

        if (empty($deviceTokens)) {
            Log::warning("User [{$user->id}] tidak memiliki fcm_token.");

            return false;
        }

        try {
            $messaging = $this->messaging ?? app('firebase.messaging');
            $stringData = $this->stringifyData($data);

            $sentAny = false;
            foreach ($deviceTokens as $token) {
                try {
                    if (class_exists(CloudMessage::class)) {
                        $message = CloudMessage::new()
                            ->withToken($token)
                            ->withData($stringData);

                        if (class_exists(AndroidConfig::class)) {
                            $message = $message->withAndroidConfig(AndroidConfig::fromArray([
                                'priority' => 'high',
                            ]));
                        }

                        $messaging->send($message);
                    } else {
                        $messaging->send([
                            'token' => $token,
                            'android' => [
                                'priority' => 'high',
                            ],
                            'data' => $stringData,
                        ]);
                    }
                    $sentAny = true;
                } catch (Throwable $e) {
                    Log::warning("Gagal mengirim FCM data-only ke perangkat user [{$user->id}]: ".$e->getMessage());
                }
            }

            return $sentAny;
        } catch (Throwable $e) {
            Log::warning("Gagal mengirim FCM data-only ke user [{$user->id}]: ".$e->getMessage());

            return false;
        }
    }

    /**
     * Palsukan pengiriman FCM untuk kebutuhan testing.
     */
    public static function fake(): FcmFake
    {
        $fake = new FcmFake;
        app()->instance(self::class, $fake);

        return $fake;
    }
}
