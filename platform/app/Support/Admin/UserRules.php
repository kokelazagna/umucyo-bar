<?php

namespace App\Support\Admin;

/**
 * Legacy user_validator.php `validate_user` (with K2, P-054), message for
 * message. The username / e-mail uniqueness checks need the database and live
 * in SaveUser, as they live in the legacy controller.
 */
final class UserRules
{
    public const PASSWORD = 'Password must be at least 8 characters with at least one letter and one digit.';

    public const MISMATCH = 'The two passwords do not match.';

    /**
     * @param  array{full_name: string, username: string, email: string, phone: string, role_id: int, status: string}  $d
     * @param  array<int, string>  $roles  role id => name
     * @return array<string, list<string>> field => messages
     */
    public static function errors(array $d, string $password, string $password2, bool $creating, array $roles): array
    {
        $errors = [];
        if (mb_strlen($d['full_name']) < 2 || mb_strlen($d['full_name']) > 120) {
            $errors['full_name'][] = 'Full name is required (2 to 120 characters).';
        }
        if (! preg_match('/^[A-Za-z0-9._-]{3,50}$/', $d['username'])) {
            $errors['username'][] = 'Username must be 3 to 50 characters: letters, digits, dot, dash or underscore.';
        }
        if ($d['email'] !== '' && (! filter_var($d['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($d['email']) > 120)) {
            $errors['email'][] = 'Email address is not valid.';
        }
        if ($d['phone'] !== '' && ! preg_match('/^[0-9+\s-]{7,20}$/', $d['phone'])) {
            $errors['phone'][] = 'Phone number is not valid.';
        }
        if (! isset($roles[$d['role_id']])) {
            $errors['role_id'][] = 'Choose a role.';
        }
        if (! in_array($d['status'], ['active', 'inactive'], true)) {
            $errors['status'][] = 'Choose a valid status.';
        }
        if (self::passwordGiven($creating, $password, $password2)) {
            if (strlen($password) < 8 || ! preg_match('/[A-Za-z]/', $password) || ! preg_match('/\d/', $password)) {
                $errors['password'][] = self::PASSWORD;
            } elseif ($password !== $password2) {
                $errors['password'][] = self::MISMATCH;
            }
        }

        return $errors;
    }

    /** A password is required for a new user; when editing it is optional (empty = keep the old one). */
    public static function passwordGiven(bool $creating, string $password, string $password2): bool
    {
        return $creating || $password !== '' || $password2 !== '';
    }
}
