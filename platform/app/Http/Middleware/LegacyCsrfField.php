<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * P-046 / X5: offline.js sends the CSRF token inside the JSON body as `_csrf`
 * (legacy sync_controller.php:56-61). On POST /api/v1/sync/push only, that
 * field is handed to the normal CSRF check as the X-CSRF-TOKEN header, unless
 * the client already sent a token header. The check itself is unchanged.
 * Global middleware: it must run before the Sanctum stateful pipeline.
 */
class LegacyCsrfField
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('POST') && $request->is('api/v1/sync/push')
            && ! $request->headers->has('X-CSRF-TOKEN') && ! $request->headers->has('X-XSRF-TOKEN')) {
            $body = json_decode($request->getContent(), true);
            if (is_array($body) && is_string($body['_csrf'] ?? null)) {
                $request->headers->set('X-CSRF-TOKEN', $body['_csrf']);
            }
        }

        return $next($request);
    }
}
