<?php

namespace App\Http\Middleware;

use App\Services\OperationalAlertService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MonitorApiPerformance
{
    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = hrtime(true);

        /** @var Response $response */
        $response = $next($request);

        $durationMs = (hrtime(true) - $startedAt) / 1_000_000;
        $response->headers->set('X-Response-Time-Ms', number_format($durationMs, 1, '.', ''));

        $thresholdMs = (int) config('services.mogokin_alerts.slow_request_ms', 1500);
        if ($thresholdMs > 0 && $durationMs >= $thresholdMs) {
            app(OperationalAlertService::class)->notifySlowRequest(
                $request,
                $durationMs,
                $response->getStatusCode()
            );
        }

        return $response;
    }
}
