<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    /**
     * Pastikan akun pengguna yang terautentikasi masih berstatus aktif.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->is_active === false) {
            $isCommissionOverdueAllowed = $user->role === 'mitra'
                && $user->suspend_reason === 'Tunggakan komisi bulanan'
                && (
                    ($request->isMethod('get') && $request->is('api/profile'))
                    || ($request->isMethod('patch') && $request->is('api/fcm-token'))
                );

            if ($isCommissionOverdueAllowed) {
                return $next($request);
            }

            return response()->json([
                'success' => false,
                'message' => 'Akun Anda dinonaktifkan. Silakan hubungi admin.',
            ], 403);
        }

        return $next($request);
    }
}
