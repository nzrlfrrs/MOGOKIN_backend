<?php

namespace App\Services;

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

            $payload = [
                'content' => $title,
                'text' => $title,
                'app' => config('app.name', 'MOGOKIN'),
                'env' => config('app.env', 'production'),
                'timestamp' => now()->toIso8601String(),
                'context' => $context,
            ];

            Http::timeout(2)
                ->connectTimeout(1)
                ->asJson()
                ->post($webhookUrl, $payload);
        } catch (\Throwable) {
            // Kegagalan pengiriman webhook alert tidak boleh mengganggu response pengguna.
        }
    }
}
