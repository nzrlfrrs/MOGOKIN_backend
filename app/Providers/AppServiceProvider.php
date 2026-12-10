<?php

namespace App\Providers;

use App\Services\OperationalAlertService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }

    public function boot(): void
    {
        Paginator::defaultView('admin.layouts.pagination');

        RateLimiter::for('api-login', function (Request $request) {
            $email = strtolower(trim((string) $request->input('email', '')));
            $limits = [
                Limit::perMinute(15)->by('login-ip:' . $request->ip()),
            ];

            if ($email !== '') {
                $limits[] = Limit::perMinute(10)->by('login-email:' . $email);
            }

            return $limits;
        });

        RateLimiter::for('api-otp-request', function (Request $request) {
            $email = strtolower(trim((string) $request->input('email', '')));
            $limits = [
                Limit::perMinute(6)->by('otp-req-ip:' . $request->ip()),
            ];

            if ($email !== '') {
                $limits[] = Limit::perMinute(4)->by('otp-req-email:' . $email);
            }

            return $limits;
        });

        RateLimiter::for('api-otp-verify', function (Request $request) {
            $email = strtolower(trim((string) $request->input('email', '')));
            $limits = [
                Limit::perMinute(10)->by('otp-verify-ip:' . $request->ip()),
            ];

            if ($email !== '') {
                $limits[] = Limit::perMinute(8)->by('otp-verify-email:' . $email);
            }

            return $limits;
        });

        RateLimiter::for('api-register', function (Request $request) {
            $email = strtolower(trim((string) $request->input('email', '')));
            $limits = [
                Limit::perMinute(10)->by('register-ip:' . $request->ip()),
            ];

            if ($email !== '') {
                $limits[] = Limit::perMinute(5)->by('register-email:' . $email);
            }

            return $limits;
        });

        RateLimiter::for('api-forgot-password', function (Request $request) {
            return Limit::perMinute(10)->by('forgot-ip:' . $request->ip());
        });

        RateLimiter::for('api-reset-password', function (Request $request) {
            return Limit::perMinute(15)->by('reset-ip:' . $request->ip());
        });

        RateLimiter::for('api', function (Request $request) {
            $user = $request->user();
            if ($user) {
                return Limit::perMinute(120)->by('api-user:' . $user->id);
            }

            return Limit::perMinute(60)->by('api-ip:' . $request->ip());
        });

        RateLimiter::for('api-upload', function (Request $request) {
            $user = $request->user();
            $key = $user ? 'upload-user:' . $user->id : 'upload-ip:' . $request->ip();

            return Limit::perMinute(20)->by($key);
        });

        $slowQueryMs = (int) config('services.mogokin_alerts.slow_query_ms', 500);
        if ($slowQueryMs > 0) {
            DB::whenQueryingForLongerThan($slowQueryMs, function (Connection $connection, QueryExecuted $event): void {
                app(OperationalAlertService::class)->notifySlowQuery(
                    $connection->getName(),
                    (float) $connection->totalQueryDuration(),
                    (float) $event->time,
                    $event->sql
                );
            });
        }
    }
}
