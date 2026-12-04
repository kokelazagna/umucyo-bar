<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Test-only users on the legacy `users` columns. Never run against real data.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $passwordHash;

    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'role_id' => Role::factory(),
            'full_name' => fake()->name(),
            'username' => 'u_'.Str::lower(Str::random(12)),
            'email' => null,
            'phone' => null,
            // Same algorithm as the legacy app (password_hash, PASSWORD_DEFAULT).
            'password_hash' => static::$passwordHash ??= password_hash('test-password', PASSWORD_DEFAULT),
            'status' => 'active',
        ];
    }
}
