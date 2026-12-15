<?php

namespace App\Support\Auth;

/** Time-based one-time codes (RFC 6238: SHA-1, 30 seconds, 6 digits), as authenticator apps use them (D-120). */
final class Totp
{
    public const PERIOD = 30;

    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** 160 random bits in base32. */
    public static function secret(): string
    {
        $secret = '';
        for ($i = 0; $i < 32; $i++) {
            $secret .= self::ALPHABET[random_int(0, 31)];
        }

        return $secret;
    }

    public static function step(): int
    {
        return intdiv(now()->getTimestamp(), self::PERIOD);
    }

    public static function code(string $secret, int $step, int $digits = 6): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), self::decode($secret), true);
        $offset = ord($hash[19]) & 0x0F;
        $value = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($value % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    /** The matching time step (now, or one step either side for clock drift), or null. */
    public static function match(string $secret, string $code): ?int
    {
        $found = null;
        foreach ([0, -1, 1] as $drift) {
            $step = self::step() + $drift;
            if (hash_equals(self::code($secret, $step), $code)) {
                $found ??= $step;
            }
        }

        return $found;
    }

    /** What the QR code holds. */
    public static function uri(string $secret, string $account, string $issuer): string
    {
        return 'otpauth://totp/'.rawurlencode($issuer).':'.rawurlencode($account).'?secret='.$secret.'&issuer='.rawurlencode($issuer);
    }

    private static function decode(string $secret): string
    {
        $bits = '';
        foreach (str_split($secret) as $char) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }
        $bytes = '';
        foreach (str_split($bits, 8) as $byte) {
            $bytes .= strlen($byte) === 8 ? chr((int) bindec($byte)) : '';
        }

        return $bytes;
    }
}
