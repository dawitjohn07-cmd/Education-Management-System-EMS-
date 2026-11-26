<?php

namespace Tests\Feature\Assignments;

use App\Models\ClassSubject;
use App\Models\User;
use Database\Seeders\EmsAccessControlSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\CreatesAttendanceScenario;
use Tests\TestCase;

class AssignmentWorkflowTest extends TestCase
{
    use CreatesAttendanceScenario;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EmsAccessControlSeeder::class);
    }

    public function test_teacher_publishes_assignment_student_submits_and_teacher_grades(): void
    {
        $scenario = $this->createAttendanceScenario();
        $classSubject = ClassSubject::query()->where('section_id', $scenario['section']->id)->firstOrFail();
        $assignment = $scenario['teacher']->assignments()->where('class_subject_id', $classSubject->id)->firstOrFail();
        $draft = $this->actingAs($scenario['teacher_user'], 'sanctum')->postJson('/api/assignments', [
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => null,
            'class_subject_id' => $classSubject->id,
            'teacher_assignment_id' => $assignment->id,
            'title' => 'Fractions practice',
            'instructions' => 'Show your working for each question.',
            'due_at' => now()->addDay()->toIso8601String(),
            'maximum_score' => 10,
        ])->assertCreated()->assertJsonPath('data.status', 'draft');
        $assignmentId = $draft->json('data.id');

        $this->actingAs($scenario['teacher_user'], 'sanctum')->postJson('/api/assignments/'.$assignmentId.'/publish')
            ->assertOk()->assertJsonPath('data.status', 'published');

        $studentUser = User::factory()->create();
        $this->assignRole($studentUser, 'student', 'Student');
        $scenario['student']->forceFill(['user_id' => $studentUser->id])->save();
        $submission = $this->actingAs($studentUser, 'sanctum')->postJson('/api/assignments/'.$assignmentId.'/submissions', [
            'answer' => 'Each numerator is multiplied by the same factor.',
        ])->assertCreated();
        $submissionId = $submission->json('data.id');

        $this->actingAs($scenario['teacher_user'], 'sanctum')->postJson('/api/assignments/'.$assignmentId.'/submissions/'.$submissionId.'/grade', [
            'score' => 9,
            'feedback' => 'Clear working.',
        ])->assertOk()->assertJsonPath('data.status', 'graded')->assertJsonPath('data.score', '9.00');

        $this->actingAs($studentUser, 'sanctum')->getJson('/api/assignments')
            ->assertOk()->assertJsonPath('data.0.id', $assignmentId)
            ->assertJsonPath('data.0.submissions.0.feedback', 'Clear working.');
    }

    public function test_unrelated_teacher_cannot_view_or_manage_another_school_assignment(): void
    {
        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();
        $classSubject = ClassSubject::query()->where('section_id', $scenario['section']->id)->firstOrFail();
        $assignment = $scenario['teacher']->assignments()->where('class_subject_id', $classSubject->id)->firstOrFail();
        $this->actingAs($scenario['teacher_user'], 'sanctum')->postJson('/api/assignments', [
            'academic_year_id' => $scenario['academic_year']->id,
            'class_subject_id' => $classSubject->id,
            'teacher_assignment_id' => $assignment->id,
            'title' => 'Private class work',
            'instructions' => 'Complete the exercise.',
            'due_at' => now()->addDay()->toIso8601String(),
        ])->assertCreated();

        $this->actingAs($otherSchool['teacher_user'], 'sanctum')->getJson('/api/assignments')
            ->assertOk()->assertJsonCount(0, 'data');
    }
}
