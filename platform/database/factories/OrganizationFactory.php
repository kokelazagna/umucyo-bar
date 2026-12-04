<?php

namespace Database\Factories;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Test-only organizations. Never run against real data.
 *
 * @extends Factory<Organization>
 */
class OrganizationFactory extends Factory
{
    protected $model = Organization::class;

    public function definition(): array
    {
        $slug = 'test-'.Str::lower(Str::random(10));

        return ['name' => 'Test '.$slug, 'slug' => $slug, 'status' => 'active'];
    }
}
