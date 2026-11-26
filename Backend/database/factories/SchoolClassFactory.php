<?php

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\SchoolClass;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SchoolClass> */
class SchoolClassFactory extends Factory
{
    protected $model = SchoolClass::class;

    public function definition(): array
    {
        return [
            'grade_level_id' => GradeLevel::factory(),
            'academic_year_id' => AcademicYear::factory(),
            'name' => fake()->randomElement(['Blue', 'Green', 'Red']),
        ];
    }
}
