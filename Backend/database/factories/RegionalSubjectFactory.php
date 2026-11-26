<?php

namespace Database\Factories;

use App\Models\Region;
use App\Models\RegionalSubject;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<RegionalSubject> */
class RegionalSubjectFactory extends Factory
{
    protected $model = RegionalSubject::class;

    public function definition(): array
    {
        return [
            'region_id' => Region::factory(),
            'name' => fake()->unique()->words(2, true),
            'code' => Str::upper(fake()->unique()->bothify('REG-###')),
            'status' => 'active',
            'created_by' => User::factory(),
        ];
    }
}
