<?php

namespace App\Support\Auth;

use App\Models\PlatformAdmin;
use App\Models\PlatformAdminAuthenticator;
use App\Models\PlatformAdminBackupCode;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * The second step of a platform administrator (D-120): an authenticator app, or a one-time backup code when the
 * phone is lost. The app secret is encrypted; backup codes are stored as keyed hashes and shown once. Every code
 * works once. Wrong codes are limited per administrator, whatever the address they come from.
 */
final class SecondFactor
{
    public const WRONG = 'This code is not correct or was already used.';

    public const BACKUP_CODES = 10;

    private const ATTEMPTS = 5;

    private const DECAY = 900;

    public function __construct(private readonly AuditLogger $audit) {}

    public function enabled(PlatformAdmin $admin): bool
    {
        return PlatformAdminAuthenticator::query()->whereKey($admin->id)->whereNotNull('confirmed_at')->exists();
    }

    public function backupCodesLeft(PlatformAdmin $admin): int
    {
        return PlatformAdminBackupCode::query()->where('platform_admin_id', $admin->id)->whereNull('used_at')->count();
    }

    /** Starts (or restarts) the set-up and returns the plain secret. Nothing is asked at sign-in until confirm(). */
    public function begin(PlatformAdmin $admin): string
    {
        return DB::transaction(function () use ($admin) {
            $this->lock($admin);
            if ($this->enabled($admin)) {
                throw new ConflictHttpException('The authenticator app is already set up.');
            }
            $secret = Totp::secret();
            $row = PlatformAdminAuthenticator::query()->find($admin->id)
                ?? (new PlatformAdminAuthenticator)->forceFill(['platform_admin_id' => $admin->id]);
            $row->fill(['secret' => $secret, 'confirmed_at' => null, 'last_used_step' => null])->save();

            return $secret;
        });
    }

    /** @return list<string>|null the backup codes, or null when the code is wrong */
    public function confirm(PlatformAdmin $admin, string $code): ?array
    {
        return $this->limited($admin, fn () => DB::transaction(function () use ($admin, $code) {
            $this->lock($admin);
            $row = PlatformAdminAuthenticator::query()->find($admin->id);
            if ($row === null || $row->confirmed_at !== null) {
                throw new ConflictHttpException('Start the set-up again.');
            }
            $step = Totp::match($row->secret, self::clean($code));
            if ($step === null) {
                return null;
            }
            $row->fill(['confirmed_at' => now(), 'last_used_step' => $step])->save();
            $codes = $this->newBackupCodes($admin);
            $this->record('platform_authenticator_on', $admin);

            return $codes;
        }));
    }

    /** Checks one code (authenticator or backup) and uses it up. */
    public function verify(PlatformAdmin $admin, string $code): bool
    {
        $code = self::clean($code);

        return $this->limited($admin, fn () => (preg_match('/^\d{6}$/', $code) ? $this->useAppCode($admin, $code) : $this->useBackupCode($admin, $code)) ?: null) === true;
    }

    /** @return list<string> */
    public function regenerate(PlatformAdmin $admin): array
    {
        return DB::transaction(function () use ($admin) {
            $this->lock($admin);
            $codes = $this->newBackupCodes($admin);
            $this->record('platform_backup_codes_new', $admin);

            return $codes;
        });
    }

    public function disable(PlatformAdmin $admin): void
    {
        DB::transaction(function () use ($admin) {
            $this->lock($admin);
            PlatformAdminAuthenticator::query()->whereKey($admin->id)->delete();
            PlatformAdminBackupCode::query()->where('platform_admin_id', $admin->id)->delete();
            $this->record('platform_authenticator_off', $admin);
        });
    }

    private function useAppCode(PlatformAdmin $admin, string $code): bool
    {
        $row = PlatformAdminAuthenticator::query()->whereKey($admin->id)->whereNotNull('confirmed_at')->first();
        $step = $row === null ? null : Totp::match($row->secret, $code);

        // The condition is in the UPDATE, so two simultaneous requests cannot both use the code.
        return $step !== null && PlatformAdminAuthenticator::query()->whereKey($admin->id)
            ->where(fn ($q) => $q->whereNull('last_used_step')->orWhere('last_used_step', '<', $step))
            ->update(['last_used_step' => $step]) === 1;
    }

    private function useBackupCode(PlatformAdmin $admin, string $code): bool
    {
        $used = PlatformAdminBackupCode::query()->where('platform_admin_id', $admin->id)->whereNull('used_at')
            ->where('code_hash', self::hash($admin, $code))->update(['used_at' => now()]) === 1;
        if ($used) {
            $this->record('platform_backup_code_used', $admin);
        }

        return $used;
    }

    /** Runs a check that answers null when the code is wrong, and counts the wrong ones. */
    private function limited(PlatformAdmin $admin, callable $check): mixed
    {
        $key = 'platform-second-factor:'.$admin->id;
        if (RateLimiter::tooManyAttempts($key, self::ATTEMPTS)) {
            throw new TooManyRequestsHttpException(RateLimiter::availableIn($key), 'Too many wrong codes. Try again later.');
        }
        $result = $check();
        $result === null ? RateLimiter::hit($key, self::DECAY) : RateLimiter::clear($key);

        return $result;
    }

    /** @return list<string> */
    private function newBackupCodes(PlatformAdmin $admin): array
    {
        PlatformAdminBackupCode::query()->where('platform_admin_id', $admin->id)->delete();
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no I, O, 0 or 1
        $codes = [];
        while (count($codes) < self::BACKUP_CODES) {
            $code = '';
            for ($i = 0; $i < 10; $i++) {
                $code .= $alphabet[random_int(0, 31)];
            }
            if (ctype_digit($code) || in_array($code, $codes, true)) {
                continue;
            }
            $codes[] = $code;
            (new PlatformAdminBackupCode)->fill(['platform_admin_id' => $admin->id, 'code_hash' => self::hash($admin, $code)])->save();
        }

        return array_map(fn (string $c) => substr($c, 0, 5).'-'.substr($c, 5), $codes);
    }

    private function lock(PlatformAdmin $admin): void
    {
        PlatformAdmin::query()->whereKey($admin->id)->lockForUpdate()->firstOrFail();
    }

    private static function clean(string $code): string
    {
        return strtoupper((string) preg_replace('/[\s-]+/', '', $code));
    }

    private static function hash(PlatformAdmin $admin, string $code): string
    {
        return hash_hmac('sha256', $admin->id.'|'.$code, (string) config('app.key'));
    }

    private function record(string $action, PlatformAdmin $admin): void
    {
        $this->audit->record($action, null, 'platform_admin', $admin->id, $admin->username.'; platform_admin_id: '.$admin->id);
    }
}
