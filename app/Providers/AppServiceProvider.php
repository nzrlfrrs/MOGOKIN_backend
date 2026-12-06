<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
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
    }
}
