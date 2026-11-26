<?php

namespace Database\Factories;

use App\Models\Assessment;
use App\Models\AssessmentResultBatch;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AssessmentResultBatch> */
class AssessmentResultBatchFactory extends Factory
{
    protected $model = AssessmentResultBatch::class;

    public function definition(): array
    {
        return [
            'assessment_id' => Assessment::factory(),
            'status' => 'draft',
            'submitted_by' => null,
            'submitted_at' => null,
            'reviewed_by' => null,
            'reviewed_at' => null,
            'review_note' => null,
            'published_by' => null,
            'published_at' => null,
            'revision' => 1,
        ];
    }

    public function submitted(?User $user = null): static
    {
        return $this->state(fn (): array => [
            'status' => 'submitted',
            'submitted_by' => $user?->id ?? User::factory(),
            'submitted_at' => now(),
        ]);
    }
}
