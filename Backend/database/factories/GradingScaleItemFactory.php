<?php

namespace Database\Factories;

use App\Models\GradingScale;
use App\Models\GradingScaleItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<GradingScaleItem> */
class GradingScaleItemFactory extends Factory
{
    protected $model = GradingScaleItem::class;

    public function definition(): array
    {
        return [
            'grading_scale_id' => GradingScale::factory(),
            'grade' => fake()->randomElement(['A', 'B', 'C', 'D', 'F']),
            'minimum_percent' => 0,
            'maximum_percent' => 100,
            'grade_point' => null,
            'description' => null,
            'sort_order' => 0,
        ];
    }
}
