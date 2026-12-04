<?php

namespace Database\Factories;

use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Test-only roles (`roles.name` is globally unique). Never run against real data.
 *
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    protected $model = Role::class;

    public function definition(): array
    {
        return ['name' => 'test_role_'.Str::lower(Str::random(8)), 'description' => null];
    }
}
