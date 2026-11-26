<?php

namespace Database\Factories;

use App\Models\Assessment;
use App\Models\AssessmentMark;
use App\Models\StudentEnrollment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AssessmentMark> */
class AssessmentMarkFactory extends Factory
{
    protected $model = AssessmentMark::class;

    public function definition(): array
    {
        return [
            'assessment_id' => Assessment::factory(),
            'student_enrollment_id' => StudentEnrollment::factory(),
            'entered_by' => User::factory(),
            'marks_obtained' => fake()->randomFloat(2, 0, 100),
            'feedback' => fake()->optional()->sentence(),
        ];
    }
}
