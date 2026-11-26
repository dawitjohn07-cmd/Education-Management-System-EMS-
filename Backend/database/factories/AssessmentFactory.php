<?php

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\Assessment;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Term;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Assessment> */
class AssessmentFactory extends Factory
{
    protected $model = Assessment::class;

    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'academic_year_id' => AcademicYear::factory(),
            'term_id' => Term::factory(),
            'school_class_id' => SchoolClass::factory(),
            'section_id' => Section::factory(),
            'subject_id' => Subject::factory(),
            'teacher_id' => Teacher::factory(),
            'created_by' => User::factory(),
            'title' => fake()->sentence(4),
            'type' => fake()->randomElement(['Quiz', 'Assignment', 'Test', 'Project']),
            'description' => fake()->optional()->paragraph(),
            'instructions' => fake()->optional()->paragraph(),
            'maximum_marks' => fake()->randomFloat(2, 1, 100),
            'assessment_date' => fake()->dateTimeBetween('-30 days', '+30 days')->format('Y-m-d'),
            'submission_deadline' => null,
            'status' => 'draft',
        ];
    }

    public function open(): static
    {
        return $this->state(fn (): array => ['status' => 'open']);
    }
}
