<?php

namespace App\Support\Landing;

use App\Notifications\ConfirmEmailCode;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * A sign-up that waits for the code sent to its e-mail address (D-130). It lives only in the visitor's own server
 * session, encrypted, and never holds the plain password or the plain code; nothing is in the database until the code
 * is right. Wrong codes are counted in the cache under a lock, so parallel guesses cannot share one attempt.
 */
final class PendingSignUp
{
    public const MINUTES = 15;

    public const ATTEMPTS = 5;

    /** Codes one address can be sent in an hour, from all visitors together. */
    public const SENDS_PER_HOUR = 5;

    public const EXPIRED = 'This code has expired. Ask for a new one.';

    public const WRONG = 'This code is not right. Check the latest e-mail from us.';

    public const BLOCKED = 'Too many wrong codes. Ask for a new one.';

    public const TOO_MANY_SENT = 'We have sent several codes to this address. Please try again in an hour.';

    private const KEY = 'pending_sign_up';

    public function __construct(private readonly Session $session) {}

    /** @return array{bar_name: string, full_name: string, phone: string, email: string, password_hash: string, terms_version: string, privacy_version: string, ip: ?string, id: string, code: string, expires: int}|null */
    public function get(): ?array
    {
        $sealed = $this->session->get(self::KEY);

        return is_string($sealed) ? Crypt::decrypt($sealed) : null;
    }

    /** @param  array<string, ?string>  $data */
    public function start(array $data): void
    {
        $this->send($data);
    }

    public function resend(): void
    {
        $this->send($this->get() ?? throw ValidationException::withMessages(['code' => [self::EXPIRED]]));
    }

    public function forget(): void
    {
        $this->session->forget(self::KEY);
    }

    /**
     * Runs $then with the pending sign-up when the code is right.
     *
     * @template T
     *
     * @param  callable(array): T  $then
     * @return T
     */
    public function confirm(string $code, callable $then): mixed
    {
        $pending = $this->get() ?? throw ValidationException::withMessages(['code' => [self::EXPIRED]]);
        $attempts = 'sign-up-attempts:'.$pending['id'];

        return Cache::lock('sign-up:'.$pending['id'], 30)->block(10, function () use ($pending, $attempts, $code, $then) {
            $error = match (true) {
                now()->timestamp >= $pending['expires'] => self::EXPIRED,
                (int) Cache::get($attempts, 0) >= self::ATTEMPTS => self::BLOCKED,
                ! hash_equals($pending['code'], $this->seal($pending['id'], (string) preg_replace('/\s+/', '', $code))) => self::WRONG,
                default => null,
            };
            if ($error !== null) {
                if ($error === self::WRONG) {
                    Cache::put($attempts, (int) Cache::get($attempts, 0) + 1, now()->addMinutes(self::MINUTES));
                }
                throw ValidationException::withMessages(['code' => [$error]]);
            }

            return $then($pending);
        });
    }

    /** A new code replaces the one before it. Nothing changes when the e-mail cannot be sent. */
    private function send(array $data): void
    {
        $limit = 'sign-up-mail:'.hash('sha256', $data['email']);
        if (RateLimiter::tooManyAttempts($limit, self::SENDS_PER_HOUR)) {
            throw ValidationException::withMessages(['email' => [self::TOO_MANY_SENT]]);
        }
        RateLimiter::hit($limit, 3600);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        try {
            Notification::route('mail', $data['email'])->notify(new ConfirmEmailCode($code, $data['full_name']));
        } catch (TransportExceptionInterface $e) {
            report($e);
            throw new ServiceUnavailableHttpException(null, 'We could not send the e-mail. Please try again in a few minutes.', $e);
        }

        $id = (string) Str::uuid();
        $this->session->put(self::KEY, Crypt::encrypt(['id' => $id, 'code' => $this->seal($id, $code),
            'expires' => now()->addMinutes(self::MINUTES)->timestamp] + $data));
    }

    private function seal(string $id, string $code): string
    {
        return hash_hmac('sha256', $id.'|'.$code, (string) config('app.key'));
    }
}
