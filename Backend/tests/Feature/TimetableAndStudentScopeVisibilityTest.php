<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\Assignment;
use App\Models\AttendanceSession;
use App\Models\ClassSubject;
use App\Models\EducationOfficer;
use App\Models\ExamSchedule;
use App\Models\Permission;
use App\Models\Role;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentDocument;
use App\Models\StudentIdCard;
use App\Models\StudentParent;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\Term;
use App\Models\Timetable;
use App\Models\User;
use Database\Seeders\DawitYohansDemoSectionSeeder;
use Database\Seeders\EmsAccessControlSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Tests\Support\CreatesAttendanceScenario;
use Tests\TestCase;

class TimetableAndStudentScopeVisibilityTest extends TestCase
{
    use CreatesAttendanceScenario;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EmsAccessControlSeeder::class);
    }

    public function test_record_officer_timetable_reaches_all_authorized_roles_after_approval_and_blocks_unauthorized_users(): void
    {
        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();
        $classSubject = ClassSubject::query()->where('section_id', $scenario['section']->id)->firstOrFail();
        $teacherAssignment = $scenario['teacher']->assignments()->where('class_subject_id', $classSubject->id)->firstOrFail();

        $recordOfficer = $this->createSchoolStaff($scenario['school'], 'record_officer', 'Record Officer');
        $director = $this->createSchoolStaff($scenario['school'], 'director', 'Director');
        $otherDirector = $this->createSchoolStaff($otherSchool['school'], 'director', 'Director');

        $studentUser = $this->attachStudentUser($scenario['student']);
        $parentUser = $this->attachParentUser($scenario['student'], $scenario['school']);
        $otherStudentUser = $this->attachStudentUser($otherSchool['student']);
        $otherParentUser = $this->attachParentUser($otherSchool['student'], $otherSchool['school']);

        $educationOfficer = User::factory()->create();
        $this->assignRole($educationOfficer, 'education_officer', 'Education Officer');
        EducationOfficer::query()->create([
            'user_id' => $educationOfficer->id,
            'region_id' => $scenario['school']->region_id,
            'access_level' => 'regional',
            'employee_number' => 'EO-TT-'.uniqid(),
        ]);

        // Record Officer creates draft timetable (Mon, Period 1)
        $created = $this->actingAs($recordOfficer, 'sanctum')
            ->postJson('/api/timetables', [
                'academic_year_id' => $scenario['academic_year']->id,
                'term_id' => null,
                'section_id' => $scenario['section']->id,
                'class_subject_id' => $classSubject->id,
                'teacher_assignment_id' => $teacherAssignment->id,
                'weekday' => 1,
                'period_number' => 1,
                'starts_at' => '08:00',
                'ends_at' => '08:45',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft');
        $timetableId = (int) $created->json('data.id');

        // Draft is visible to school Record Officer and Director, hidden from Teacher/Student/Parent/EO
        $this->actingAs($recordOfficer, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($director, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($scenario['teacher_user'], 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($studentUser, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($parentUser, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($educationOfficer, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(0, 'data');

        // Submit -> still hidden from Teacher/Student/Parent/EO until approved
        $this->actingAs($recordOfficer, 'sanctum')->postJson("/api/timetables/{$timetableId}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'pending');
        $this->actingAs($studentUser, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(0, 'data');

        // Cross-school Director cannot approve
        $this->actingAs($otherDirector, 'sanctum')->postJson("/api/timetables/{$timetableId}/review", ['decision' => 'approved'])
            ->assertNotFound();

        // School Director approves -> now visible to Teacher, Student, Parent, and Education Officer
        $this->actingAs($director, 'sanctum')->postJson("/api/timetables/{$timetableId}/review", ['decision' => 'approved'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->actingAs($scenario['teacher_user'], 'sanctum')->getJson('/api/timetables')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $timetableId);
        $this->actingAs($studentUser, 'sanctum')->getJson('/api/timetables')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $timetableId);
        $this->actingAs($parentUser, 'sanctum')->getJson('/api/timetables')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $timetableId);
        $this->actingAs($educationOfficer, 'sanctum')->getJson('/api/timetables')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $timetableId);

        // Unrelated school Teacher, Student, Parent, and Director see 0 entries
        $this->actingAs($otherSchool['teacher_user'], 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($otherStudentUser, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($otherParentUser, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($otherDirector, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_record_officer_and_director_can_list_timetables_with_timetable_specific_permissions_without_academics_manage(): void
    {
        $scenario = $this->createAttendanceScenario();
        $classSubject = ClassSubject::query()->where('section_id', $scenario['section']->id)->firstOrFail();
        $teacherAssignment = $scenario['teacher']->assignments()->where('class_subject_id', $classSubject->id)->firstOrFail();

        $recordOfficer = $this->createSchoolStaff($scenario['school'], 'record_officer', 'Record Officer');
        $director = $this->createSchoolStaff($scenario['school'], 'director', 'Director');

        Timetable::query()->create([
            'school_id' => $scenario['school']->id,
            'academic_year_id' => $scenario['academic_year']->id,
            'section_id' => $scenario['section']->id,
            'class_subject_id' => $classSubject->id,
            'teacher_assignment_id' => $teacherAssignment->id,
            'weekday' => 2,
            'period_number' => 1,
            'starts_at' => '08:00',
            'ends_at' => '08:45',
            'status' => 'pending',
            'created_by' => $recordOfficer->id,
        ]);

        // Detach academics.manage while retaining timetables.manage / timetables.review
        $academicsManageId = Permission::query()->where('name', 'academics.manage')->value('id');
        Role::query()->where('name', 'record_officer')->firstOrFail()->permissions()->detach([$academicsManageId]);
        Role::query()->where('name', 'director')->firstOrFail()->permissions()->detach([$academicsManageId]);

        $this->actingAs($recordOfficer->fresh(), 'sanctum')->getJson('/api/timetables')
            ->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($director->fresh(), 'sanctum')->getJson('/api/timetables')
            ->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_dawit_yohans_demo_section_seeder_is_idempotent_and_strictly_scoped(): void
    {
        Mail::fake();
        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();

        $scenario['student']->forceFill([
            'registration_number' => 'UGR/4343/19',
            'first_name' => 'Dawit',
            'middle_name' => 'Yohans',
            'last_name' => 'Gebre',
        ])->save();

        Term::query()->create([
            'academic_year_id' => $scenario['academic_year']->id,
            'name' => 'Term 1',
            'sequence' => 1,
            'starts_on' => $scenario['academic_year']->starts_on->toDateString(),
            'ends_on' => $scenario['academic_year']->ends_on->toDateString(),
            'status' => 'active',
        ]);

        $recordOfficer = $this->createSchoolStaff($scenario['school'], 'record_officer', 'Record Officer');
        $director = $this->createSchoolStaff($scenario['school'], 'director', 'Director');
        $otherRecordOfficer = $this->createSchoolStaff($otherSchool['school'], 'record_officer', 'Record Officer');
        $studentUser = $this->attachStudentUser($scenario['student']);
        $parentUser = $this->attachParentUser($scenario['student'], $scenario['school']);
        $unrelatedStudentUser = $this->attachStudentUser($otherSchool['student']);
        $unrelatedParentUser = $this->attachParentUser($otherSchool['student'], $otherSchool['school']);

        $this->seed(DawitYohansDemoSectionSeeder::class);
        $firstCounts = [
            'timetables' => Timetable::query()->where('section_id', $scenario['section']->id)->count(),
            'assignments' => Assignment::query()->where('section_id', $scenario['section']->id)->count(),
            'assessments' => Assessment::query()->where('section_id', $scenario['section']->id)->count(),
            'attendance' => AttendanceSession::query()->where('section_id', $scenario['section']->id)->count(),
            'exam_schedules' => ExamSchedule::query()->where('section_id', $scenario['section']->id)->count(),
            'documents' => StudentDocument::query()->where('student_id', $scenario['student']->id)->count(),
            'id_cards' => StudentIdCard::query()->where('student_id', $scenario['student']->id)->count(),
        ];

        // Running a second time must not duplicate records
        $this->seed(DawitYohansDemoSectionSeeder::class);
        $this->assertSame($firstCounts['timetables'], Timetable::query()->where('section_id', $scenario['section']->id)->count());
        $this->assertSame($firstCounts['assignments'], Assignment::query()->where('section_id', $scenario['section']->id)->count());
        $this->assertSame($firstCounts['assessments'], Assessment::query()->where('section_id', $scenario['section']->id)->count());
        $this->assertSame($firstCounts['attendance'], AttendanceSession::query()->where('section_id', $scenario['section']->id)->count());
        $this->assertSame(6, ExamSchedule::query()->where('section_id', $scenario['section']->id)->count());
        $this->assertSame($firstCounts['exam_schedules'], ExamSchedule::query()->where('section_id', $scenario['section']->id)->count());
        $this->assertSame(3, StudentDocument::query()->where('student_id', $scenario['student']->id)->count());
        $this->assertSame($firstCounts['documents'], StudentDocument::query()->where('student_id', $scenario['student']->id)->count());
        $this->assertSame(2, StudentIdCard::query()->where('student_id', $scenario['student']->id)->count());
        $this->assertSame($firstCounts['id_cards'], StudentIdCard::query()->where('student_id', $scenario['student']->id)->count());
        $this->assertSame(0, Timetable::query()->where('section_id', $scenario['section']->id)->where('weekday', 7)->count());
        Mail::assertNothingSent();

        // Student sees 14 approved timetables (pending hidden), 3 published assignments (draft hidden), 3 published assessments (submitted hidden), 5 submitted/approved attendance records (draft hidden), 3 approved exams (pending/draft/rejected hidden), 3 documents, and 1 active ID card with enrollment metadata
        $this->actingAs($studentUser, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(14, 'data');
        $studentAssignments = $this->actingAs($studentUser, 'sanctum')->getJson('/api/assignments')->assertOk()->assertJsonCount(3, 'data');
        foreach ($studentAssignments->json('data') as $row) {
            $this->assertStringNotContainsStringIgnoringCase('demo', $row['title']);
        }
        $studentResults = $this->actingAs($studentUser, 'sanctum')->getJson('/api/results/me')->assertOk()->assertJsonCount(3, 'data.assessment_results');
        foreach ($studentResults->json('data.assessment_results') as $row) {
            $this->assertStringNotContainsStringIgnoringCase('demo', $row['title']);
        }
        $this->actingAs($studentUser, 'sanctum')->getJson('/api/attendance/students/'.$scenario['student']->id.'/records')->assertOk()->assertJsonCount(5, 'data');
        $studentExams = $this->actingAs($studentUser, 'sanctum')->getJson('/api/exam-schedules')->assertOk()->assertJsonCount(3, 'data');
        foreach ($studentExams->json('data') as $row) {
            $this->assertSame('approved', $row['status']);
            $this->assertStringNotContainsStringIgnoringCase('demo', $row['title']);
        }
        $studentDocs = $this->actingAs($studentUser, 'sanctum')->getJson('/api/students/'.$scenario['student']->id.'/documents')
            ->assertOk()
            ->assertJsonCount(3, 'data');
        $firstDocId = (int) $studentDocs->json('data.0.id');
        $this->assertArrayNotHasKey('storage_path', $studentDocs->json('data.0'));
        $this->actingAs($studentUser, 'sanctum')->get('/api/student-documents/'.$firstDocId.'/download')->assertOk();
        $this->actingAs($studentUser, 'sanctum')->getJson('/api/students/'.$scenario['student']->id.'/id-card')
            ->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.card_number', 'EMS-'.$scenario['school']->id.'-UGR434319-01')
            ->assertJsonPath('data.student.academic_year', $scenario['academic_year']->name)
            ->assertJsonPath('data.student.section', $scenario['section']->name);
        $this->actingAs($studentUser, 'sanctum')->getJson('/api/schools/'.$scenario['school']->id.'/id-cards/bulk')->assertForbidden();

        // Linked Parent sees exact same scoped records for Dawit
        $this->actingAs($parentUser, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(14, 'data');
        $this->actingAs($parentUser, 'sanctum')->getJson('/api/assignments')->assertOk()->assertJsonCount(3, 'data');
        $this->actingAs($parentUser, 'sanctum')->getJson('/api/results/students/'.$scenario['student']->id)->assertOk()->assertJsonCount(3, 'data.assessment_results');
        $this->actingAs($parentUser, 'sanctum')->getJson('/api/attendance/students/'.$scenario['student']->id.'/records')->assertOk()->assertJsonCount(5, 'data');
        $this->actingAs($parentUser, 'sanctum')->getJson('/api/exam-schedules')->assertOk()->assertJsonCount(3, 'data');
        $this->actingAs($parentUser, 'sanctum')->getJson('/api/students/'.$scenario['student']->id.'/documents')->assertOk()->assertJsonCount(3, 'data');
        $this->actingAs($parentUser, 'sanctum')->get('/api/student-documents/'.$firstDocId.'/download')->assertOk();
        $this->actingAs($parentUser, 'sanctum')->getJson('/api/students/'.$scenario['student']->id.'/id-card')
            ->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.student.academic_year', $scenario['academic_year']->name);
        $this->actingAs($parentUser, 'sanctum')->getJson('/api/schools/'.$scenario['school']->id.'/id-cards/bulk')->assertForbidden();

        // Assigned Teacher sees only approved exam schedules for their assigned section
        $this->actingAs($scenario['teacher_user'], 'sanctum')->getJson('/api/exam-schedules')->assertOk()->assertJsonCount(3, 'data');

        // School staff see full school scope (including pending/draft/rejected exams, documents, and bulk active ID cards)
        $this->actingAs($recordOfficer, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(15, 'data');
        $this->actingAs($director, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(15, 'data');
        $this->actingAs($recordOfficer, 'sanctum')->getJson('/api/exam-schedules')->assertOk()->assertJsonCount(6, 'data');
        $this->actingAs($director, 'sanctum')->getJson('/api/exam-schedules')->assertOk()->assertJsonCount(6, 'data');
        $this->actingAs($recordOfficer, 'sanctum')->getJson('/api/students/'.$scenario['student']->id.'/documents')->assertOk()->assertJsonCount(3, 'data');
        $this->actingAs($director, 'sanctum')->getJson('/api/students/'.$scenario['student']->id.'/documents')->assertOk()->assertJsonCount(3, 'data');
        $this->actingAs($recordOfficer, 'sanctum')->getJson('/api/schools/'.$scenario['school']->id.'/id-cards/bulk')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.student.academic_year', $scenario['academic_year']->name)
            ->assertJsonPath('data.0.student.section', $scenario['section']->name);

        // Unrelated student, parent, and cross-school staff are strictly denied
        $this->actingAs($unrelatedStudentUser, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($unrelatedStudentUser, 'sanctum')->getJson('/api/exam-schedules')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($unrelatedStudentUser, 'sanctum')->getJson('/api/results/students/'.$scenario['student']->id)->assertNotFound();
        $this->actingAs($unrelatedStudentUser, 'sanctum')->getJson('/api/students/'.$scenario['student']->id.'/documents')->assertNotFound();
        $this->actingAs($unrelatedStudentUser, 'sanctum')->get('/api/student-documents/'.$firstDocId.'/download')->assertNotFound();
        $this->actingAs($unrelatedStudentUser, 'sanctum')->getJson('/api/students/'.$scenario['student']->id.'/id-card')->assertNotFound();
        $this->actingAs($unrelatedParentUser, 'sanctum')->getJson('/api/exam-schedules')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($unrelatedParentUser, 'sanctum')->getJson('/api/results/students/'.$scenario['student']->id)->assertNotFound();
        $this->actingAs($unrelatedParentUser, 'sanctum')->getJson('/api/attendance/students/'.$scenario['student']->id.'/records')->assertNotFound();
        $this->actingAs($unrelatedParentUser, 'sanctum')->getJson('/api/students/'.$scenario['student']->id.'/documents')->assertNotFound();
        $this->actingAs($unrelatedParentUser, 'sanctum')->get('/api/student-documents/'.$firstDocId.'/download')->assertNotFound();
        $this->actingAs($unrelatedParentUser, 'sanctum')->getJson('/api/students/'.$scenario['student']->id.'/id-card')->assertNotFound();
        $this->actingAs($otherRecordOfficer, 'sanctum')->getJson('/api/students/'.$scenario['student']->id.'/documents')->assertNotFound();
        $this->actingAs($otherRecordOfficer, 'sanctum')->getJson('/api/students/'.$scenario['student']->id.'/id-card')->assertNotFound();
        $this->actingAs($otherRecordOfficer, 'sanctum')->getJson('/api/schools/'.$scenario['school']->id.'/id-cards/bulk')->assertNotFound();

        // Assessment class results CSV export returns published rows (3 for Dawit) with X-Export-Row-Count header, excludes unpublished/other-school rows, and returns 0 rows cleanly for an empty grade
        $populatedCsv = $this->actingAs($recordOfficer, 'sanctum')
            ->get('/api/assessments/reports/class-results?academic_year_id='.$scenario['academic_year']->id);
        $populatedCsv->assertOk()->assertHeader('X-Export-Row-Count', '3');
        $csvBody = $populatedCsv->streamedContent();
        $this->assertStringContainsString('UGR/4343/19', $csvBody);
        $this->assertStringNotContainsString($otherSchool['student']->registration_number, $csvBody);
        $this->assertStringNotContainsString('Biology', $csvBody); // Biology assessment is submitted (unpublished)
    }

    public function test_timetable_conflict_enforcement_blocks_overlapping_subjects_and_rejected_resubmission(): void
    {
        $scenario = $this->createAttendanceScenario();
        $recordOfficer = $this->createSchoolStaff($scenario['school'], 'record_officer', 'Record Officer');
        $director = $this->createSchoolStaff($scenario['school'], 'director', 'Director');

        $firstClassSubject = ClassSubject::query()->with('subject')->where('section_id', $scenario['section']->id)->firstOrFail();
        $firstAssignment = $scenario['teacher']->assignments()->where('class_subject_id', $firstClassSubject->id)->firstOrFail();

        $secondSubject = Subject::query()->create([
            'school_id' => $scenario['school']->id,
            'name' => 'Chemistry',
            'code' => 'CHEM-CONF-'.uniqid(),
        ]);
        $secondTeacherUser = User::factory()->create();
        $this->assignRole($secondTeacherUser, 'teacher', 'Teacher');
        $secondTeacherUser->schools()->attach($scenario['school'], ['position' => 'Teacher', 'status' => 'active']);
        $secondTeacher = Teacher::query()->create([
            'user_id' => $secondTeacherUser->id,
            'school_id' => $scenario['school']->id,
            'employee_number' => 'T-CONF-'.uniqid(),
            'first_name' => 'Second',
            'last_name' => 'Teacher',
            'status' => 'active',
        ]);
        $secondClassSubject = ClassSubject::query()->create([
            'section_id' => $scenario['section']->id,
            'subject_id' => $secondSubject->id,
        ]);
        $secondAssignment = TeacherAssignment::query()->create([
            'teacher_id' => $secondTeacher->id,
            'class_subject_id' => $secondClassSubject->id,
        ]);

        // Schedule first subject Mon 08:00-08:45 (Period 1)
        $this->actingAs($recordOfficer, 'sanctum')->postJson('/api/timetables', [
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => null,
            'section_id' => $scenario['section']->id,
            'class_subject_id' => $firstClassSubject->id,
            'teacher_assignment_id' => $firstAssignment->id,
            'weekday' => 1,
            'period_number' => 1,
            'starts_at' => '08:00',
            'ends_at' => '08:45',
        ])->assertCreated();

        // Overlapping time for a different subject & different teacher in the SAME section MUST fail (422)
        $this->actingAs($recordOfficer, 'sanctum')->postJson('/api/timetables', [
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => null,
            'section_id' => $scenario['section']->id,
            'class_subject_id' => $secondClassSubject->id,
            'teacher_assignment_id' => $secondAssignment->id,
            'weekday' => 1,
            'period_number' => 2,
            'starts_at' => '08:15',
            'ends_at' => '09:00',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['starts_at'])
            ->assertJsonPath('errors.starts_at.0', fn (string $msg): bool => str_contains($msg, $scenario['section']->name)
                && str_contains($msg, $firstClassSubject->subject->name)
                && str_contains($msg, 'Monday')
                && str_contains($msg, '08:00–08:45'));

        // Non-overlapping adjacent slot Mon 08:45-09:30 (Period 2) MUST succeed
        $this->actingAs($recordOfficer, 'sanctum')->postJson('/api/timetables', [
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => null,
            'section_id' => $scenario['section']->id,
            'class_subject_id' => $secondClassSubject->id,
            'teacher_assignment_id' => $secondAssignment->id,
            'weekday' => 1,
            'period_number' => 2,
            'starts_at' => '08:45',
            'ends_at' => '09:30',
        ])->assertCreated();

        // Rejected entry cannot bypass overlap check via direct /submit once another entry occupies its slot
        $slot3 = $this->actingAs($recordOfficer, 'sanctum')->postJson('/api/timetables', [
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => null,
            'section_id' => $scenario['section']->id,
            'class_subject_id' => $firstClassSubject->id,
            'teacher_assignment_id' => $firstAssignment->id,
            'weekday' => 1,
            'period_number' => 3,
            'starts_at' => '09:40',
            'ends_at' => '10:25',
        ])->assertCreated();
        $rejectedId = (int) $slot3->json('data.id');
        $this->actingAs($recordOfficer, 'sanctum')->postJson("/api/timetables/{$rejectedId}/submit")->assertOk();
        $this->actingAs($director, 'sanctum')->postJson("/api/timetables/{$rejectedId}/review", ['decision' => 'rejected', 'review_note' => 'Change subject'])->assertOk();

        // Occupy 09:40-10:25 with Chemistry
        $this->actingAs($recordOfficer, 'sanctum')->postJson('/api/timetables', [
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => null,
            'section_id' => $scenario['section']->id,
            'class_subject_id' => $secondClassSubject->id,
            'teacher_assignment_id' => $secondAssignment->id,
            'weekday' => 1,
            'period_number' => 3,
            'starts_at' => '09:40',
            'ends_at' => '10:25',
        ])->assertCreated();

        // Re-submitting the rejected entry directly must be blocked by conflict validation
        $this->actingAs($recordOfficer, 'sanctum')->postJson("/api/timetables/{$rejectedId}/submit")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['starts_at']);
    }

    public function test_parent_timetable_student_id_filter_scopes_to_linked_child_and_denies_unlinked_child(): void
    {
        $first = $this->createAttendanceScenario();
        $second = $this->createAttendanceScenario();

        $firstStudentUser = $this->attachStudentUser($first['student']);
        $parentUser = $this->attachParentUser($first['student'], $first['school']);

        $firstRecordOfficer = $this->createSchoolStaff($first['school'], 'record_officer', 'Record Officer');
        $firstDirector = $this->createSchoolStaff($first['school'], 'director', 'Director');
        $secondRecordOfficer = $this->createSchoolStaff($second['school'], 'record_officer', 'Record Officer');
        $secondDirector = $this->createSchoolStaff($second['school'], 'director', 'Director');

        $firstClassSubject = ClassSubject::query()->where('section_id', $first['section']->id)->firstOrFail();
        $firstAssignment = $first['teacher']->assignments()->where('class_subject_id', $firstClassSubject->id)->firstOrFail();
        $firstEntryId = (int) $this->actingAs($firstRecordOfficer, 'sanctum')->postJson('/api/timetables', [
            'academic_year_id' => $first['academic_year']->id,
            'section_id' => $first['section']->id,
            'class_subject_id' => $firstClassSubject->id,
            'teacher_assignment_id' => $firstAssignment->id,
            'weekday' => 1,
            'period_number' => 1,
            'starts_at' => '08:00',
            'ends_at' => '08:45',
        ])->assertCreated()->json('data.id');
        $this->actingAs($firstRecordOfficer, 'sanctum')->postJson("/api/timetables/{$firstEntryId}/submit")->assertOk();
        $this->actingAs($firstDirector, 'sanctum')->postJson("/api/timetables/{$firstEntryId}/review", ['decision' => 'approved'])->assertOk();

        $secondClassSubject = ClassSubject::query()->where('section_id', $second['section']->id)->firstOrFail();
        $secondAssignment = $second['teacher']->assignments()->where('class_subject_id', $secondClassSubject->id)->firstOrFail();
        $secondEntryId = (int) $this->actingAs($secondRecordOfficer, 'sanctum')->postJson('/api/timetables', [
            'academic_year_id' => $second['academic_year']->id,
            'section_id' => $second['section']->id,
            'class_subject_id' => $secondClassSubject->id,
            'teacher_assignment_id' => $secondAssignment->id,
            'weekday' => 2,
            'period_number' => 2,
            'starts_at' => '09:00',
            'ends_at' => '09:45',
        ])->assertCreated()->json('data.id');
        $this->actingAs($secondRecordOfficer, 'sanctum')->postJson("/api/timetables/{$secondEntryId}/submit")->assertOk();
        $this->actingAs($secondDirector, 'sanctum')->postJson("/api/timetables/{$secondEntryId}/review", ['decision' => 'approved'])->assertOk();

        // Linked parent sees only linked child's approved timetable when filtering by student_id
        $this->actingAs($parentUser, 'sanctum')
            ->getJson('/api/timetables?student_id='.$first['student']->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $firstEntryId);

        // Requesting an unlinked student's timetable returns 404
        $this->actingAs($parentUser, 'sanctum')
            ->getJson('/api/timetables?student_id='.$second['student']->id)
            ->assertNotFound();

        // Student & assigned teacher scopes remain intact
        $this->actingAs($firstStudentUser, 'sanctum')
            ->getJson('/api/timetables')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $firstEntryId);

        $this->actingAs($first['teacher_user'], 'sanctum')
            ->getJson('/api/timetables')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $firstEntryId);
    }

    private function createSchoolStaff(School $school, string $roleName, string $label): User
    {
        $user = User::factory()->create();
        $this->assignRole($user, $roleName, $label);
        $user->schools()->attach($school, ['position' => $label, 'status' => 'active']);

        return $user;
    }

    private function attachStudentUser(Student $student): User
    {
        $user = User::factory()->create();
        $this->assignRole($user, 'student', 'Student');
        $student->forceFill(['user_id' => $user->id])->save();

        return $user;
    }

    private function attachParentUser(Student $student, School $school): User
    {
        $user = User::factory()->create();
        $this->assignRole($user, 'parent', 'Parent');
        $user->schools()->attach($school, ['position' => 'Parent', 'status' => 'active']);
        $parent = StudentParent::query()->create([
            'user_id' => $user->id,
            'first_name' => 'Linked',
            'last_name' => 'Parent',
        ]);
        $parent->students()->attach($student, ['relationship' => 'parent', 'is_primary_contact' => true]);

        return $user;
    }
}
