<?php

namespace Tests\Feature\Assessments;

use App\Models\Assessment;
use App\Models\AssessmentMark;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\GradingScale;
use App\Models\GradingScaleItem;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentParent;
use App\Models\Term;
use App\Models\User;
use Database\Seeders\EmsAccessControlSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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
        $term = Term::factory()->for($scenario['academic_year'])->create(['name' => 'Term 1', 'sequence' => 1]);
        $classSubject = $scenario['section']->classSubjects()->firstOrFail();

        $response = $this->actingAs($teacher, 'sanctum')->postJson('/api/assessments', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $classSubject->subject_id,
            'term_id' => $term->id,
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
        // Publishing an individual assessment populates Assessment marks without creating official final subject results yet.
        $this->actingAs($studentUser->fresh(), 'sanctum')->getJson('/api/results/me')->assertOk()
            ->assertJsonPath('data.assessment_results.0.marks_obtained', '17.50')
            ->assertJsonPath('data.assessment_results.0.feedback', 'Good work')
            ->assertJsonCount(0, 'data.subject_results')
            ->assertJsonCount(0, 'data.term_summaries');

        // Teacher submits, Director approves and publishes the Final Term Subject Result -> appears in Published results.
        $finalSubmit = $this->actingAs($teacher, 'sanctum')->postJson('/api/final-subject-results/submit', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $classSubject->subject_id,
            'term_id' => $term->id,
        ])->assertCreated();
        $finalId = (int) $finalSubmit->json('data.id');
        $this->actingAs($director, 'sanctum')->postJson("/api/final-subject-results/{$finalId}/review", ['decision' => 'approved'])->assertOk();
        $this->actingAs($director, 'sanctum')->postJson("/api/final-subject-results/{$finalId}/publish")->assertOk();

        $this->actingAs($studentUser->fresh(), 'sanctum')->getJson('/api/results/me')->assertOk()
            ->assertJsonPath('data.term_summaries.0.academic_year_id', $scenario['academic_year']->id)
            ->assertJsonPath('data.term_summaries.0.term_id', $term->id);
        $this->getJson('/api/results/students/'.$scenario['student']->id.'/transcript')
            ->assertOk()
            ->assertJsonPath('data.document_type', 'unofficial_student_transcript')
            ->assertJsonPath('data.student.id', $scenario['student']->id)
            ->assertJsonPath('data.subject_results.0.subject_id', $classSubject->subject_id);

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
        $destinationTerm = Term::factory()->for($destination['academic_year'])->create(['name' => 'Term 1', 'sequence' => 1]);
        $destinationSubjectId = $destination['section']->classSubjects()->firstOrFail()->subject_id;
        $destinationAssessment = Assessment::query()->create([
            'school_id' => $destination['school']->id,
            'academic_year_id' => $destination['academic_year']->id,
            'term_id' => $destinationTerm->id,
            'school_class_id' => $destination['section']->school_class_id,
            'section_id' => $destination['section']->id,
            'subject_id' => $destinationSubjectId,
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
        AssessmentMark::query()->create([
            'assessment_id' => $destinationAssessment->id,
            'student_enrollment_id' => $destination['enrollment']->id,
            'entered_by' => $destination['teacher_user']->id,
            'marks_obtained' => 12,
        ]);
        $destinationDirector = User::factory()->create();
        $this->assignRole($destinationDirector, 'director', 'Director');
        $this->grantPermissions($destinationDirector, ['results.approve', 'results.publish']);
        $destinationDirector->schools()->attach($destination['school'], ['position' => 'Director', 'status' => 'active']);
        $this->grantPermissions($destination['teacher_user'], ['assessments.manage', 'results.manage']);
        $destFinalId = (int) $this->actingAs($destination['teacher_user'], 'sanctum')->postJson('/api/final-subject-results/submit', [
            'section_id' => $destination['section']->id,
            'subject_id' => $destinationSubjectId,
            'term_id' => $destinationTerm->id,
        ])->assertCreated()->json('data.id');
        $this->actingAs($destinationDirector, 'sanctum')->postJson("/api/final-subject-results/{$destFinalId}/review", ['decision' => 'approved'])->assertOk();
        $this->actingAs($destinationDirector, 'sanctum')->postJson("/api/final-subject-results/{$destFinalId}/publish")->assertOk();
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

    public function test_assessment_attachment_upload_and_download_route_are_removed_while_draft_workflow_works(): void
    {
        Storage::fake('local');
        $scenario = $this->createAttendanceScenario();
        $otherScenario = $this->createAttendanceScenario();
        $teacher = $scenario['teacher_user'];
        $subjectId = $scenario['section']->classSubjects()->firstOrFail()->subject_id;
        $otherSubjectId = $otherScenario['section']->classSubjects()->firstOrFail()->subject_id;
        $this->grantPermissions($teacher, ['assessments.manage', 'results.manage']);

        $this->actingAs($teacher, 'sanctum')->postJson('/api/assessments', [
            'section_id' => $otherScenario['section']->id,
            'subject_id' => $otherSubjectId,
            'title' => 'Unauthorized cross-school quiz',
            'type' => 'Quiz',
            'maximum_marks' => 20,
        ])->assertNotFound();

        $createResponse = $this->actingAs($teacher, 'sanctum')->post('/api/assessments', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $subjectId,
            'title' => 'Vector kinematics quiz',
            'type' => 'Quiz',
            'maximum_marks' => 25,
            'attachment' => UploadedFile::fake()->create('ignored.pdf', 50, 'application/pdf'),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Vector kinematics quiz')
            ->assertJsonMissingPath('data.attachment')
            ->assertJsonPath('data.progress.graded', 0)
            ->assertJsonPath('data.progress.total', 1);

        $assessmentId = (int) $createResponse->json('data.id');
        $this->assertSame([], Storage::disk('local')->allFiles('assessments'));

        $this->actingAs($teacher, 'sanctum')
            ->getJson("/api/assessments/{$assessmentId}/attachment")
            ->assertNotFound();

        $this->actingAs($teacher, 'sanctum')->putJson("/api/assessments/{$assessmentId}", [
            'title' => 'Updated kinematics quiz',
            'maximum_marks' => 30,
        ])
            ->assertOk()
            ->assertJsonPath('data.title', 'Updated kinematics quiz')
            ->assertJsonMissingPath('data.attachment');
    }

    public function test_score_validation_progress_audit_trail_and_teacher_review_restrictions(): void
    {
        $scenario = $this->createAttendanceScenario();
        $teacher = $scenario['teacher_user'];
        $subjectId = $scenario['section']->classSubjects()->firstOrFail()->subject_id;
        $this->grantPermissions($teacher, ['assessments.manage', 'results.manage']);

        $studentUser = User::factory()->create();
        $this->assignRole($studentUser, 'student', 'Student');
        $scenario['student']->forceFill(['user_id' => $studentUser->id])->save();

        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $this->grantPermissions($director, ['results.approve', 'results.publish', 'results.view']);
        $director->schools()->attach($scenario['school'], ['position' => 'Director', 'status' => 'active']);

        $assessmentId = (int) $this->actingAs($teacher, 'sanctum')->postJson('/api/assessments', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $subjectId,
            'title' => 'Validation and audit test',
            'type' => 'Test',
            'maximum_marks' => 50,
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/assessments/{$assessmentId}/activate")->assertOk();

        // Reject negative, non-numeric, and over-maximum marks
        $this->putJson("/api/assessments/{$assessmentId}/marks", [
            'marks' => [[
                'student_enrollment_id' => $scenario['enrollment']->id,
                'marks_obtained' => -2,
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors('marks.0.marks_obtained');

        $this->putJson("/api/assessments/{$assessmentId}/marks", [
            'marks' => [[
                'student_enrollment_id' => $scenario['enrollment']->id,
                'marks_obtained' => 'not-a-number',
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors('marks.0.marks_obtained');

        $this->putJson("/api/assessments/{$assessmentId}/marks", [
            'marks' => [[
                'student_enrollment_id' => $scenario['enrollment']->id,
                'marks_obtained' => 50.5,
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors('marks.0.marks_obtained');

        // Save initial mark then update it to verify audit trail & progress
        $this->putJson("/api/assessments/{$assessmentId}/marks", [
            'marks' => [[
                'student_enrollment_id' => $scenario['enrollment']->id,
                'marks_obtained' => 40,
                'feedback' => 'Initial score',
            ]],
        ])->assertOk()->assertJsonPath('data.progress.graded', 1)->assertJsonPath('data.progress.total', 1);

        $updatedResponse = $this->putJson("/api/assessments/{$assessmentId}/marks", [
            'marks' => [[
                'student_enrollment_id' => $scenario['enrollment']->id,
                'marks_obtained' => 44,
                'feedback' => 'Recounted question 3',
            ]],
        ])->assertOk()
            ->assertJsonPath('data.marks.0.marks_obtained', '44.00')
            ->assertJsonPath('data.marks.0.changes.0.previous_marks', '40.00')
            ->assertJsonPath('data.marks.0.changes.0.new_marks', '44.00');

        $markId = (int) $updatedResponse->json('data.marks.0.id');

        // Submit for Director review
        $this->postJson("/api/assessments/{$assessmentId}/submit")
            ->assertOk()
            ->assertJsonPath('data.result_batch.status', 'submitted');

        // Teacher CANNOT approve, reject, or publish results
        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/assessments/{$assessmentId}/review", ['decision' => 'approved'])
            ->assertForbidden();
        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/assessments/{$assessmentId}/publish")
            ->assertForbidden();

        // Student CANNOT see unpublished (submitted) results
        $this->actingAs($studentUser, 'sanctum')
            ->getJson('/api/results/me')
            ->assertOk()
            ->assertJsonCount(0, 'data.assessment_results');

        // Director rejects -> teacher revises -> resubmits -> Director approves & publishes
        $this->actingAs($director, 'sanctum')
            ->postJson("/api/assessments/{$assessmentId}/review", [
                'decision' => 'rejected',
                'review_note' => 'Please verify question 2 scoring.',
            ])
            ->assertOk()
            ->assertJsonPath('data.result_batch.status', 'rejected')
            ->assertJsonPath('data.result_batch.review_note', 'Please verify question 2 scoring.');

        $this->actingAs($teacher, 'sanctum')->putJson("/api/assessments/{$assessmentId}/marks", [
            'marks' => [[
                'student_enrollment_id' => $scenario['enrollment']->id,
                'marks_obtained' => 45,
                'feedback' => 'Verified question 2.',
            ]],
        ])->assertOk()->assertJsonPath('data.result_batch.status', 'draft');

        $this->actingAs($teacher, 'sanctum')->postJson("/api/assessments/{$assessmentId}/submit")->assertOk();
        $this->actingAs($director, 'sanctum')->postJson("/api/assessments/{$assessmentId}/review", ['decision' => 'approved'])->assertOk();
        $this->actingAs($director, 'sanctum')->postJson("/api/assessments/{$assessmentId}/publish")->assertOk();

        // Teacher cannot directly edit published marks, must submit a correction request
        $this->actingAs($teacher, 'sanctum')->putJson("/api/assessments/{$assessmentId}/marks", [
            'marks' => [[
                'student_enrollment_id' => $scenario['enrollment']->id,
                'marks_obtained' => 48,
            ]],
        ])->assertForbidden();

        $this->actingAs($teacher, 'sanctum')->postJson("/api/assessments/{$assessmentId}/corrections", [
            'assessment_mark_id' => $markId,
            'requested_marks' => 47,
            'reason' => 'Bonus mark approved on re-evaluation sheet.',
        ])->assertCreated();
    }

    public function test_absent_is_distinct_from_zero_supports_partial_save_and_submission_and_does_not_average_into_published_results(): void
    {
        $scenario = $this->createAttendanceScenario();
        $teacher = $scenario['teacher_user'];
        $subjectId = $scenario['section']->classSubjects()->firstOrFail()->subject_id;
        $this->grantPermissions($teacher, ['assessments.manage', 'results.manage']);

        // Add second active student in the same section
        $absentStudent = Student::factory()->for($scenario['school'])->create([
            'first_name' => 'Absent',
            'last_name' => 'Student',
        ]);
        $absentEnrollment = StudentEnrollment::factory()
            ->for($absentStudent)
            ->for($scenario['academic_year'])
            ->for($scenario['section']->schoolClass, 'schoolClass')
            ->for($scenario['section'])
            ->create(['status' => 'active']);

        $zeroStudentUser = User::factory()->create();
        $this->assignRole($zeroStudentUser, 'student', 'Student');
        $scenario['student']->forceFill(['user_id' => $zeroStudentUser->id])->save();

        $absentStudentUser = User::factory()->create();
        $this->assignRole($absentStudentUser, 'student', 'Student');
        $absentStudent->forceFill(['user_id' => $absentStudentUser->id])->save();

        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $this->grantPermissions($director, ['results.approve', 'results.publish', 'results.view']);
        $director->schools()->attach($scenario['school'], ['position' => 'Director', 'status' => 'active']);
        $term = Term::factory()->for($scenario['academic_year'])->create(['name' => 'Term 1', 'sequence' => 1]);

        $assessmentId = (int) $this->actingAs($teacher, 'sanctum')->postJson('/api/assessments', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $subjectId,
            'term_id' => $term->id,
            'title' => 'Midterm Exam',
            'type' => 'Exam',
            'maximum_marks' => 100,
            'assessment_date' => now()->toDateString(),
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/assessments/{$assessmentId}/activate")->assertOk();

        // Blank non-absent score is rejected
        $this->putJson("/api/assessments/{$assessmentId}/marks", [
            'marks' => [[
                'student_enrollment_id' => $scenario['enrollment']->id,
                'marks_obtained' => null,
                'is_absent' => false,
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors('marks.0.marks_obtained');

        // Partial save: score Student 1 with 0 (valid numeric score, not absent); Student 2 remains missing
        $this->putJson("/api/assessments/{$assessmentId}/marks", [
            'marks' => [[
                'student_enrollment_id' => $scenario['enrollment']->id,
                'marks_obtained' => 0,
                'is_absent' => false,
                'feedback' => 'Submitted blank sheet.',
            ]],
        ])->assertOk()
            ->assertJsonPath('data.progress.entered', 1)
            ->assertJsonPath('data.progress.absent', 0)
            ->assertJsonPath('data.progress.missing', 1)
            ->assertJsonPath('data.progress.total', 2);

        // Cannot submit while 1 student is still missing
        $this->postJson("/api/assessments/{$assessmentId}/submit")->assertUnprocessable();

        // Mark Student 2 Absent (distinct from 0)
        $this->putJson("/api/assessments/{$assessmentId}/marks", [
            'marks' => [[
                'student_enrollment_id' => $absentEnrollment->id,
                'marks_obtained' => null,
                'is_absent' => true,
                'feedback' => 'Excused medical absence.',
            ]],
        ])->assertOk()
            ->assertJsonPath('data.progress.entered', 1)
            ->assertJsonPath('data.progress.absent', 1)
            ->assertJsonPath('data.progress.missing', 0)
            ->assertJsonPath('data.progress.graded', 2)
            ->assertJsonPath('data.progress.total', 2);

        // Submit -> marks become locked/read-only for teacher
        $this->postJson("/api/assessments/{$assessmentId}/submit")
            ->assertOk()
            ->assertJsonPath('data.result_batch.status', 'submitted');

        $this->putJson("/api/assessments/{$assessmentId}/marks", [
            'marks' => [[
                'student_enrollment_id' => $scenario['enrollment']->id,
                'marks_obtained' => 10,
                'is_absent' => false,
            ]],
        ])->assertForbidden();

        // Approve & publish individual assessment + Final Term Subject Result
        $this->actingAs($director, 'sanctum')->postJson("/api/assessments/{$assessmentId}/review", ['decision' => 'approved'])->assertOk();
        $this->actingAs($director, 'sanctum')->postJson("/api/assessments/{$assessmentId}/publish")->assertOk();

        $finalId = (int) $this->actingAs($teacher, 'sanctum')->postJson('/api/final-subject-results/submit', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $subjectId,
            'term_id' => $term->id,
        ])->assertCreated()->json('data.id');
        $this->actingAs($director, 'sanctum')->postJson("/api/final-subject-results/{$finalId}/review", ['decision' => 'approved'])->assertOk();
        $this->actingAs($director, 'sanctum')->postJson("/api/final-subject-results/{$finalId}/publish")->assertOk();

        // Student with score 0 sees 0.00 (0%), NOT Absent
        $this->actingAs($zeroStudentUser, 'sanctum')
            ->getJson('/api/results/me')
            ->assertOk()
            ->assertJsonPath('data.assessment_results.0.is_absent', false)
            ->assertJsonPath('data.assessment_results.0.marks_obtained', '0.00')
            ->assertJsonPath('data.subject_results.0.marks_obtained', '0.00')
            ->assertJsonPath('data.overall.percentage', 0);

        // Absent student sees is_absent=true, marks_obtained=null, and No graded marks (NOT 0%) in published subject results
        $this->actingAs($absentStudentUser, 'sanctum')
            ->getJson('/api/results/me')
            ->assertOk()
            ->assertJsonPath('data.assessment_results.0.is_absent', true)
            ->assertJsonPath('data.assessment_results.0.marks_obtained', null)
            ->assertJsonPath('data.subject_results.0.has_no_graded_marks', true)
            ->assertJsonPath('data.subject_results.0.marks_obtained', null)
            ->assertJsonPath('data.subject_results.0.percentage', null)
            ->assertJsonPath('data.overall.percentage', null);
    }

    public function test_confirmed_grading_boundaries_keep_assignments_separate_and_restrict_roles_before_publication(): void
    {
        $scenario = $this->createAttendanceScenario();
        $classSubject = $scenario['section']->classSubjects()->firstOrFail();
        $teacher = $scenario['teacher_user'];
        $this->grantPermissions($teacher, ['assessments.manage', 'results.manage']);

        $studentUser = User::factory()->create();
        $this->assignRole($studentUser, 'student', 'Student');
        $scenario['student']->forceFill(['user_id' => $studentUser->id])->save();

        $parentUser = User::factory()->create();
        $this->assignRole($parentUser, 'parent', 'Parent');
        $parent = StudentParent::query()->create([
            'user_id' => $parentUser->id,
            'first_name' => 'Boundary',
            'last_name' => 'Parent',
        ]);
        $parent->students()->attach($scenario['student'], ['relationship' => 'parent', 'is_primary_contact' => true]);

        $recordOfficer = User::factory()->create();
        $this->assignRole($recordOfficer, 'record_officer', 'Record Officer');
        $recordOfficer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        // Graded assignment remains completely separate from assessment results
        $assignment = Assignment::query()->create([
            'school_id' => $scenario['school']->id,
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => null,
            'school_class_id' => $scenario['section']->school_class_id,
            'section_id' => $scenario['section']->id,
            'subject_id' => $classSubject->subject_id,
            'class_subject_id' => $classSubject->id,
            'teacher_assignment_id' => $scenario['teacher']->assignments()->firstOrFail()->id,
            'created_by' => $teacher->id,
            'title' => 'Separate Assignment Work',
            'instructions' => 'Complete and submit online.',
            'due_at' => now()->addWeek(),
            'maximum_score' => 50,
            'status' => 'published',
            'published_at' => now(),
        ]);
        AssignmentSubmission::query()->create([
            'assignment_id' => $assignment->id,
            'student_enrollment_id' => $scenario['enrollment']->id,
            'answer' => 'Completed work',
            'score' => 45,
            'status' => 'graded',
            'submitted_at' => now(),
            'graded_by' => $teacher->id,
            'graded_at' => now(),
        ]);

        // Assessment created and submitted for review (not yet published)
        $assessmentId = (int) $this->actingAs($teacher, 'sanctum')->postJson('/api/assessments', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $classSubject->subject_id,
            'title' => 'Raw Mark Quiz',
            'type' => 'Quiz',
            'maximum_marks' => 30,
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/assessments/{$assessmentId}/activate")->assertOk();
        $this->putJson("/api/assessments/{$assessmentId}/marks", [
            'marks' => [[
                'student_enrollment_id' => $scenario['enrollment']->id,
                'marks_obtained' => 24,
            ]],
        ])->assertOk();
        $this->postJson("/api/assessments/{$assessmentId}/submit")->assertOk();

        // Student & Parent cannot access raw assessments/rankings, and see 0 assessment results before publication
        $this->actingAs($studentUser, 'sanctum')->getJson('/api/assessments')->assertForbidden();
        $this->getJson("/api/assessments/{$assessmentId}")->assertNotFound();
        $this->getJson('/api/rankings?school_id='.$scenario['school']->id.'&academic_year_id='.$scenario['academic_year']->id.'&scope=school')->assertForbidden();
        $this->getJson('/api/results/me')
            ->assertOk()
            ->assertJsonCount(0, 'data.assessment_results')
            ->assertJsonCount(0, 'data.subject_results');

        $this->actingAs($parentUser, 'sanctum')->getJson('/api/assessments')->assertForbidden();
        $this->getJson('/api/results/students/'.$scenario['student']->id)
            ->assertOk()
            ->assertJsonCount(0, 'data.assessment_results');

        // Record Officer can view assessments and preview rankings, but cannot enter marks, review, or publish
        $this->actingAs($recordOfficer, 'sanctum')->getJson('/api/assessments')->assertOk();
        $this->getJson('/api/rankings?school_id='.$scenario['school']->id.'&academic_year_id='.$scenario['academic_year']->id.'&scope=section&section_id='.$scenario['section']->id)
            ->assertOk();
        $this->postJson('/api/assessments', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $classSubject->subject_id,
            'title' => 'Blocked Officer Assessment',
            'type' => 'Quiz',
            'maximum_marks' => 10,
        ])->assertForbidden();
        $this->putJson("/api/assessments/{$assessmentId}/marks", [
            'marks' => [[
                'student_enrollment_id' => $scenario['enrollment']->id,
                'marks_obtained' => 29,
            ]],
        ])->assertForbidden();
        $this->postJson("/api/assessments/{$assessmentId}/review", ['decision' => 'approved'])->assertForbidden();
        $this->postJson("/api/assessments/{$assessmentId}/publish")->assertForbidden();
    }

    public function test_combined_published_assessments_use_unweighted_raw_totals_with_half_up_two_decimal_rounding(): void
    {
        $scenario = $this->createAttendanceScenario();
        $classSubject = $scenario['section']->classSubjects()->firstOrFail();
        $teacher = $scenario['teacher_user'];
        $this->grantPermissions($teacher, ['assessments.manage', 'results.manage']);

        $studentUser = User::factory()->create();
        $this->assignRole($studentUser, 'student', 'Student');
        $scenario['student']->forceFill(['user_id' => $studentUser->id])->save();

        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $this->grantPermissions($director, ['results.approve', 'results.publish', 'results.view']);
        $director->schools()->attach($scenario['school'], ['position' => 'Director', 'status' => 'active']);
        $term = Term::factory()->for($scenario['academic_year'])->create(['name' => 'Term 1', 'sequence' => 1]);

        // Assessment 1: 17 / 20 = 85.00%
        $a1 = (int) $this->actingAs($teacher, 'sanctum')->postJson('/api/assessments', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $classSubject->subject_id,
            'term_id' => $term->id,
            'title' => 'Quiz 1',
            'type' => 'Quiz',
            'maximum_marks' => 20,
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/assessments/{$a1}/activate")->assertOk();
        $this->putJson("/api/assessments/{$a1}/marks", [
            'marks' => [['student_enrollment_id' => $scenario['enrollment']->id, 'marks_obtained' => 17]],
        ])->assertOk()->assertJsonPath('data.marks.0.percentage', 85);
        $this->postJson("/api/assessments/{$a1}/submit")->assertOk();
        $this->actingAs($director, 'sanctum')->postJson("/api/assessments/{$a1}/review", ['decision' => 'approved'])->assertOk();
        $this->actingAs($director, 'sanctum')->postJson("/api/assessments/{$a1}/publish")->assertOk();

        // Assessment 2: 20.00 / 24.00 = 83.3333...% -> 83.33%; combined: (17 + 20) / (20 + 24) = 37 / 44 = 84.0909...% -> 84.09%
        $a2 = (int) $this->actingAs($teacher, 'sanctum')->postJson('/api/assessments', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $classSubject->subject_id,
            'term_id' => $term->id,
            'title' => 'Midterm 2',
            'type' => 'Test',
            'maximum_marks' => 24,
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/assessments/{$a2}/activate")->assertOk();
        $this->putJson("/api/assessments/{$a2}/marks", [
            'marks' => [['student_enrollment_id' => $scenario['enrollment']->id, 'marks_obtained' => 20]],
        ])->assertOk();
        $this->postJson("/api/assessments/{$a2}/submit")->assertOk();
        $this->actingAs($director, 'sanctum')->postJson("/api/assessments/{$a2}/review", ['decision' => 'approved'])->assertOk();
        $this->actingAs($director, 'sanctum')->postJson("/api/assessments/{$a2}/publish")->assertOk();

        // Assessment 3: Absent excluded from numerator & denominator
        $a3Absent = (int) $this->actingAs($teacher, 'sanctum')->postJson('/api/assessments', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $classSubject->subject_id,
            'term_id' => $term->id,
            'title' => 'Absent Exam',
            'type' => 'Exam',
            'maximum_marks' => 100,
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/assessments/{$a3Absent}/activate")->assertOk();
        $this->putJson("/api/assessments/{$a3Absent}/marks", [
            'marks' => [['student_enrollment_id' => $scenario['enrollment']->id, 'marks_obtained' => null, 'is_absent' => true]],
        ])->assertOk()->assertJsonPath('data.marks.0.percentage', null);
        $this->postJson("/api/assessments/{$a3Absent}/submit")->assertOk();
        $this->actingAs($director, 'sanctum')->postJson("/api/assessments/{$a3Absent}/review", ['decision' => 'approved'])->assertOk();
        $this->actingAs($director, 'sanctum')->postJson("/api/assessments/{$a3Absent}/publish")->assertOk();

        $finalId = (int) $this->actingAs($teacher, 'sanctum')->postJson('/api/final-subject-results/submit', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $classSubject->subject_id,
            'term_id' => $term->id,
        ])->assertCreated()->json('data.id');
        $this->actingAs($director, 'sanctum')->postJson("/api/final-subject-results/{$finalId}/review", ['decision' => 'approved'])->assertOk();
        $this->actingAs($director, 'sanctum')->postJson("/api/final-subject-results/{$finalId}/publish")->assertOk();

        $results = $this->actingAs($studentUser, 'sanctum')->getJson('/api/results/me')->assertOk();
        $results->assertJsonPath('data.subject_results.0.marks_obtained', '37.00')
            ->assertJsonPath('data.subject_results.0.maximum_marks', '44.00')
            ->assertJsonPath('data.overall.marks_obtained', '37.00')
            ->assertJsonPath('data.overall.maximum_marks', '44.00');
        $this->assertEquals(84.09, $results->json('data.subject_results.0.percentage'));
        $this->assertEquals(84.09, $results->json('data.overall.percentage'));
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
