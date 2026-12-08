<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * F1: web pages reuse the API's `tenant` middleware (EnsureActiveMembership), which
 * answers 401/403 as JSON. For a browser page this middleware turns those answers
 * into the HTML error page (403) or the sign-in page (401, or a user the tenant
 * check has just signed out). The checks themselves are unchanged.
 */
class RenderWebPageErrors
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $response instanceof JsonResponse || ! in_array($response->getStatusCode(), [401, 403], true)) {
            return $response;
        }

        if ($response->getStatusCode() === 401 || $request->user() === null) {
            return redirect()->route('login', ['return' => $request->getRequestUri()]);
        }

        $message = (string) ($response->getData(true)['message'] ?? '');

        return response()->view('errors.403', ['message' => $message], 403);
    }
}
