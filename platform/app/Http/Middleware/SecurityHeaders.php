<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline security headers for every response (SECURITY_ARCHITECTURE.md §2).
 * JSON and other non-HTML responses get the strict CSP below. HTML pages (F0)
 * get the same policy plus a per-request nonce: only <script> and <style>
 * elements carrying it run, inline style="" attributes and event handlers stay
 * blocked, and Vite adds the nonce to the tags it renders.
 */
class SecurityHeaders
{
    public const CSP = "default-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'; object-src 'none'";

    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $isHtml = str_contains((string) $response->headers->get('Content-Type'), 'text/html');
        $response->headers->set('Content-Security-Policy', $isHtml ? self::htmlPolicy($nonce) : self::CSP);

        if ($request->isSecure() && app()->isProduction()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Do not advertise the PHP version (php.ini expose_php also sets it).
        $response->headers->remove('X-Powered-By');
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }

    /**
     * The policy for Blade pages: self-hosted assets only, plus nonce'd inline
     * scripts (the no-flash theme script) and style blocks.
     */
    public static function htmlPolicy(string $nonce): string
    {
        return "default-src 'self'; script-src 'self' 'nonce-{$nonce}'; style-src 'self' 'nonce-{$nonce}'; "
            ."img-src 'self' data:; font-src 'self'; connect-src 'self'; "
            ."base-uri 'self'; form-action 'self'; frame-ancestors 'none'; object-src 'none'";
    }
}
