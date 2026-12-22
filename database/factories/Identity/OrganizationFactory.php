<?php

namespace Database\Factories\Identity;

use App\Domains\Identity\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Organization>
 */
class OrganizationFactory extends Factory
{
    protected $model = Organization::class;

    public function definition(): array
    {
        $name = fake()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'timezone' => 'UTC',
            'currency' => 'USD',
            'usd_lkr_rate' => 300,
            'status' => 'active',
        ];
    }
}
