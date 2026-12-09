<?php

namespace Tests\Feature\Assessments;

use App\Models\Assessment;
use App\Models\AssessmentMark;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\ClassSubject;
use App\Models\GradingScale;
use App\Models\GradingScaleItem;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentParent;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\Term;
use App\Models\User;
use App\Notifications\AssessmentWorkflowNotification;
use Database\Seeders\EmsAccessControlSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\CreatesAttendanceScenario;
use Tests\TestCase;

class FinalSubjectResultWorkflowTest extends TestCase
{
    use CreatesAttendanceScenario;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EmsAccessControlSeeder::class);
    }

    public function test_combined_assessment_and_assignment_calculation_normalization_cap_and_double_counting_protection(): void
    {
        $scenario = $this->createAttendanceScenario();
        $teacher = $scenario['teacher_user'];
        $this->grantPermissions($teacher, ['assessments.manage', 'results.manage']);
        $classSubject = ClassSubject::query()->where('section_id', $scenario['section']->id)->firstOrFail();
        $teacherAssignment = $scenario['teacher']->assignments()->where('class_subject_id', $classSubject->id)->firstOrFail();
        $term = Term::factory()->for($scenario['academic_year'])->create(['name' => 'Term 1', 'sequence' => 1]);
        $otherTerm = Term::factory()->for($scenario['academic_year'])->create(['name' => 'Term 2', 'sequence' => 2]);

        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $this->grantPermissions($director, ['results.approve', 'results.publish', 'results.view']);
        $director->schools()->attach($scenario['school'], ['position' => 'Director', 'status' => 'active']);

        $scale = GradingScale::factory()->for($scenario['school'])->create(['name' => 'Standard Scale', 'is_active' => true]);
        GradingScaleItem::factory()->for($scale)->create(['grade' => 'A', 'minimum_percent' => 80, 'maximum_percent' => 100]);
        GradingScaleItem::factory()->for($scale)->create(['grade' => 'B', 'minimum_percent' => 70, 'maximum_percent' => 79.99]);

        // Student A: Assessment 80/100 + Graded Assignment 45/50 => 125/150 = 83.33% (Grade A), NOT 125%
        // Student B: Legacy DB extra credit 55/50 on Assignment + 100/100 on Assessment => 155/150 capped at 100.00%
        $studentA = $scenario['student'];
        $enrollmentA = $scenario['enrollment'];
        $studentAUser = User::factory()->create();
        $this->assignRole($studentAUser, 'student', 'Student');
        $studentA->forceFill(['user_id' => $studentAUser->id])->save();

        $studentB = Student::factory()->for($scenario['school'])->create(['first_name' => 'Cap', 'last_name' => 'Test']);
        $enrollmentB = StudentEnrollment::factory()
            ->for($studentB)
            ->for($scenario['academic_year'])
            ->for($scenario['section']->schoolClass, 'schoolClass')
            ->for($scenario['section'])
            ->create(['status' => 'active']);
        $studentBUser = User::factory()->create();
        $this->assignRole($studentBUser, 'student', 'Student');
        $studentB->forceFill(['user_id' => $studentBUser->id])->save();

        // Published assessment in Term 1 (100 max)
        $assessmentId = (int) $this->actingAs($teacher, 'sanctum')->postJson('/api/assessments', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $classSubject->subject_id,
            'term_id' => $term->id,
            'title' => 'Term 1 Exam',
            'type' => 'Exam',
            'maximum_marks' => 100,
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/assessments/{$assessmentId}/activate")->assertOk();
        // API rejects marks > maximum_marks even with 100% cap rule
        $this->putJson("/api/assessments/{$assessmentId}/marks", [
            'marks' => [['student_enrollment_id' => $enrollmentA->id, 'marks_obtained' => 105]],
        ])->assertUnprocessable();
        $this->putJson("/api/assessments/{$assessmentId}/marks", [
            'marks' => [
                ['student_enrollment_id' => $enrollmentA->id, 'marks_obtained' => 80],
                ['student_enrollment_id' => $enrollmentB->id, 'marks_obtained' => 100],
            ],
        ])->assertOk();
        $this->postJson("/api/assessments/{$assessmentId}/submit")->assertOk();
        $this->actingAs($director, 'sanctum')->postJson("/api/assessments/{$assessmentId}/review", ['decision' => 'approved'])->assertOk();
        $this->actingAs($director, 'sanctum')->postJson("/api/assessments/{$assessmentId}/publish")->assertOk();

        // Graded assignment in Term 1 (50 max) + unrelated Term 2 assignment that must be excluded
        $term1Assignment = Assignment::query()->create([
            'school_id' => $scenario['school']->id,
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => $term->id,
            'section_id' => $scenario['section']->id,
            'class_subject_id' => $classSubject->id,
            'teacher_assignment_id' => $teacherAssignment->id,
            'created_by' => $teacher->id,
            'title' => 'Term 1 Lab Assignment',
            'instructions' => 'Submit lab report.',
            'due_at' => now()->addDay(),
            'maximum_score' => 50,
            'status' => 'published',
            'published_at' => now(),
        ]);
        AssignmentSubmission::query()->create([
            'assignment_id' => $term1Assignment->id,
            'student_enrollment_id' => $enrollmentA->id,
            'answer' => 'A lab work',
            'score' => 45,
            'status' => 'graded',
            'submitted_at' => now(),
            'graded_by' => $teacher->id,
            'graded_at' => now(),
        ]);
        AssignmentSubmission::query()->create([
            'assignment_id' => $term1Assignment->id,
            'student_enrollment_id' => $enrollmentB->id,
            'answer' => 'B legacy extra-credit work',
            'score' => 55,
            'status' => 'graded',
            'submitted_at' => now(),
            'graded_by' => $teacher->id,
            'graded_at' => now(),
        ]);

        // Unrelated Term 2 assignment must NOT pollute Term 1 final result
        $otherTermAssignment = Assignment::query()->create([
            'school_id' => $scenario['school']->id,
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => $otherTerm->id,
            'section_id' => $scenario['section']->id,
            'class_subject_id' => $classSubject->id,
            'teacher_assignment_id' => $teacherAssignment->id,
            'created_by' => $teacher->id,
            'title' => 'Term 2 Assignment',
            'instructions' => 'Other term work.',
            'due_at' => now()->addWeeks(4),
            'maximum_score' => 100,
            'status' => 'published',
            'published_at' => now(),
        ]);
        AssignmentSubmission::query()->create([
            'assignment_id' => $otherTermAssignment->id,
            'student_enrollment_id' => $enrollmentA->id,
            'answer' => 'Wrong term',
            'score' => 10,
            'status' => 'graded',
            'submitted_at' => now(),
            'graded_by' => $teacher->id,
            'graded_at' => now(),
        ]);

        // Before Final Result publication, student sees assessment_results but 0 subject_results
        $beforePublish = $this->actingAs($studentAUser, 'sanctum')->getJson('/api/results/me')->assertOk();
        $beforePublish->assertJsonCount(1, 'data.assessment_results')
            ->assertJsonCount(0, 'data.subject_results');

        // Teacher previews combined final subject results
        $preview = $this->actingAs($teacher, 'sanctum')
            ->getJson("/api/final-subject-results/preview?section_id={$scenario['section']->id}&subject_id={$classSubject->subject_id}&term_id={$term->id}")
            ->assertOk();
        $rowsByEnrollment = collect($preview->json('data.rows'))->keyBy('student_enrollment_id');
        $this->assertSame('125.00', $rowsByEnrollment->get($enrollmentA->id)['earned_marks']);
        $this->assertSame('150.00', $rowsByEnrollment->get($enrollmentA->id)['maximum_marks']);
        $this->assertEquals(83.33, $rowsByEnrollment->get($enrollmentA->id)['percentage']);
        $this->assertSame('A', $rowsByEnrollment->get($enrollmentA->id)['grade']);
        $this->assertSame('155.00', $rowsByEnrollment->get($enrollmentB->id)['earned_marks']);
        $this->assertSame('150.00', $rowsByEnrollment->get($enrollmentB->id)['maximum_marks']);
        $this->assertEquals(100.0, $rowsByEnrollment->get($enrollmentB->id)['percentage']);

        // Whole-section submit -> locked for teacher -> Director approve -> Director publish
        $submit = $this->actingAs($teacher, 'sanctum')->postJson('/api/final-subject-results/submit', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $classSubject->subject_id,
            'term_id' => $term->id,
        ])->assertCreated()->assertJsonPath('data.status', 'submitted');
        $finalId = (int) $submit->json('data.id');

        // Teacher cannot re-submit while awaiting Director review
        $this->actingAs($teacher, 'sanctum')->postJson('/api/final-subject-results/submit', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $classSubject->subject_id,
            'term_id' => $term->id,
        ])->assertStatus(409);

        // Director rejects without comment => 422
        $this->actingAs($director, 'sanctum')->postJson("/api/final-subject-results/{$finalId}/review", [
            'decision' => 'rejected',
        ])->assertUnprocessable()->assertJsonValidationErrors(['review_note']);

        // Director returns with required comment => teacher can resubmit
        $this->actingAs($director, 'sanctum')->postJson("/api/final-subject-results/{$finalId}/review", [
            'decision' => 'rejected',
            'review_note' => 'Confirm lab scores before finalizing.',
        ])->assertOk()->assertJsonPath('data.status', 'rejected');

        $this->actingAs($teacher, 'sanctum')->postJson('/api/final-subject-results/submit', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $classSubject->subject_id,
            'term_id' => $term->id,
        ])->assertOk()->assertJsonPath('data.status', 'submitted');

        $this->actingAs($director, 'sanctum')->postJson("/api/final-subject-results/{$finalId}/review", [
            'decision' => 'approved',
        ])->assertOk()->assertJsonPath('data.status', 'approved');

        // Still hidden from Published results until Director publishes!
        $this->actingAs($studentAUser, 'sanctum')->getJson('/api/results/me')
            ->assertOk()
            ->assertJsonCount(0, 'data.subject_results');

        $this->actingAs($director, 'sanctum')->postJson("/api/final-subject-results/{$finalId}/publish")
            ->assertOk()
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.published_revision', 1);

        // Published results show 1 row per subject/year/term, overall uses ONLY final subject results (125/150, no double counting!)
        $studentAResults = $this->actingAs($studentAUser, 'sanctum')->getJson('/api/results/me')->assertOk();
        $studentAResults->assertJsonCount(1, 'data.subject_results')
            ->assertJsonCount(1, 'data.assessment_results')
            ->assertJsonPath('data.subject_results.0.marks_obtained', '125.00')
            ->assertJsonPath('data.subject_results.0.maximum_marks', '150.00')
            ->assertJsonPath('data.subject_results.0.grade', 'A')
            ->assertJsonPath('data.overall.marks_obtained', '125.00')
            ->assertJsonPath('data.overall.maximum_marks', '150.00');
        $this->assertEquals(83.33, $studentAResults->json('data.subject_results.0.percentage'));
        $this->assertEquals(83.33, $studentAResults->json('data.overall.percentage'));

        // Student B sees percentage capped at 100.00%
        $studentBResults = $this->actingAs($studentBUser, 'sanctum')->getJson('/api/results/me')->assertOk();
        $this->assertEquals(100.0, $studentBResults->json('data.subject_results.0.percentage'));
        $this->assertEquals(100.0, $studentBResults->json('data.overall.percentage'));
    }

    public function test_missing_assessments_block_submission_while_incomplete_assignments_assign_i_provisional_and_allow_submission(): void
    {
        $scenario = $this->createAttendanceScenario();
        $teacher = $scenario['teacher_user'];
        $this->grantPermissions($teacher, ['assessments.manage', 'results.manage']);
        $classSubject = ClassSubject::query()->where('section_id', $scenario['section']->id)->firstOrFail();
        $teacherAssignment = $scenario['teacher']->assignments()->where('class_subject_id', $classSubject->id)->firstOrFail();
        $term = Term::factory()->for($scenario['academic_year'])->create(['name' => 'Term 1', 'sequence' => 1]);

        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $this->grantPermissions($director, ['results.approve', 'results.publish', 'results.correct', 'results.view']);
        $director->schools()->attach($scenario['school'], ['position' => 'Director', 'status' => 'active']);

        $scale = GradingScale::factory()->for($scenario['school'])->create(['name' => 'Menelik Scale', 'is_active' => true]);
        GradingScaleItem::factory()->for($scale)->create(['grade' => 'A', 'grade_point' => 4.00, 'minimum_percent' => 90, 'maximum_percent' => 100]);
        GradingScaleItem::factory()->for($scale)->create(['grade' => 'B', 'grade_point' => 3.00, 'minimum_percent' => 80, 'maximum_percent' => 89.99]);
        GradingScaleItem::factory()->for($scale)->create(['grade' => 'C', 'grade_point' => 2.00, 'minimum_percent' => 70, 'maximum_percent' => 79.99]);

        $studentA = $scenario['student'];
        $enrollmentA = $scenario['enrollment'];
        $studentAUser = User::factory()->create();
        $this->assignRole($studentAUser, 'student', 'Student');
        $studentA->forceFill(['user_id' => $studentAUser->id])->save();

        // Student B will complete both assessment and assignment to prove rule is section-wide and does not hardcode Student A
        $studentB = Student::factory()->for($scenario['school'])->create(['first_name' => 'Complete', 'last_name' => 'Learner']);
        $enrollmentB = StudentEnrollment::factory()
            ->for($studentB)
            ->for($scenario['academic_year'])
            ->for($scenario['section']->schoolClass, 'schoolClass')
            ->for($scenario['section'])
            ->create(['status' => 'active']);
        $studentBUser = User::factory()->create();
        $this->assignRole($studentBUser, 'student', 'Student');
        $studentB->forceFill(['user_id' => $studentBUser->id])->save();

        // Assessment 1 (100 max): initially missing for both -> blocks submission (never treated as 0)
        $a1 = (int) $this->actingAs($teacher, 'sanctum')->postJson('/api/assessments', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $classSubject->subject_id,
            'term_id' => $term->id,
            'title' => 'Midterm Exam',
            'type' => 'Exam',
            'maximum_marks' => 100,
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/assessments/{$a1}/activate")->assertOk();

        $blockedMissing = $this->actingAs($teacher, 'sanctum')
            ->getJson("/api/final-subject-results/preview?section_id={$scenario['section']->id}&subject_id={$classSubject->subject_id}&term_id={$term->id}")
            ->assertOk();
        $blockedMissing->assertJsonPath('data.counts.blocked', true)
            ->assertJsonPath('data.counts.assessment_missing', 2);
        $this->actingAs($teacher, 'sanctum')->postJson('/api/final-subject-results/submit', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $classSubject->subject_id,
            'term_id' => $term->id,
        ])->assertUnprocessable();

        // Absent student with no graded marks still works cleanly
        $this->putJson("/api/assessments/{$a1}/marks", [
            'marks' => [
                ['student_enrollment_id' => $enrollmentA->id, 'marks_obtained' => null, 'is_absent' => true],
                ['student_enrollment_id' => $enrollmentB->id, 'marks_obtained' => 85, 'is_absent' => false],
            ],
        ])->assertOk();

        $absentPreview = $this->actingAs($teacher, 'sanctum')
            ->getJson("/api/final-subject-results/preview?section_id={$scenario['section']->id}&subject_id={$classSubject->subject_id}&term_id={$term->id}")
            ->assertOk();
        $rowAbsentA = collect($absentPreview->json('data.rows'))->firstWhere('student_enrollment_id', $enrollmentA->id);
        $this->assertFalse($absentPreview->json('data.counts.blocked'));
        $this->assertTrue($rowAbsentA['has_no_graded_marks']);
        $this->assertNull($rowAbsentA['earned_marks']);
        $this->assertNull($rowAbsentA['percentage']);
        $this->assertNull($rowAbsentA['grade']);

        // Now give Student A 75/100 (75% -> would be C if complete) and Student B 85/100,
        // plus published Assignment (max 25) where Student A has NO submission and Student B is graded 20/25.
        $this->putJson("/api/assessments/{$a1}/marks", [
            'marks' => [
                ['student_enrollment_id' => $enrollmentA->id, 'marks_obtained' => 75, 'is_absent' => false],
                ['student_enrollment_id' => $enrollmentB->id, 'marks_obtained' => 85, 'is_absent' => false],
            ],
        ])->assertOk();

        $assignment = Assignment::query()->create([
            'school_id' => $scenario['school']->id,
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => $term->id,
            'section_id' => $scenario['section']->id,
            'class_subject_id' => $classSubject->id,
            'teacher_assignment_id' => $teacherAssignment->id,
            'created_by' => $teacher->id,
            'title' => 'Homework 1',
            'instructions' => 'Solve all questions.',
            'due_at' => now()->addDay(),
            'maximum_score' => 25,
            'status' => 'published',
            'published_at' => now(),
        ]);

        AssignmentSubmission::query()->create([
            'assignment_id' => $assignment->id,
            'student_enrollment_id' => $enrollmentB->id,
            'answer' => 'Completed solution',
            'status' => 'graded',
            'score' => 20,
            'submitted_at' => now(),
            'graded_at' => now(),
        ]);

        $previewWithMissingSubmission = $this->actingAs($teacher, 'sanctum')
            ->getJson("/api/final-subject-results/preview?section_id={$scenario['section']->id}&subject_id={$classSubject->subject_id}&term_id={$term->id}")
            ->assertOk();
        $previewWithMissingSubmission->assertJsonPath('data.counts.blocked', false)
            ->assertJsonPath('data.can_submit', true)
            ->assertJsonPath('data.counts.assignment_incomplete', 1);
        $this->assertNotEmpty($previewWithMissingSubmission->json('data.incomplete_warnings'));

        $rowA = collect($previewWithMissingSubmission->json('data.rows'))->firstWhere('student_enrollment_id', $enrollmentA->id);
        $rowB = collect($previewWithMissingSubmission->json('data.rows'))->firstWhere('student_enrollment_id', $enrollmentB->id);
        $this->assertEquals(75.0, $rowA['percentage']);
        $this->assertSame('I', $rowA['grade']);
        $this->assertNull($rowA['grade_point']);
        $this->assertSame('I — Incomplete', $rowA['grade_label']);
        $this->assertTrue($rowA['is_incomplete']);
        $this->assertTrue($rowA['is_provisional']);
        $this->assertSame('Homework 1', $rowA['incomplete_assignments'][0]['title']);
        $this->assertSame('missing_submission', $rowA['incomplete_assignments'][0]['incomplete']);
        $this->assertSame('B', $rowB['grade']);
        $this->assertFalse($rowB['is_incomplete']);
        $this->assertFalse($rowB['is_provisional']);

        // Missing assessment marks STILL block even when another student only has an incomplete assignment
        $a2 = (int) $this->actingAs($teacher, 'sanctum')->postJson('/api/assessments', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $classSubject->subject_id,
            'term_id' => $term->id,
            'title' => 'Quiz 2',
            'type' => 'Quiz',
            'maximum_marks' => 10,
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/assessments/{$a2}/activate")->assertOk();
        $this->actingAs($teacher, 'sanctum')->postJson('/api/final-subject-results/submit', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $classSubject->subject_id,
            'term_id' => $term->id,
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Assessment "Quiz 2" has 2 missing student mark(s). Enter every mark or Absent before submitting final results.');

        // Mark Quiz 2 Absent for both so only Homework 1 remains incomplete for Student A
        $this->putJson("/api/assessments/{$a2}/marks", [
            'marks' => [
                ['student_enrollment_id' => $enrollmentA->id, 'marks_obtained' => null, 'is_absent' => true],
                ['student_enrollment_id' => $enrollmentB->id, 'marks_obtained' => null, 'is_absent' => true],
            ],
        ])->assertOk();

        // Student A submits Homework 1 (still UNGRADED) -> remains I — Incomplete, section STILL submittable!
        $sub = AssignmentSubmission::query()->create([
            'assignment_id' => $assignment->id,
            'student_enrollment_id' => $enrollmentA->id,
            'answer' => 'Pending grading',
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        $submit = $this->actingAs($teacher, 'sanctum')->postJson('/api/final-subject-results/submit', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $classSubject->subject_id,
            'term_id' => $term->id,
        ])->assertCreated();
        $finalId = (int) $submit->json('data.id');
        $this->assertSame(1, $submit->json('data.incomplete_student_count'));
        $submittedEntryA = collect($submit->json('data.entries'))->firstWhere('student_enrollment_id', $enrollmentA->id);
        $this->assertSame('I', $submittedEntryA['grade']);
        $this->assertSame('I — Incomplete', $submittedEntryA['grade_label']);
        $this->assertTrue($submittedEntryA['is_incomplete']);
        $this->assertTrue($submittedEntryA['is_provisional']);
        $this->assertSame('Homework 1', $submittedEntryA['incomplete_assignments'][0]['title']);
        $this->assertSame('ungraded', $submittedEntryA['incomplete_assignments'][0]['incomplete']);

        // Director sees incomplete status and specific missing assignment in review queue + detail, and can approve & publish
        $this->actingAs($director, 'sanctum')->getJson('/api/final-subject-results/review?status=submitted')
            ->assertOk()
            ->assertJsonPath('data.0.incomplete_student_count', 1);
        $detail = $this->actingAs($director, 'sanctum')->getJson("/api/final-subject-results/{$finalId}")->assertOk();
        $detailEntryA = collect($detail->json('data.entries'))->firstWhere('student_enrollment_id', $enrollmentA->id);
        $this->assertSame('I', $detailEntryA['grade']);
        $this->assertSame('Homework 1', $detailEntryA['incomplete_assignments'][0]['title']);

        $this->actingAs($director, 'sanctum')->postJson("/api/final-subject-results/{$finalId}/review", ['decision' => 'approved'])->assertOk();
        $this->actingAs($director, 'sanctum')->postJson("/api/final-subject-results/{$finalId}/publish")->assertOk();

        // Student A sees I — Incomplete + provisional overall (never completed letter grade C); Student B sees final B
        $this->actingAs($studentAUser, 'sanctum')->getJson('/api/results/me')
            ->assertOk()
            ->assertJsonPath('data.subject_results.0.grade', 'I')
            ->assertJsonPath('data.subject_results.0.grade_label', 'I — Incomplete')
            ->assertJsonPath('data.subject_results.0.is_incomplete', true)
            ->assertJsonPath('data.subject_results.0.is_provisional', true)
            ->assertJsonPath('data.subject_results.0.incomplete_assignments.0.title', 'Homework 1')
            ->assertJsonPath('data.overall.is_provisional', true)
            ->assertJsonPath('data.overall.grade', null);

        $this->actingAs($studentBUser, 'sanctum')->getJson('/api/results/me')
            ->assertOk()
            ->assertJsonPath('data.subject_results.0.grade', 'B')
            ->assertJsonPath('data.subject_results.0.is_incomplete', false)
            ->assertJsonPath('data.subject_results.0.is_provisional', false)
            ->assertJsonPath('data.overall.grade', 'B')
            ->assertJsonPath('data.overall.is_provisional', false);

        // Once Teacher grades Student A's submission (20/25 => 95/125 = 76.00% -> C), revision updates I -> C cleanly
        $this->actingAs($teacher, 'sanctum')->postJson("/api/assignments/{$assignment->id}/submissions/{$sub->id}/grade", [
            'score' => 20,
            'feedback' => 'Nice work.',
        ])->assertOk();

        $revSubmit = $this->actingAs($teacher, 'sanctum')->postJson('/api/final-subject-results/submit', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $classSubject->subject_id,
            'term_id' => $term->id,
            'correction_reason' => 'Graded late Homework 1 submission for incomplete student.',
        ])->assertOk();
        $this->assertSame(0, $revSubmit->json('data.incomplete_student_count'));
        $revEntryA = collect($revSubmit->json('data.entries'))->firstWhere('student_enrollment_id', $enrollmentA->id);
        $this->assertSame('C', $revEntryA['grade']);
        $this->assertFalse($revEntryA['is_incomplete']);

        $this->actingAs($director, 'sanctum')->postJson("/api/final-subject-results/{$finalId}/review", ['decision' => 'approved'])->assertOk();
        $this->actingAs($director, 'sanctum')->postJson("/api/final-subject-results/{$finalId}/publish")->assertOk();

        $this->actingAs($studentAUser, 'sanctum')->getJson('/api/results/me')
            ->assertOk()
            ->assertJsonPath('data.subject_results.0.marks_obtained', '95.00')
            ->assertJsonPath('data.subject_results.0.maximum_marks', '125.00')
            ->assertJsonPath('data.subject_results.0.grade', 'C')
            ->assertJsonPath('data.subject_results.0.is_incomplete', false)
            ->assertJsonPath('data.overall.grade', 'C')
            ->assertJsonPath('data.overall.is_provisional', false);
    }

    public function test_published_final_result_requires_approved_revision_to_reflect_source_corrections_and_enforces_security(): void
    {
        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();
        $teacher = $scenario['teacher_user'];
        $this->grantPermissions($teacher, ['assessments.manage', 'results.manage']);
        $classSubject = ClassSubject::query()->where('section_id', $scenario['section']->id)->firstOrFail();
        $teacherAssignment = $scenario['teacher']->assignments()->where('class_subject_id', $classSubject->id)->firstOrFail();
        $term = Term::factory()->for($scenario['academic_year'])->create(['name' => 'Term 1', 'sequence' => 1]);

        // Second teacher in SAME school assigned to DIFFERENT section (cross-class)
        $otherSection = Section::factory()->for($scenario['section']->schoolClass, 'schoolClass')->create(['name' => 'Alt-B']);
        $otherCs = ClassSubject::factory()->for($otherSection)->for($classSubject->subject)->create();
        $otherClassTeacherUser = User::factory()->create();
        $this->assignRole($otherClassTeacherUser, 'teacher', 'Teacher');
        $this->grantPermissions($otherClassTeacherUser, ['assessments.manage', 'results.manage']);
        $otherClassTeacherUser->schools()->attach($scenario['school'], ['position' => 'Teacher', 'status' => 'active']);
        $otherClassTeacher = Teacher::factory()->for($otherClassTeacherUser, 'user')->for($scenario['school'])->create();
        TeacherAssignment::factory()->for($otherClassTeacher)->for($otherCs)->create();

        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $this->grantPermissions($director, ['results.approve', 'results.publish', 'results.correct', 'results.view']);
        $director->schools()->attach($scenario['school'], ['position' => 'Director', 'status' => 'active']);

        $otherDirector = User::factory()->create();
        $this->assignRole($otherDirector, 'director', 'Director');
        $this->grantPermissions($otherDirector, ['results.approve', 'results.publish', 'results.view']);
        $otherDirector->schools()->attach($otherSchool['school'], ['position' => 'Director', 'status' => 'active']);

        $studentA = $scenario['student'];
        $enrollmentA = $scenario['enrollment'];
        $studentAUser = User::factory()->create();
        $this->assignRole($studentAUser, 'student', 'Student');
        $studentA->forceFill(['user_id' => $studentAUser->id])->save();

        $parentAUser = User::factory()->create();
        $this->assignRole($parentAUser, 'parent', 'Parent');
        $parentA = StudentParent::query()->create(['user_id' => $parentAUser->id, 'first_name' => 'Selam', 'last_name' => 'Gebre']);
        $parentA->students()->attach($studentA->id, ['relationship' => 'mother', 'is_primary_contact' => true]);

        // Unrelated student B in same section (marks won't change in correction -> should NOT get correction notification)
        $studentB = Student::factory()->for($scenario['school'])->create(['first_name' => 'Unchanged', 'last_name' => 'Student']);
        $enrollmentB = StudentEnrollment::factory()
            ->for($studentB)
            ->for($scenario['academic_year'])
            ->for($scenario['section']->schoolClass, 'schoolClass')
            ->for($scenario['section'])
            ->create(['status' => 'active']);
        $studentBUser = User::factory()->create();
        $this->assignRole($studentBUser, 'student', 'Student');
        $studentB->forceFill(['user_id' => $studentBUser->id])->save();

        // Assessment + Assignment published
        $assessmentId = (int) $this->actingAs($teacher, 'sanctum')->postJson('/api/assessments', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $classSubject->subject_id,
            'term_id' => $term->id,
            'title' => 'Term Test',
            'type' => 'Test',
            'maximum_marks' => 100,
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/assessments/{$assessmentId}/activate")->assertOk();
        $this->putJson("/api/assessments/{$assessmentId}/marks", [
            'marks' => [
                ['student_enrollment_id' => $enrollmentA->id, 'marks_obtained' => 80],
                ['student_enrollment_id' => $enrollmentB->id, 'marks_obtained' => 70],
            ],
        ])->assertOk();
        $this->postJson("/api/assessments/{$assessmentId}/submit")->assertOk();
        $this->actingAs($director, 'sanctum')->postJson("/api/assessments/{$assessmentId}/review", ['decision' => 'approved'])->assertOk();
        $this->actingAs($director, 'sanctum')->postJson("/api/assessments/{$assessmentId}/publish")->assertOk();

        $markAId = (int) AssessmentMark::query()
            ->where('assessment_id', $assessmentId)
            ->where('student_enrollment_id', $enrollmentA->id)
            ->value('id');

        // Publish Revision 1 of final subject result (Student A = 80/100, Student B = 70/100)
        $finalId = (int) $this->actingAs($teacher, 'sanctum')->postJson('/api/final-subject-results/submit', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $classSubject->subject_id,
            'term_id' => $term->id,
        ])->assertCreated()->json('data.id');
        $this->actingAs($director, 'sanctum')->postJson("/api/final-subject-results/{$finalId}/review", ['decision' => 'approved'])->assertOk();
        $this->actingAs($director, 'sanctum')->postJson("/api/final-subject-results/{$finalId}/publish")->assertOk();

        // Clear initial publication notifications before testing correction notifications
        $studentAUser->notifications()->delete();
        $parentAUser->notifications()->delete();
        $studentBUser->notifications()->delete();

        // Approve a mark correction on Assessment for Student A: 80 -> 92
        $corrId = (int) $this->actingAs($teacher, 'sanctum')->postJson("/api/assessments/{$assessmentId}/corrections", [
            'assessment_mark_id' => $markAId,
            'requested_marks' => 92,
            'reason' => 'Grading sheet total verified on re-check.',
        ])->assertCreated()->json('data.id');
        $this->actingAs($director, 'sanctum')->postJson("/api/assessment-corrections/{$corrId}/review", [
            'decision' => 'approved',
        ])->assertOk();

        // Published final subject result STILL stays at Revision 1 (80.00 / 100.00) — NOT silently mutated!
        $this->actingAs($studentAUser, 'sanctum')->getJson('/api/results/me')
            ->assertOk()
            ->assertJsonPath('data.subject_results.0.published_revision', 1)
            ->assertJsonPath('data.subject_results.0.marks_obtained', '80.00');
        $this->actingAs($parentAUser, 'sanctum')->getJson('/api/results/students/'.$studentA->id)
            ->assertOk()
            ->assertJsonPath('data.subject_results.0.marks_obtained', '80.00');

        // Teacher preview shows live change detection & requires correction reason
        $revPreview = $this->actingAs($teacher, 'sanctum')
            ->getJson("/api/final-subject-results/preview?section_id={$scenario['section']->id}&subject_id={$classSubject->subject_id}&term_id={$term->id}")
            ->assertOk();
        $revPreview->assertJsonPath('data.requires_correction_reason', true)
            ->assertJsonPath('data.has_source_changes', true);

        $this->actingAs($teacher, 'sanctum')->postJson('/api/final-subject-results/submit', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $classSubject->subject_id,
            'term_id' => $term->id,
            'correction_reason' => 'short',
        ])->assertUnprocessable()->assertJsonValidationErrors(['correction_reason']);

        // Submit Revision 2 with required reason -> Student STILL sees Revision 1 until Director approves and publishes!
        $this->actingAs($teacher, 'sanctum')->postJson('/api/final-subject-results/submit', [
            'section_id' => $scenario['section']->id,
            'subject_id' => $classSubject->subject_id,
            'term_id' => $term->id,
            'correction_reason' => 'Updated Student A mark after approved exam re-check.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.current_revision', 2)
            ->assertJsonPath('data.published_revision', 1);

        $this->actingAs($studentAUser, 'sanctum')->getJson('/api/results/me')
            ->assertOk()
            ->assertJsonPath('data.subject_results.0.marks_obtained', '80.00');

        // Director approves & publishes Revision 2 -> now Student A & Parent see 92.00, and ONLY affected Student A + Parent A receive notification!
        $this->actingAs($director, 'sanctum')->postJson("/api/final-subject-results/{$finalId}/review", ['decision' => 'approved'])->assertOk();
        $this->actingAs($director, 'sanctum')->postJson("/api/final-subject-results/{$finalId}/publish")
            ->assertOk()
            ->assertJsonPath('data.published_revision', 2);

        $this->actingAs($studentAUser, 'sanctum')->getJson('/api/results/me')
            ->assertOk()
            ->assertJsonPath('data.subject_results.0.published_revision', 2)
            ->assertJsonPath('data.subject_results.0.marks_obtained', '92.00');
        $this->actingAs($parentAUser, 'sanctum')->getJson('/api/results/students/'.$studentA->id)
            ->assertOk()
            ->assertJsonPath('data.subject_results.0.marks_obtained', '92.00');

        $this->assertSame(1, $studentAUser->notifications()->where('type', AssessmentWorkflowNotification::class)->count());
        $this->assertSame(1, $parentAUser->notifications()->where('type', AssessmentWorkflowNotification::class)->count());
        $this->assertSame(0, $studentBUser->notifications()->where('type', AssessmentWorkflowNotification::class)->count());

        // Cross-class / cross-school / unauthorized role security denials
        $this->actingAs($otherClassTeacherUser, 'sanctum')
            ->getJson("/api/final-subject-results/preview?section_id={$scenario['section']->id}&subject_id={$classSubject->subject_id}&term_id={$term->id}")
            ->assertNotFound();
        $this->actingAs($otherClassTeacherUser, 'sanctum')->getJson("/api/final-subject-results/{$finalId}")->assertNotFound();
        $this->actingAs($otherSchool['teacher_user'], 'sanctum')->getJson("/api/final-subject-results/{$finalId}")->assertNotFound();
        $this->actingAs($otherDirector, 'sanctum')->postJson("/api/final-subject-results/{$finalId}/review", ['decision' => 'approved'])->assertNotFound();
        $this->actingAs($otherDirector, 'sanctum')->postJson("/api/final-subject-results/{$finalId}/publish")->assertNotFound();
        $this->actingAs($studentAUser, 'sanctum')->postJson("/api/final-subject-results/{$finalId}/review", ['decision' => 'approved'])->assertForbidden();
        $this->actingAs($studentBUser, 'sanctum')->getJson('/api/results/students/'.$studentA->id)->assertNotFound();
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
