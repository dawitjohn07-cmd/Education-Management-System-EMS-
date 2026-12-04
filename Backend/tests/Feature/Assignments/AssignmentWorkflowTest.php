<?php

namespace Tests\Feature\Assignments;

use App\Models\ClassSubject;
use App\Models\Permission;
use App\Models\Role;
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

    public function test_record_officer_has_no_assignment_permissions_and_is_denied_all_assignment_endpoints(): void
    {
        $recordOfficerRole = Role::query()->where('name', 'record_officer')->firstOrFail();
        $viewSchoolPermission = Permission::query()->where('name', 'assignments.view_school')->firstOrFail();
        // Verify reseeding detaches prior assignment permissions from record_officer while preserving unrelated ones.
        $recordOfficerRole->permissions()->syncWithoutDetaching([$viewSchoolPermission->id]);
        $this->seed(EmsAccessControlSeeder::class);

        $this->assertFalse($recordOfficerRole->permissions()->where('name', 'assignments.view_school')->exists());
        $this->assertFalse($recordOfficerRole->permissions()->where('name', 'assignments.manage')->exists());
        $this->assertTrue($recordOfficerRole->permissions()->where('name', 'students.manage')->exists());
        $this->assertTrue($recordOfficerRole->permissions()->where('name', 'timetables.manage')->exists());
        $this->assertTrue($recordOfficerRole->permissions()->where('name', 'reports.view_school')->exists());

        $teacherRole = Role::query()->where('name', 'teacher')->firstOrFail();
        $directorRole = Role::query()->where('name', 'director')->firstOrFail();
        $this->assertTrue($teacherRole->permissions()->where('name', 'assignments.manage')->exists());
        $this->assertTrue($directorRole->permissions()->where('name', 'assignments.view_school')->exists());

        $scenario = $this->createAttendanceScenario();
        $classSubject = ClassSubject::query()->where('section_id', $scenario['section']->id)->firstOrFail();
        $teacherAssignment = $scenario['teacher']->assignments()->where('class_subject_id', $classSubject->id)->firstOrFail();

        $draftResponse = $this->actingAs($scenario['teacher_user'], 'sanctum')->postJson('/api/assignments', [
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => null,
            'class_subject_id' => $classSubject->id,
            'teacher_assignment_id' => $teacherAssignment->id,
            'title' => 'Geometry homework',
            'instructions' => 'Solve exercises 1 to 5.',
            'due_at' => now()->addDay()->toIso8601String(),
            'maximum_score' => 20,
        ])->assertCreated();
        $assignmentId = (int) $draftResponse->json('data.id');

        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->postJson("/api/assignments/{$assignmentId}/publish")
            ->assertOk();

        $studentUser = User::factory()->create();
        $this->assignRole($studentUser, 'student', 'Student');
        $scenario['student']->forceFill(['user_id' => $studentUser->id])->save();

        $submissionResponse = $this->actingAs($studentUser, 'sanctum')
            ->postJson("/api/assignments/{$assignmentId}/submissions", [
                'answer' => 'Completed all five geometry proofs.',
            ])
            ->assertCreated();
        $submissionId = (int) $submissionResponse->json('data.id');

        $recordOfficer = User::factory()->create();
        $this->assignRole($recordOfficer, 'record_officer', 'Record Officer');
        $recordOfficer->schools()->attach($scenario['school'], [
            'position' => 'Record Officer',
            'status' => 'active',
        ]);

        $payload = [
            'academic_year_id' => $scenario['academic_year']->id,
            'class_subject_id' => $classSubject->id,
            'teacher_assignment_id' => $teacherAssignment->id,
            'title' => 'Unauthorized officer work',
            'instructions' => 'Should be forbidden.',
            'due_at' => now()->addDay()->toIso8601String(),
        ];

        $this->actingAs($recordOfficer, 'sanctum')->getJson('/api/assignments')->assertForbidden();
        $this->postJson('/api/assignments', $payload)->assertForbidden();
        $this->putJson("/api/assignments/{$assignmentId}", $payload)->assertForbidden();
        $this->deleteJson("/api/assignments/{$assignmentId}")->assertForbidden();
        $this->postJson("/api/assignments/{$assignmentId}/publish")->assertForbidden();
        $this->getJson("/api/assignments/{$assignmentId}/submissions")->assertForbidden();
        $this->postJson("/api/assignments/{$assignmentId}/submissions", ['answer' => 'No access'])->assertForbidden();
        $this->postJson("/api/assignments/{$assignmentId}/submissions/{$submissionId}/grade", [
            'score' => 15,
            'feedback' => 'Should be forbidden',
        ])->assertForbidden();

        // Director, Teacher, and Student retain authorized access
        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $director->schools()->attach($scenario['school'], ['position' => 'Director', 'status' => 'active']);

        $this->actingAs($director, 'sanctum')
            ->getJson('/api/assignments')
            ->assertOk()
            ->assertJsonPath('data.0.id', $assignmentId);

        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->getJson("/api/assignments/{$assignmentId}/submissions")
            ->assertOk()
            ->assertJsonPath('data.0.id', $submissionId);

        $this->actingAs($studentUser, 'sanctum')
            ->getJson('/api/assignments')
            ->assertOk()
            ->assertJsonPath('data.0.id', $assignmentId);
    }
}
