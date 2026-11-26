<?php

namespace Database\Factories;

use App\Models\Region;
use App\Models\RegionalReportingPeriod;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RegionalReportingPeriod> */
class RegionalReportingPeriodFactory extends Factory
{
    protected $model = RegionalReportingPeriod::class;

    public function definition(): array
    {
        return [
            'region_id' => Region::factory(),
            'label' => fake()->unique()->words(2, true),
            'starts_on' => now()->startOfYear()->toDateString(),
            'ends_on' => now()->endOfYear()->toDateString(),
            'status' => 'active',
            'created_by' => User::factory(),
        ];
    }
}
