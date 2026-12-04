<?php

namespace App\Http\Middleware;

use App\Models\Verification;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

class HandleInertiaRequests extends Middleware
{
    /**
     * Root template khusus SPA Web Admin MOGOKIN.
     */
    protected $rootView = 'admin.inertia';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function onVersionChange(Request $request, Response $response): Response
    {
        if ($response->headers->get('X-Mogokin-Session-Expired') === '1') {
            return $response;
        }

        return parent::onVersionChange($request, $response);
    }

    /**
     * Shared props minimal yang tersedia di seluruh halaman Inertia Web Admin.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'csrfToken' => fn () => csrf_token(),
            'currentRoute' => fn () => $request->route()?->getName(),
            'pendingVerificationsCount' => fn () => ($user && $user->role === 'admin')
                ? Verification::where('verification_status', 'pending')->count()
                : 0,
        ];
    }
}
