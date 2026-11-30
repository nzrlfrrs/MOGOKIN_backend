<?php

namespace App\Services;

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

    /**
     * Kirim notifikasi push FCM ke user tertentu.
     */
    public function sendToUser(User $user, string $title, string $body, array $data = []): bool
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
