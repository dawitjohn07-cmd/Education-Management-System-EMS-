<?php

namespace Tests\Feature\Assessments;

use App\Models\Assessment;
use App\Models\AssessmentMark;
use App\Models\GradingScale;
use App\Models\GradingScaleItem;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Student;
use App\Models\StudentParent;
use App\Models\User;
use Database\Seeders\EmsAccessControlSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\CreatesAttendanceScenario;
use Tests\TestCase;

class AssessmentResultsWorkflowTest extends TestCase
{
    use CreatesAttendanceScenario;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EmsAccessControlSeeder::class);
    }

    public function test_teacher_can_submit_results_for_director_approval_and_student_can_view_after_publication(): void
    {
        $scenario = $this->createAttendanceScenario();
        $teacher = $scenario['teacher_user'];
        $this->grantPermissions($teacher, ['assessments.manage', 'results.manage']);

        $response = $this->actingAs($teacher, 'sanctum')->postJson('/api/assessments', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $scenario['section']->classSubjects()->firstOrFail()->subject_id,
            'title' => 'Term quiz',
            'type' => 'Quiz',
            'maximum_marks' => 20,
            'assessment_date' => now()->toDateString(),
        ])->assertCreated();
        $assessmentId = $response->json('data.id');

        $this->postJson("/api/assessments/{$assessmentId}/activate")->assertOk();
        $this->putJson("/api/assessments/{$assessmentId}/marks", [
            'marks' => [[
                'student_enrollment_id' => $scenario['enrollment']->id,
                'marks_obtained' => 20.01,
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors('marks.0.marks_obtained');
        $this->putJson("/api/assessments/{$assessmentId}/marks", [
            'marks' => [[
                'student_enrollment_id' => $scenario['enrollment']->id,
                'marks_obtained' => 17.5,
                'feedback' => 'Good work',
            ]],
        ])->assertOk();
        $this->postJson("/api/assessments/{$assessmentId}/submit")->assertOk()
            ->assertJsonPath('data.result_batch.status', 'submitted');

        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $this->grantPermissions($director, ['results.approve', 'results.publish']);
        $director->schools()->attach($scenario['school'], ['position' => 'Director', 'status' => 'active']);
        $this->actingAs($director, 'sanctum')
            ->postJson("/api/assessments/{$assessmentId}/review", ['decision' => 'approved'])
            ->assertOk()->assertJsonPath('data.result_batch.status', 'approved');
        $studentUser = User::factory()->create();
        $this->assignRole($studentUser, 'student', 'Student');
        $scenario['student']->forceFill(['user_id' => $studentUser->id])->save();
        $this->actingAs($studentUser, 'sanctum')->getJson('/api/results/students/'.$scenario['student']->id.'/transcript')
            ->assertOk()
            ->assertJsonPath('data.document_type', 'unofficial_student_transcript')
            ->assertJsonCount(0, 'data.assessment_results');
        $this->actingAs($studentUser->fresh(), 'sanctum')->getJson('/api/results/me')->assertOk()
            ->assertJsonCount(0, 'data.assessment_results');
        $this->actingAs($director, 'sanctum')->postJson("/api/assessments/{$assessmentId}/publish")
            ->assertOk()->assertJsonPath('data.result_batch.status', 'published');
        $this->actingAs($studentUser->fresh(), 'sanctum')->getJson('/api/results/me')->assertOk()
            ->assertJsonPath('data.assessment_results.0.marks_obtained', '17.50')
            ->assertJsonPath('data.assessment_results.0.feedback', 'Good work')
            ->assertJsonPath('data.term_summaries.0.academic_year_id', $scenario['academic_year']->id)
            ->assertJsonPath('data.term_summaries.0.term_id', null);
        $this->getJson('/api/results/students/'.$scenario['student']->id.'/transcript')
            ->assertOk()
            ->assertJsonPath('data.document_type', 'unofficial_student_transcript')
            ->assertJsonPath('data.student.id', $scenario['student']->id)
            ->assertJsonPath('data.subject_results.0.subject_id', $scenario['section']->classSubjects()->firstOrFail()->subject_id);

        $destination = $this->createAttendanceScenario();
        $scenario['enrollment']->forceFill(['status' => 'transferred'])->save();
        $scenario['student']->forceFill(['school_id' => $destination['school']->id])->save();
        $destinationEnrollment = $scenario['student']->enrollments()->create([
            'academic_year_id' => $destination['academic_year']->id,
            'school_class_id' => $destination['section']->school_class_id,
            'section_id' => $destination['section']->id,
            'enrolled_on' => now()->toDateString(),
            'status' => 'active',
        ]);
        $destinationAssessment = Assessment::query()->create([
            'school_id' => $destination['school']->id,
            'academic_year_id' => $destination['academic_year']->id,
            'term_id' => null,
            'school_class_id' => $destination['section']->school_class_id,
            'section_id' => $destination['section']->id,
            'subject_id' => $destination['section']->classSubjects()->firstOrFail()->subject_id,
            'teacher_id' => $destination['teacher']->id,
            'created_by' => $destination['teacher_user']->id,
            'title' => 'Destination school assessment',
            'type' => 'Test',
            'maximum_marks' => 20,
            'status' => 'closed',
        ]);
        $destinationAssessment->resultBatch()->create(['status' => 'published', 'revision' => 1]);
        AssessmentMark::query()->create([
            'assessment_id' => $destinationAssessment->id,
            'student_enrollment_id' => $destinationEnrollment->id,
            'entered_by' => $destination['teacher_user']->id,
            'marks_obtained' => 10,
        ]);
        $sourceScale = GradingScale::factory()->for($scenario['school'])->create(['name' => 'Source school scale']);
        GradingScaleItem::factory()->for($sourceScale)->create([
            'grade' => 'S',
            'minimum_percent' => 0,
            'maximum_percent' => 100,
        ]);
        $destinationScale = GradingScale::factory()->for($destination['school'])->create(['name' => 'Destination school scale']);
        GradingScaleItem::factory()->for($destinationScale)->create([
            'grade' => 'D',
            'minimum_percent' => 0,
            'maximum_percent' => 100,
        ]);

        $this->actingAs($studentUser->fresh(), 'sanctum')->getJson('/api/results/me')
            ->assertOk()
            ->assertJsonPath('data.student.school_id', $destination['school']->id)
            ->assertJsonPath('data.grading_scale', null)
            ->assertJsonCount(2, 'data.assessment_results')
            ->assertJsonFragment(['school_name' => $scenario['school']->name])
            ->assertJsonPath('data.subject_results.0.school_id', $scenario['school']->id)
            ->assertJsonPath('data.subject_results.0.school_name', $scenario['school']->name)
            ->assertJsonPath('data.subject_results.0.grade', 'S')
            ->assertJsonPath('data.subject_results.1.school_name', $destination['school']->name)
            ->assertJsonPath('data.subject_results.1.grade', 'D')
            ->assertJsonPath('data.overall.grade', null);
        $this->actingAs($studentUser, 'sanctum')
            ->getJson('/api/results/students/'.$scenario['student']->id.'/transcript')
            ->assertOk()
            ->assertJsonPath('data.document_type', 'unofficial_student_transcript')
            ->assertJsonCount(2, 'data.assessment_results')
            ->assertJsonPath('data.grading_scale', null)
            ->assertJsonPath('data.subject_results.0.school_id', $scenario['school']->id)
            ->assertJsonPath('data.subject_results.0.grade', 'S')
            ->assertJsonPath('data.subject_results.1.school_id', $destination['school']->id)
            ->assertJsonPath('data.subject_results.1.grade', 'D')
            ->assertJsonPath('data.overall.grade', null);

        $unrelatedStudentUser = User::factory()->create();
        $this->assignRole($unrelatedStudentUser, 'student', 'Student');
        Student::factory()->for($scenario['school'])->create(['user_id' => $unrelatedStudentUser->id]);
        $this->actingAs($unrelatedStudentUser, 'sanctum')
            ->getJson('/api/results/students/'.$scenario['student']->id.'/transcript')
            ->assertNotFound();
    }

    public function test_parent_can_view_only_linked_child_published_results(): void
    {
        $scenario = $this->createAttendanceScenario();
        $parentUser = User::factory()->create();
        $this->assignRole($parentUser, 'parent', 'Parent');
        $parent = StudentParent::query()->create([
            'user_id' => $parentUser->id,
            'first_name' => 'Linked',
            'last_name' => 'Parent',
        ]);
        $parent->students()->attach($scenario['student'], ['relationship' => 'parent', 'is_primary_contact' => true]);

        $assessment = Assessment::query()->create([
            'school_id' => $scenario['school']->id,
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => null,
            'school_class_id' => $scenario['section']->school_class_id,
            'section_id' => $scenario['section']->id,
            'subject_id' => $scenario['section']->classSubjects()->firstOrFail()->subject_id,
            'teacher_id' => $scenario['teacher']->id,
            'created_by' => $scenario['teacher_user']->id,
            'title' => 'Published family result',
            'type' => 'Test',
            'maximum_marks' => 100,
            'status' => 'closed',
        ]);
        $assessment->resultBatch()->create(['status' => 'published', 'revision' => 1]);
        AssessmentMark::query()->create([
            'assessment_id' => $assessment->id,
            'student_enrollment_id' => $scenario['enrollment']->id,
            'entered_by' => $scenario['teacher_user']->id,
            'marks_obtained' => 84,
        ]);
        $unpublished = Assessment::query()->create([
            'school_id' => $scenario['school']->id,
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => null,
            'school_class_id' => $scenario['section']->school_class_id,
            'section_id' => $scenario['section']->id,
            'subject_id' => $scenario['section']->classSubjects()->firstOrFail()->subject_id,
            'teacher_id' => $scenario['teacher']->id,
            'created_by' => $scenario['teacher_user']->id,
            'title' => 'Not published to families',
            'type' => 'Test',
            'maximum_marks' => 100,
            'status' => 'closed',
        ]);
        $unpublished->resultBatch()->create(['status' => 'approved', 'revision' => 1]);
        AssessmentMark::query()->create([
            'assessment_id' => $unpublished->id,
            'student_enrollment_id' => $scenario['enrollment']->id,
            'entered_by' => $scenario['teacher_user']->id,
            'marks_obtained' => 99,
        ]);

        $this->actingAs($parentUser, 'sanctum')->getJson('/api/results/children')
            ->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/results/students/'.$scenario['student']->id.'/transcript')
            ->assertOk()
            ->assertJsonPath('data.document_type', 'unofficial_student_transcript')
            ->assertJsonCount(1, 'data.assessment_results')
            ->assertJsonPath('data.assessment_results.0.marks_obtained', '84.00');

        $unrelatedParent = User::factory()->create();
        $this->assignRole($unrelatedParent, 'parent', 'Parent');
        StudentParent::query()->create([
            'user_id' => $unrelatedParent->id,
            'first_name' => 'Unrelated',
            'last_name' => 'Parent',
        ]);
        $this->actingAs($unrelatedParent, 'sanctum')
            ->getJson('/api/results/students/'.$scenario['student']->id.'/transcript')
            ->assertNotFound();
    }

    public function test_teacher_cannot_create_assessment_for_an_unassigned_section(): void
    {
        $scenario = $this->createAttendanceScenario();
        $otherScenario = $this->createAttendanceScenario();
        $teacher = $scenario['teacher_user'];
        $this->grantPermissions($teacher, ['assessments.manage']);

        $this->actingAs($teacher, 'sanctum')->postJson('/api/assessments', [
            'section_id' => $otherScenario['section']->id,
            'subject_id' => $otherScenario['section']->classSubjects()->firstOrFail()->subject_id,
            'title' => 'Unauthorized quiz',
            'type' => 'Quiz',
            'maximum_marks' => 10,
        ])->assertNotFound();
    }

    public function test_director_cannot_review_results_from_another_school(): void
    {
        $scenario = $this->createAttendanceScenario();
        $teacher = $scenario['teacher_user'];
        $this->grantPermissions($teacher, ['assessments.manage', 'results.manage']);
        $assessmentId = $this->actingAs($teacher, 'sanctum')->postJson('/api/assessments', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $scenario['section']->classSubjects()->firstOrFail()->subject_id,
            'title' => 'School boundary quiz',
            'type' => 'Quiz',
            'maximum_marks' => 10,
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/assessments/{$assessmentId}/activate")->assertOk();
        $this->putJson("/api/assessments/{$assessmentId}/marks", ['marks' => [[
            'student_enrollment_id' => $scenario['enrollment']->id,
            'marks_obtained' => 8,
        ]]])->assertOk();
        $this->postJson("/api/assessments/{$assessmentId}/submit")->assertOk();

        $otherSchool = $this->createAttendanceScenario()['school'];
        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $this->grantPermissions($director, ['results.approve']);
        $director->schools()->attach($otherSchool, ['position' => 'Director', 'status' => 'active']);

        $this->actingAs($director, 'sanctum')
            ->postJson("/api/assessments/{$assessmentId}/review", ['decision' => 'approved'])
            ->assertNotFound();
    }

    /** @param list<string> $names */
    private function grantPermissions(User $user, array $names): void
    {
        $roleIds = $user->roles()->pluck('roles.id');
        $permissionIds = Permission::query()->whereIn('name', $names)->pluck('id');
        foreach (Role::query()->whereIn('id', $roleIds)->get() as $role) {
            $role->permissions()->syncWithoutDetaching($permissionIds);
        }
    }
}
