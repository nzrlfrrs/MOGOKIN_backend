<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class ValidateJsonPayload
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (($request->is('api/*') || $request->isJson()) && in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'])) {
            if (str_contains((string) $request->header('Content-Type', ''), 'json') || $request->isJson()) {
                $content = $request->getContent();
                if ($content !== '' && !json_validate($content)) {
                    throw new BadRequestHttpException('Format payload JSON tidak valid atau rusak.');
                }
            }
        }

        return $next($request);
    }
}
