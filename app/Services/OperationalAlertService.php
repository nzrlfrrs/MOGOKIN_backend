<?php

namespace App\Services;

use App\Jobs\SendOperationalAlertJob;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class OperationalAlertService
{
    /**
     * Laporkan request API yang melampaui ambang batas latensi.
     */
    public function notifySlowRequest(Request $request, float $durationMs, int $statusCode): void
    {
        $path = '/' . ltrim($request->path(), '/');
        $context = [
            'event' => 'slow_request',
            'method' => $request->method(),
            'path' => $path,
            'status' => $statusCode,
            'duration_ms' => round($durationMs, 1),
            'ip' => $request->ip(),
            'user_id' => $request->user()?->id,
        ];

        Log::warning('[MOGOKIN_ALERT][SLOW_REQUEST] Request melampaui batas latensi.', $context);

        $title = sprintf(
            '[MOGOKIN ALERT] Slow API %s %s (%sms, HTTP %d)',
            $context['method'],
            $path,
            $context['duration_ms'],
            $statusCode
        );

        $this->dispatchWebhook(
            "slow_req:{$context['method']}:{$path}",
            $title,
            $context
        );
    }

    /**
     * Laporkan query database atau akumulasi query yang terlalu lambat.
     */
    public function notifySlowQuery(string $connection, float $totalDurationMs, ?float $lastQueryMs = null, ?string $sql = null): void
    {
        $normalizedSql = $sql !== null ? mb_substr(preg_replace('/\s+/', ' ', trim($sql)) ?? '', 0, 200) : null;
        $context = [
            'event' => 'slow_query',
            'connection' => $connection,
            'total_duration_ms' => round($totalDurationMs, 1),
            'last_query_ms' => $lastQueryMs !== null ? round($lastQueryMs, 1) : null,
            'sql_preview' => $normalizedSql,
        ];

        Log::warning('[MOGOKIN_ALERT][SLOW_QUERY] Query database melampaui batas waktu.', $context);

        $title = sprintf(
            '[MOGOKIN ALERT] Slow DB Query on %s (total %sms)',
            $connection,
            $context['total_duration_ms']
        );

        $this->dispatchWebhook(
            'slow_query:' . $connection . ':' . sha1((string) $normalizedSql),
            $title,
            $context
        );
    }

    /**
     * Laporkan error server 5xx tak terduga (mengabaikan error validasi/auth/4xx normal).
     */
    public function notifyServerException(\Throwable $e, ?Request $request = null): void
    {
        if (! $this->shouldAlertException($e)) {
            return;
        }

        $path = $request ? '/' . ltrim($request->path(), '/') : 'cli';
        $method = $request ? $request->method() : 'CLI';

        $context = [
            'event' => 'server_exception',
            'exception' => $e::class,
            'message' => mb_substr($e->getMessage(), 0, 300),
            'file' => basename($e->getFile()),
            'line' => $e->getLine(),
            'method' => $method,
            'path' => $path,
            'ip' => $request?->ip(),
            'user_id' => $request?->user()?->id,
        ];

        Log::error('[MOGOKIN_ALERT][SERVER_ERROR] Exception server tak terduga.', $context);

        $title = sprintf(
            '[MOGOKIN ALERT] 5xx %s pada %s %s (%s:%d)',
            class_basename($e),
            $method,
            $path,
            $context['file'],
            $context['line']
        );

        $this->dispatchWebhook(
            sprintf('server_err:%s:%s:%d', $e::class, $e->getFile(), $e->getLine()),
            $title,
            $context
        );
    }

    public function shouldAlertException(\Throwable $e): bool
    {
        if (
            $e instanceof ValidationException
            || $e instanceof AuthenticationException
            || $e instanceof AuthorizationException
            || $e instanceof ModelNotFoundException
        ) {
            return false;
        }

        if ($e instanceof HttpExceptionInterface && $e->getStatusCode() < 500) {
            return false;
        }

        return true;
    }

    /**
     * Kirim pesan uji sinkron (melewati dedupe) untuk memverifikasi konektivitas webhook.
     *
     * @return array{ok: bool, status: ?int, target: string, error: ?string}
     */
    public function sendTestAlert(?string $customMessage = null): array
    {
        $webhookUrl = trim((string) config('services.mogokin_alerts.webhook_url', ''));
        if ($webhookUrl === '') {
            return [
                'ok' => false,
                'status' => null,
                'target' => '(belum dikonfigurasi)',
                'error' => 'MOGOKIN_ALERT_WEBHOOK_URL belum diisi di konfigurasi environment.',
            ];
        }

        $title = $customMessage !== null
            ? '[MOGOKIN ALERT TEST] ' . $customMessage
            : '[MOGOKIN ALERT TEST] Koneksi webhook operasional aktif dan siap menerima notifikasi.';

        $context = [
            'event' => 'test_alert',
            'app' => (string) config('app.name', 'MOGOKIN'),
            'env' => (string) config('app.env', 'production'),
            'app_url' => (string) config('app.url', ''),
            'queue_connection' => (string) config('queue.default', 'sync'),
            'cache_store' => (string) config('cache.default', 'database'),
        ];

        $delivery = $this->deliverWebhookNow($webhookUrl, $title, $context);

        return [
            'ok' => $delivery['ok'],
            'status' => $delivery['status'],
            'target' => $this->maskWebhookUrl($webhookUrl),
            'error' => $delivery['error'],
        ];
    }

    /**
     * Bangun URL target dan payload yang sesuai otomatis dengan platform tujuan
     * (Discord Embed, Telegram Bot API HTML, atau Slack/Generic JSON).
     *
     * @param  array<string, mixed>  $context
     * @return array{url: string, payload: array<string, mixed>, error: ?string}
     */
    public function buildWebhookRequest(string $webhookUrl, string $title, array $context): array
    {
        $parsed = parse_url($webhookUrl);
        $host = strtolower((string) ($parsed['host'] ?? ''));
        $path = strtolower((string) ($parsed['path'] ?? ''));
        $appName = (string) config('app.name', 'MOGOKIN');
        $appEnv = (string) config('app.env', 'production');
        $timestamp = now()->toIso8601String();

        // 1. Discord Incoming Webhook -> kirim Rich Embed berwarna sesuai tingkat keparahan
        if (
            ($host === 'discord.com' || str_ends_with($host, '.discord.com') || $host === 'discordapp.com' || str_ends_with($host, '.discordapp.com'))
            && str_contains($path, '/api/webhooks/')
        ) {
            $event = (string) ($context['event'] ?? 'alert');
            $color = match ($event) {
                'server_exception' => 0xDC2626,
                'slow_request', 'slow_query' => 0xF59E0B,
                'test_alert' => 0x16A34A,
                default => 0x2563EB,
            };

            $fields = [];
            foreach ($context as $key => $value) {
                if ($value === null || $value === '') {
                    continue;
                }
                $stringValue = is_scalar($value) ? (string) $value : (string) json_encode($value);
                $fields[] = [
                    'name' => ucwords(str_replace('_', ' ', (string) $key)),
                    'value' => mb_substr($stringValue, 0, 256),
                    'inline' => mb_strlen($stringValue) <= 36,
                ];
                if (count($fields) >= 12) {
                    break;
                }
            }

            return [
                'url' => $webhookUrl,
                'payload' => [
                    'username' => "{$appName} Monitor",
                    'content' => mb_substr($title, 0, 1900),
                    'embeds' => [[
                        'title' => mb_substr($title, 0, 250),
                        'color' => $color,
                        'fields' => $fields,
                        'footer' => [
                            'text' => "{$appName} Operational Alert | {$appEnv}",
                        ],
                        'timestamp' => $timestamp,
                    ]],
                ],
                'error' => null,
            ];
        }

        // 2. Telegram Bot API (/sendMessage) -> ekstrak chat_id & format HTML aman
        if ($host === 'api.telegram.org' && str_contains($path, '/sendmessage')) {
            $queryParams = [];
            if (! empty($parsed['query'])) {
                parse_str($parsed['query'], $queryParams);
            }

            $chatId = trim((string) ($queryParams['chat_id'] ?? config('services.mogokin_alerts.telegram_chat_id', '')));
            if ($chatId === '') {
                return [
                    'url' => $webhookUrl,
                    'payload' => [],
                    'error' => 'chat_id Telegram belum diisi (tambahkan ?chat_id=... pada URL atau set MOGOKIN_ALERT_TELEGRAM_CHAT_ID).',
                ];
            }

            unset($queryParams['chat_id']);
            $cleanUrl = sprintf(
                '%s://%s%s',
                $parsed['scheme'] ?? 'https',
                $parsed['host'] ?? 'api.telegram.org',
                $parsed['path'] ?? ''
            );
            if (! empty($queryParams)) {
                $cleanUrl .= '?' . http_build_query($queryParams);
            }

            $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $lines = [
                '<b>' . $escape($title) . '</b>',
                'Env: <code>' . $escape($appEnv) . '</code> | ' . $escape($timestamp),
            ];
            foreach ($context as $key => $value) {
                if ($value === null || $value === '') {
                    continue;
                }
                $stringValue = is_scalar($value) ? (string) $value : (string) json_encode($value);
                $label = ucwords(str_replace('_', ' ', (string) $key));
                $lines[] = $escape($label) . ': <code>' . $escape(mb_substr($stringValue, 0, 250)) . '</code>';
            }

            return [
                'url' => $cleanUrl,
                'payload' => [
                    'chat_id' => $chatId,
                    'text' => mb_substr(implode("\n", $lines), 0, 3900),
                    'parse_mode' => 'HTML',
                    'disable_web_page_preview' => true,
                ],
                'error' => null,
            ];
        }

        // 3. Slack / Generic JSON Webhook
        return [
            'url' => $webhookUrl,
            'payload' => [
                'content' => $title,
                'text' => $title,
                'app' => $appName,
                'env' => $appEnv,
                'timestamp' => $timestamp,
                'context' => $context,
            ],
            'error' => null,
        ];
    }

    /**
     * Eksekusi pengiriman HTTP webhook secara langsung (dipanggil worker antrean atau mode sync).
     *
     * @param  array<string, mixed>  $context
     * @return array{ok: bool, status: ?int, error: ?string}
     */
    public function deliverWebhookNow(string $webhookUrl, string $title, array $context): array
    {
        $requestSpec = $this->buildWebhookRequest($webhookUrl, $title, $context);
        if ($requestSpec['error'] !== null) {
            Log::warning('[MOGOKIN_ALERT][WEBHOOK_CONFIG] ' . $requestSpec['error']);

            return [
                'ok' => false,
                'status' => null,
                'error' => $requestSpec['error'],
            ];
        }

        try {
            $response = Http::timeout(4)
                ->connectTimeout(2)
                ->asJson()
                ->post($requestSpec['url'], $requestSpec['payload']);

            if ($response->successful()) {
                return [
                    'ok' => true,
                    'status' => $response->status(),
                    'error' => null,
                ];
            }

            $error = sprintf('HTTP %d: %s', $response->status(), mb_substr($response->body(), 0, 200));
            Log::warning('[MOGOKIN_ALERT][WEBHOOK_FAILED] Gagal mengirim alert webhook.', [
                'target' => $this->maskWebhookUrl($webhookUrl),
                'status' => $response->status(),
            ]);

            return [
                'ok' => false,
                'status' => $response->status(),
                'error' => $error,
            ];
        } catch (\Throwable $e) {
            Log::warning('[MOGOKIN_ALERT][WEBHOOK_FAILED] Exception saat mengirim alert webhook.', [
                'target' => $this->maskWebhookUrl($webhookUrl),
                'error' => mb_substr($e->getMessage(), 0, 200),
            ]);

            return [
                'ok' => false,
                'status' => null,
                'error' => mb_substr($e->getMessage(), 0, 200),
            ];
        }
    }

    /**
     * Kirim webhook opsional secara aman dengan deduplikasi agar tidak memicu badai notifikasi.
     *
     * @param  array<string, mixed>  $context
     */
    protected function dispatchWebhook(string $dedupeKey, string $title, array $context): void
    {
        $webhookUrl = trim((string) config('services.mogokin_alerts.webhook_url', ''));
        if ($webhookUrl === '') {
            return;
        }

        $dedupeSeconds = max(1, (int) config('services.mogokin_alerts.dedupe_seconds', 60));
        $cacheKey = 'mogokin_alert:' . sha1($dedupeKey);

        try {
            if (! Cache::add($cacheKey, true, now()->addSeconds($dedupeSeconds))) {
                return;
            }

            if (config('queue.default', 'sync') !== 'sync') {
                SendOperationalAlertJob::dispatch($webhookUrl, $title, $context);

                return;
            }

            $this->deliverWebhookNow($webhookUrl, $title, $context);
        } catch (\Throwable) {
            // Kegagalan pengiriman webhook alert tidak boleh mengganggu response pengguna.
        }
    }

    protected function maskWebhookUrl(string $webhookUrl): string
    {
        $parsed = parse_url($webhookUrl);
        $scheme = $parsed['scheme'] ?? 'https';
        $host = $parsed['host'] ?? 'webhook';
        $path = trim((string) ($parsed['path'] ?? ''), '/');
        $firstSegment = $path !== '' ? explode('/', $path)[0] : '';

        return $firstSegment !== ''
            ? "{$scheme}://{$host}/{$firstSegment}/***"
            : "{$scheme}://{$host}/***";
    }
}
