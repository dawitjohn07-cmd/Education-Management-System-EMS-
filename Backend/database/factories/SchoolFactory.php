<?php

namespace Database\Factories;

use App\Models\Region;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<School> */
class SchoolFactory extends Factory
{
    protected $model = School::class;

    public function definition(): array
    {
        return [
            'region_id' => Region::factory(),
            'name' => fake()->unique()->company().' School',
            'code' => Str::upper(fake()->unique()->bothify('S-#####')),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->phoneNumber(),
            'address' => fake()->address(),
            'status' => 'active',
        ];
    }
}
