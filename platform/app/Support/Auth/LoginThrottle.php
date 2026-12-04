<?php

namespace App\Support\Auth;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Login throttling per login name + IP (SECURITY_ARCHITECTURE §2): tenant
 * logins 5 failures/minute, platform logins 3 failures/minute.
 */
final class LoginThrottle
{
    public function __construct(private string $scope, private int $maxAttempts) {}

    private function key(Request $request): string
    {
        return $this->scope.'|'.Str::lower((string) $request->input('login')).'|'.$request->ip();
    }

    public function tooManyAttempts(Request $request): bool
    {
        return RateLimiter::tooManyAttempts($this->key($request), $this->maxAttempts);
    }

    public function availableIn(Request $request): int
    {
        return RateLimiter::availableIn($this->key($request));
    }

    public function hit(Request $request): void
    {
        RateLimiter::hit($this->key($request), 60);
    }

    public function clear(Request $request): void
    {
        RateLimiter::clear($this->key($request));
    }
}
