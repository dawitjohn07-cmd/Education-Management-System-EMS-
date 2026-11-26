<?php

namespace Database\Factories;

use App\Models\AssessmentMark;
use App\Models\AssessmentMarkCorrection;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AssessmentMarkCorrection> */
class AssessmentMarkCorrectionFactory extends Factory
{
    protected $model = AssessmentMarkCorrection::class;

    public function definition(): array
    {
        return [
            'assessment_mark_id' => AssessmentMark::factory(),
            'requested_by' => User::factory(),
            'reviewed_by' => null,
            'previous_marks' => 0,
            'requested_marks' => 1,
            'reason' => fake()->sentence(),
            'review_note' => null,
            'status' => 'pending',
            'reviewed_at' => null,
        ];
    }
}
