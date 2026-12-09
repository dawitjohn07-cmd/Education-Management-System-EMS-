<?php

namespace Tests\Feature;

use App\Models\ClassSubject;
use App\Models\EducationOfficer;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentParent;
use App\Models\Term;
use App\Models\User;
use Database\Seeders\EmsAccessControlSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CreatesAttendanceScenario;
use Tests\TestCase;

class CrossUserWorkflowsAuditTest extends TestCase
{
    use CreatesAttendanceScenario;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EmsAccessControlSeeder::class);
    }

    public function test_assessment_workflow_roster_marks_review_notifications_publish_results_and_denials(): void
    {
        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();
        $classSubject = ClassSubject::query()->where('section_id', $scenario['section']->id)->firstOrFail();

        $director = $this->createSchoolStaff($scenario['school'], 'director', 'Director');
        $otherDirector = $this->createSchoolStaff($otherSchool['school'], 'director', 'Director');
        $recordOfficer = $this->createSchoolStaff($scenario['school'], 'record_officer', 'Record Officer');
        $studentUser = $this->attachStudentUser($scenario['student']);
        $parentUser = $this->attachParentUser($scenario['student'], $scenario['school']);
        $unrelatedParentUser = $this->attachParentUser($otherSchool['student'], $otherSchool['school']);

        $assessmentResponse = $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->postJson('/api/assessments', [
                'section_id' => $scenario['section']->id,
                'subject_id' => $classSubject->subject_id,
                'title' => 'Midterm Physics Audit',
                'type' => 'Exam',
                'maximum_marks' => 100,
                'assessment_date' => now()->toDateString(),
            ])
            ->assertCreated();
        $assessmentId = (int) $assessmentResponse->json('data.id');

        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->postJson("/api/assessments/{$assessmentId}/activate")
            ->assertOk();

        // Regression for Defect #1: StudentEnrollment query must scope via student.school_id, not student_enrollments.school_id.
        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->getJson("/api/assessments/{$assessmentId}/roster")
            ->assertOk()
            ->assertJsonPath('data.0.student_enrollment_id', $scenario['enrollment']->id)
            ->assertJsonPath('data.0.student.id', $scenario['student']->id);

        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->putJson("/api/assessments/{$assessmentId}/marks", [
                'marks' => [[
                    'student_enrollment_id' => $scenario['enrollment']->id,
                    'marks_obtained' => 88.5,
                    'feedback' => 'Solid reasoning.',
                ]],
            ])
            ->assertOk();

        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->postJson("/api/assessments/{$assessmentId}/submit")
            ->assertOk()
            ->assertJsonPath('data.result_batch.status', 'submitted');

        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $director->id,
        ]);

        // Regression for Defect #5: Director review queue must include loaded marks count.
        $this->actingAs($director, 'sanctum')
            ->getJson('/api/assessments/review?status=submitted')
            ->assertOk()
            ->assertJsonPath('data.0.id', $assessmentId)
            ->assertJsonCount(1, 'data.0.marks');

        // Cross-school Director cannot review another school's assessment.
        $this->actingAs($otherDirector, 'sanctum')
            ->postJson("/api/assessments/{$assessmentId}/review", ['decision' => 'approved'])
            ->assertNotFound();

        $this->actingAs($director, 'sanctum')
            ->postJson("/api/assessments/{$assessmentId}/review", ['decision' => 'approved'])
            ->assertOk()
            ->assertJsonPath('data.result_batch.status', 'approved');

        // Before publication, student and parent must not see marks.
        $this->actingAs($studentUser, 'sanctum')->getJson('/api/results/me')
            ->assertOk()
            ->assertJsonCount(0, 'data.assessment_results');

        $this->actingAs($director, 'sanctum')
            ->postJson("/api/assessments/{$assessmentId}/publish")
            ->assertOk()
            ->assertJsonPath('data.result_batch.status', 'published');

        $this->actingAs($studentUser, 'sanctum')->getJson('/api/results/me')
            ->assertOk()
            ->assertJsonPath('data.assessment_results.0.marks_obtained', '88.50');

        $this->actingAs($parentUser, 'sanctum')->getJson('/api/results/students/'.$scenario['student']->id)
            ->assertOk()
            ->assertJsonPath('data.assessment_results.0.marks_obtained', '88.50');

        $this->actingAs($parentUser, 'sanctum')->getJson('/api/results/students/'.$scenario['student']->id.'/transcript')
            ->assertOk()
            ->assertJsonPath('data.document_type', 'unofficial_student_transcript')
            ->assertJsonCount(1, 'data.assessment_results');

        // Unrelated parent cannot view another family's results.
        $this->actingAs($unrelatedParentUser, 'sanctum')
            ->getJson('/api/results/students/'.$scenario['student']->id)
            ->assertNotFound();

        // Student & Parent receive notifications and can mark only their own notifications read.
        $studentNotifResponse = $this->actingAs($studentUser, 'sanctum')->getJson('/api/notifications')->assertOk();
        $studentNotifId = $studentNotifResponse->json('data.data.0.id');
        $this->assertNotNull($studentNotifId);

        $this->actingAs($unrelatedParentUser, 'sanctum')
            ->postJson("/api/notifications/{$studentNotifId}/read")
            ->assertNotFound();

        $this->actingAs($studentUser, 'sanctum')
            ->postJson("/api/notifications/{$studentNotifId}/read")
            ->assertOk();

        // Record Officer can export published class results and preview school rankings within school.
        $this->actingAs($recordOfficer, 'sanctum')
            ->get('/api/assessments/reports/class-results?academic_year_id='.$scenario['academic_year']->id)
            ->assertOk();

        $this->actingAs($recordOfficer, 'sanctum')
            ->getJson('/api/rankings?school_id='.$scenario['school']->id
                .'&academic_year_id='.$scenario['academic_year']->id
                .'&scope=section&section_id='.$scenario['section']->id)
            ->assertOk()
            ->assertJsonCount(1, 'ranked_students');
    }

    public function test_assignment_workflow_shapes_submissions_and_completes_end_to_end(): void
    {
        $scenario = $this->createAttendanceScenario();
        $classSubject = ClassSubject::query()->where('section_id', $scenario['section']->id)->firstOrFail();
        $teacherAssignment = $scenario['teacher']->assignments()->where('class_subject_id', $classSubject->id)->firstOrFail();

        $studentUser = $this->attachStudentUser($scenario['student']);
        $parentUser = $this->attachParentUser($scenario['student'], $scenario['school']);
        $recordOfficer = $this->createSchoolStaff($scenario['school'], 'record_officer', 'Record Officer');

        $draft = $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->postJson('/api/assignments', [
                'academic_year_id' => $scenario['academic_year']->id,
                'term_id' => null,
                'class_subject_id' => $classSubject->id,
                'teacher_assignment_id' => $teacherAssignment->id,
                'title' => 'Lab Worksheet',
                'instructions' => 'Write a concise lab summary.',
                'due_at' => now()->addDays(2)->toIso8601String(),
                'maximum_score' => 10,
            ])
            ->assertCreated();
        $assignmentId = (int) $draft->json('data.id');

        // Draft must not appear to student before publishing.
        $this->actingAs($studentUser, 'sanctum')->getJson('/api/assignments')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->postJson("/api/assignments/{$assignmentId}/publish")
            ->assertOk()
            ->assertJsonPath('data.status', 'published');

        // Regression for Defect #2: submit(), submissions(), and grade() return shaped student object matching Angular UI.
        $submitted = $this->actingAs($studentUser, 'sanctum')
            ->postJson("/api/assignments/{$assignmentId}/submissions", [
                'answer' => 'Energy is conserved across closed mechanical systems.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.student.id', $scenario['student']->id)
            ->assertJsonPath('data.student.registration_number', $scenario['student']->registration_number)
            ->assertJsonPath('data.student.name', trim($scenario['student']->first_name.' '.$scenario['student']->last_name));
        $submissionId = (int) $submitted->json('data.id');

        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->getJson("/api/assignments/{$assignmentId}/submissions")
            ->assertOk()
            ->assertJsonPath('data.0.id', $submissionId)
            ->assertJsonPath('data.0.student.id', $scenario['student']->id)
            ->assertJsonPath('data.0.student.registration_number', $scenario['student']->registration_number)
            ->assertJsonPath('data.0.student.name', trim($scenario['student']->first_name.' '.$scenario['student']->last_name))
            ->assertJsonStructure(['data', 'meta' => ['current_page', 'last_page', 'total']]);

        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->postJson("/api/assignments/{$assignmentId}/submissions/{$submissionId}/grade", [
                'score' => 9.5,
                'feedback' => 'Well explained.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'graded')
            ->assertJsonPath('data.score', '9.50')
            ->assertJsonPath('data.student.name', trim($scenario['student']->first_name.' '.$scenario['student']->last_name));

        $this->actingAs($parentUser, 'sanctum')
            ->getJson('/api/assignments')
            ->assertOk()
            ->assertJsonPath('data.0.submissions.0.score', '9.50')
            ->assertJsonPath('data.0.submissions.0.feedback', 'Well explained.');

        $this->actingAs($recordOfficer, 'sanctum')->getJson('/api/assignments')->assertForbidden();
    }

    public function test_announcements_author_visibility_transfer_parent_boundary_and_direct_messages(): void
    {
        $schoolA = $this->createAttendanceScenario();
        $schoolB = $this->createAttendanceScenario();

        $officerA = $this->createSchoolStaff($schoolA['school'], 'record_officer', 'Record Officer');
        $directorA = $this->createSchoolStaff($schoolA['school'], 'director', 'Director');
        $officerB = $this->createSchoolStaff($schoolB['school'], 'record_officer', 'Record Officer');

        $studentUser = $this->attachStudentUser($schoolA['student']);
        $parentUser = $this->attachParentUser($schoolA['student'], $schoolA['school']);

        // Regression for Defect #4A: Author can see own announcement even when audience excludes record_officer.
        $this->actingAs($officerA, 'sanctum')
            ->postJson('/api/communication/announcements', [
                'school_id' => $schoolA['school']->id,
                'title' => 'Parent & Student Briefing',
                'body' => 'Term dates are posted.',
                'audience_roles' => ['student', 'parent'],
            ])
            ->assertCreated();

        $this->actingAs($officerA, 'sanctum')
            ->getJson('/api/communication/announcements')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Parent & Student Briefing');

        $this->actingAs($studentUser, 'sanctum')
            ->getJson('/api/communication/announcements')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($parentUser, 'sanctum')
            ->getJson('/api/communication/announcements')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Direct messaging Teacher -> Parent & Student -> Teacher.
        $this->actingAs($schoolA['teacher_user'], 'sanctum')
            ->getJson('/api/communication/recipients?student_id='.$schoolA['student']->id)
            ->assertOk()
            ->assertJsonFragment(['id' => $parentUser->id, 'role' => 'parent'])
            ->assertJsonFragment(['id' => $studentUser->id, 'role' => 'student']);

        $msgResponse = $this->actingAs($schoolA['teacher_user'], 'sanctum')
            ->postJson('/api/communication/messages', [
                'student_id' => $schoolA['student']->id,
                'recipient_id' => $parentUser->id,
                'body' => 'Please review homework progress.',
            ])
            ->assertCreated();
        $messageId = (int) $msgResponse->json('data.id');

        $this->actingAs($parentUser, 'sanctum')
            ->postJson("/api/communication/messages/{$messageId}/read")
            ->assertOk();

        $this->actingAs($parentUser, 'sanctum')
            ->postJson('/api/communication/messages', [
                'student_id' => $schoolA['student']->id,
                'recipient_id' => $schoolA['teacher_user']->id,
                'body' => 'Thank you for letting us know.',
            ])
            ->assertCreated();

        // Transfer student from School A to School B and approve via School A Director.
        $transfer = $this->actingAs($officerA, 'sanctum')
            ->postJson('/api/students/'.$schoolA['student']->id.'/transfers', [
                'to_school_id' => $schoolB['school']->id,
                'from_enrollment_id' => $schoolA['enrollment']->id,
                'academic_year_id' => $schoolB['academic_year']->id,
                'school_class_id' => $schoolB['section']->school_class_id,
                'section_id' => $schoolB['section']->id,
                'effective_on' => now()->toDateString(),
                'reason' => 'Relocation',
            ])
            ->assertCreated();
        $mobilityId = (int) $transfer->json('data.id');

        // Destination Director must not be allowed to approve transfer.
        $directorB = $this->createSchoolStaff($schoolB['school'], 'director', 'Director');
        $this->actingAs($directorB, 'sanctum')
            ->postJson("/api/student-mobility/{$mobilityId}/review", ['decision' => 'approved'])
            ->assertNotFound();

        $this->actingAs($directorA, 'sanctum')
            ->postJson("/api/student-mobility/{$mobilityId}/review", ['decision' => 'approved'])
            ->assertOk();

        // Regression for Defect #4B: Parent retains school_user row at School A, but linked child is now in School B.
        $this->actingAs($officerA, 'sanctum')
            ->postJson('/api/communication/announcements', [
                'school_id' => $schoolA['school']->id,
                'title' => 'School A Only Notice',
                'body' => 'Parents with children at School A.',
                'audience_roles' => ['parent'],
            ])
            ->assertCreated();

        $this->actingAs($officerB, 'sanctum')
            ->postJson('/api/communication/announcements', [
                'school_id' => $schoolB['school']->id,
                'title' => 'Welcome to School B',
                'body' => 'Orientation for new families.',
                'audience_roles' => ['parent'],
            ])
            ->assertCreated();

        $parentAnnouncements = $this->actingAs($parentUser->fresh(), 'sanctum')
            ->getJson('/api/communication/announcements')
            ->assertOk();

        $titles = collect($parentAnnouncements->json('data'))->pluck('title')->all();
        $this->assertNotContains('School A Only Notice', $titles);
        $this->assertContains('Welcome to School B', $titles);
    }

    public function test_attendance_timetables_exams_documents_id_cards_and_regional_reporting_workflows(): void
    {
        Storage::fake('local');

        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();
        $classSubject = ClassSubject::query()->where('section_id', $scenario['section']->id)->firstOrFail();
        $teacherAssignment = $scenario['teacher']->assignments()->where('class_subject_id', $classSubject->id)->firstOrFail();

        $recordOfficer = $this->createSchoolStaff($scenario['school'], 'record_officer', 'Record Officer');
        $director = $this->createSchoolStaff($scenario['school'], 'director', 'Director');
        $studentUser = $this->attachStudentUser($scenario['student']);
        $parentUser = $this->attachParentUser($scenario['student'], $scenario['school']);
        $unrelatedParent = $this->attachParentUser($otherSchool['student'], $otherSchool['school']);

        // Attendance: Teacher -> Director -> Student & Parent + School Report
        $session = $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->postJson('/api/attendance/sessions', [
                'section_id' => $scenario['section']->id,
                'attendance_date' => now()->toDateString(),
                'session_type' => 'daily',
                'records' => [[
                    'student_enrollment_id' => $scenario['enrollment']->id,
                    'status' => 'present',
                ]],
            ])
            ->assertCreated();
        $sessionId = (int) $session->json('data.id');

        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->postJson("/api/attendance/sessions/{$sessionId}/submit")
            ->assertOk();
        $this->actingAs($director, 'sanctum')
            ->postJson("/api/attendance/sessions/{$sessionId}/review", ['decision' => 'approved'])
            ->assertOk();

        $this->actingAs($parentUser, 'sanctum')
            ->getJson('/api/attendance/students/'.$scenario['student']->id.'/records')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'present');
        $this->actingAs($recordOfficer, 'sanctum')
            ->getJson('/api/attendance/sessions')
            ->assertForbidden();
        $this->actingAs($director, 'sanctum')
            ->getJson('/api/attendance/reports/school-summary?school_id='.$scenario['school']->id
                .'&from_date='.now()->toDateString()
                .'&to_date='.now()->toDateString())
            ->assertOk()
            ->assertJsonPath('data.totals.approved_session_count', 1);

        // Timetable & Exam schedule: Record Officer -> Director -> Teacher/Student/Parent/Education Officer
        $timetable = $this->actingAs($recordOfficer, 'sanctum')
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
            ->assertCreated();
        $timetableId = (int) $timetable->json('data.id');
        $this->actingAs($recordOfficer, 'sanctum')->postJson("/api/timetables/{$timetableId}/submit")->assertOk();
        $this->actingAs($studentUser, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($director, 'sanctum')->postJson("/api/timetables/{$timetableId}/review", ['decision' => 'approved'])->assertOk();
        $this->actingAs($studentUser, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($parentUser, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($scenario['teacher_user'], 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(1, 'data');

        $exam = $this->actingAs($recordOfficer, 'sanctum')
            ->postJson('/api/exam-schedules', [
                'school_id' => $scenario['school']->id,
                'academic_year_id' => $scenario['academic_year']->id,
                'term_id' => null,
                'school_class_id' => $scenario['section']->school_class_id,
                'section_id' => $scenario['section']->id,
                'subject_id' => $classSubject->subject_id,
                'teacher_id' => $scenario['teacher']->id,
                'title' => 'Final Audit Exam',
                'exam_date' => now()->addWeek()->toDateString(),
                'starts_at' => '09:00',
                'ends_at' => '10:30',
                'room' => 'Hall A',
            ])
            ->assertCreated();
        $examId = (int) $exam->json('data.id');
        $this->actingAs($recordOfficer, 'sanctum')->postJson("/api/exam-schedules/{$examId}/submit")->assertOk();
        $this->actingAs($studentUser, 'sanctum')->getJson('/api/exam-schedules')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($director, 'sanctum')->postJson("/api/exam-schedules/{$examId}/review", ['decision' => 'approved'])->assertOk();
        $this->actingAs($studentUser, 'sanctum')->getJson('/api/exam-schedules')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($parentUser, 'sanctum')->getJson('/api/exam-schedules')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($scenario['teacher_user'], 'sanctum')->getJson('/api/exam-schedules')->assertOk()->assertJsonCount(1, 'data');

        // Documents & ID cards: Record Officer -> Director -> Student & Parent
        $document = $this->actingAs($recordOfficer, 'sanctum')
            ->post('/api/students/'.$scenario['student']->id.'/documents', [
                'document_type' => 'birth_certificate',
                'file' => UploadedFile::fake()->create('doc.pdf', 64, 'application/pdf'),
            ])
            ->assertCreated();
        $docId = (int) $document->json('data.id');
        $this->actingAs($director, 'sanctum')
            ->postJson("/api/student-documents/{$docId}/review", ['decision' => 'verified'])
            ->assertOk();
        $this->actingAs($parentUser, 'sanctum')
            ->get('/api/student-documents/'.$docId.'/download')
            ->assertOk();
        $this->actingAs($unrelatedParent, 'sanctum')
            ->get('/api/student-documents/'.$docId.'/download')
            ->assertNotFound();

        $this->actingAs($recordOfficer, 'sanctum')
            ->postJson('/api/schools/'.$scenario['school']->id.'/id-cards/bulk', [
                'student_ids' => [$scenario['student']->id],
                'issued_on' => now()->toDateString(),
            ])
            ->assertCreated();
        $this->actingAs($parentUser, 'sanctum')
            ->getJson('/api/students/'.$scenario['student']->id.'/id-card')
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        // Regional reporting: Education Officer <-> Director
        $officerUser = User::factory()->create();
        $this->assignRole($officerUser, 'education_officer', 'Education Officer');
        EducationOfficer::query()->create([
            'user_id' => $officerUser->id,
            'region_id' => $scenario['school']->region_id,
            'access_level' => 'regional',
            'employee_number' => 'EO-AUDIT-'.uniqid(),
        ]);

        $period = $this->actingAs($officerUser, 'sanctum')
            ->postJson('/api/regional-reporting/periods', [
                'region_id' => $scenario['school']->region_id,
                'label' => 'Audit Term 1',
                'starts_on' => $scenario['academic_year']->starts_on->toDateString(),
                'ends_on' => $scenario['academic_year']->ends_on->toDateString(),
            ])
            ->assertCreated();
        $periodId = (int) $period->json('data.id');

        $regSubject = $this->actingAs($officerUser, 'sanctum')
            ->postJson('/api/regional-reporting/subjects', [
                'region_id' => $scenario['school']->region_id,
                'name' => 'Audit Physics',
                'code' => 'AUD-PHY',
            ])
            ->assertCreated();
        $regSubjectId = (int) $regSubject->json('data.regional_subject_id');

        $term = Term::query()->create([
            'academic_year_id' => $scenario['academic_year']->id,
            'name' => 'Audit Term 1',
            'sequence' => 1,
            'starts_on' => $scenario['academic_year']->starts_on->toDateString(),
            'ends_on' => $scenario['academic_year']->ends_on->toDateString(),
            'status' => 'active',
        ]);

        $this->actingAs($director, 'sanctum')
            ->putJson('/api/regional-reporting/schools/'.$scenario['school']->id.'/terms/'.$term->id, [
                'regional_reporting_period_id' => $periodId,
            ])
            ->assertOk();

        $this->actingAs($director, 'sanctum')
            ->putJson('/api/regional-reporting/schools/'.$scenario['school']->id.'/subjects/'.$classSubject->subject_id, [
                'regional_subject_id' => $regSubjectId,
            ])
            ->assertOk();

        $this->actingAs($officerUser, 'sanctum')
            ->getJson("/api/regional-reporting/periods/{$periodId}/summary")
            ->assertOk()
            ->assertJsonPath('data.period.id', $periodId);
        $this->actingAs($officerUser, 'sanctum')
            ->getJson("/api/regional-reporting/periods/{$periodId}/attendance-summary")
            ->assertOk()
            ->assertJsonPath('data.totals.approved_session_count', 1);
    }

    public function test_education_officer_can_message_authorized_directors_and_directors_can_reply_within_scope(): void
    {
        $schoolA = $this->createAttendanceScenario();
        $schoolB = $this->createAttendanceScenario();
        $outside = $this->createAttendanceScenario();
        $schoolB['school']->forceFill(['region_id' => $schoolA['school']->region_id])->save();

        $directorA = $this->createSchoolStaff($schoolA['school'], 'director', 'Director');
        $directorB = $this->createSchoolStaff($schoolB['school'], 'director', 'Director');
        $directorOutside = $this->createSchoolStaff($outside['school'], 'director', 'Director');
        $inactiveDirectorA = $this->createSchoolStaff($schoolA['school'], 'director', 'Director');
        $inactiveDirectorA->forceFill(['is_active' => false])->save();

        $regionalEo = User::factory()->create(['name' => 'Regional Officer']);
        $this->assignRole($regionalEo, 'education_officer', 'Education Officer');
        EducationOfficer::query()->create([
            'user_id' => $regionalEo->id,
            'region_id' => $schoolA['school']->region_id,
            'access_level' => 'regional',
            'employee_number' => 'EO-MSG-1',
        ]);

        $schoolEo = User::factory()->create(['name' => 'School Officer']);
        $this->assignRole($schoolEo, 'education_officer', 'Education Officer');
        EducationOfficer::query()->create([
            'user_id' => $schoolEo->id,
            'region_id' => $schoolA['school']->region_id,
            'school_id' => $schoolA['school']->id,
            'access_level' => 'school',
            'employee_number' => 'EO-MSG-2',
        ]);

        // 1. Regional EO sees active Directors in Region A only; School EO sees only School A Director
        $regionalRecipients = $this->actingAs($regionalEo, 'sanctum')
            ->getJson('/api/communication/recipients')
            ->assertOk()
            ->json('data');
        $regionalRecipientIds = collect($regionalRecipients)->pluck('id')->all();
        $this->assertContains($directorA->id, $regionalRecipientIds);
        $this->assertContains($directorB->id, $regionalRecipientIds);
        $this->assertNotContains($directorOutside->id, $regionalRecipientIds);
        $this->assertNotContains($inactiveDirectorA->id, $regionalRecipientIds);

        $schoolRecipients = $this->actingAs($schoolEo, 'sanctum')
            ->getJson('/api/communication/recipients')
            ->assertOk()
            ->json('data');
        $this->assertSame([$directorA->id], collect($schoolRecipients)->pluck('id')->all());

        // 2. EO cannot view out-of-scope school recipients or message out-of-scope Directors / non-Director roles
        $this->actingAs($schoolEo, 'sanctum')
            ->getJson('/api/communication/recipients?school_id='.$schoolB['school']->id)
            ->assertNotFound();
        $this->actingAs($regionalEo, 'sanctum')
            ->postJson('/api/communication/messages', [
                'school_id' => $outside['school']->id,
                'recipient_id' => $directorOutside->id,
                'body' => 'Out of region attempt',
            ])
            ->assertNotFound();
        $this->actingAs($schoolEo, 'sanctum')
            ->postJson('/api/communication/messages', [
                'school_id' => $schoolB['school']->id,
                'recipient_id' => $directorB->id,
                'body' => 'Other school in region blocked for school-level officer',
            ])
            ->assertNotFound();
        $this->actingAs($regionalEo, 'sanctum')
            ->postJson('/api/communication/messages', [
                'school_id' => $schoolA['school']->id,
                'recipient_id' => $schoolA['teacher_user']->id,
                'body' => 'Cannot message teacher directly',
            ])
            ->assertNotFound();

        // 3. Regional EO starts a conversation with Director A (without student_id); Director A sees unread count, reads, and replies
        $eoMsgResp = $this->actingAs($regionalEo, 'sanctum')
            ->postJson('/api/communication/messages', [
                'school_id' => $schoolA['school']->id,
                'recipient_id' => $directorA->id,
                'body' => 'Please review Term 1 regional period mapping.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.school_id', $schoolA['school']->id)
            ->assertJsonPath('data.student_id', null)
            ->assertJsonPath('data.sender.id', $regionalEo->id)
            ->assertJsonPath('data.recipient.id', $directorA->id);
        $eoMsgId = (int) $eoMsgResp->json('data.id');

        $this->actingAs($directorA, 'sanctum')
            ->getJson('/api/communication/unread-counts')
            ->assertOk()
            ->assertJsonPath('data.unread_messages', 1);

        $this->actingAs($directorA, 'sanctum')
            ->postJson("/api/communication/messages/{$eoMsgId}/read")
            ->assertOk()
            ->assertJsonPath('unread_messages', 0);

        // Authorized Director replies on the oversight thread
        $this->actingAs($directorA, 'sanctum')
            ->postJson('/api/communication/messages', [
                'school_id' => $schoolA['school']->id,
                'recipient_id' => $regionalEo->id,
                'body' => 'Term 1 mapping and published results are updated.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.student_id', null);

        // Both parties see full conversation history; unrelated outside Director cannot reply or see EO messages
        $eoInbox = $this->actingAs($regionalEo, 'sanctum')
            ->getJson('/api/communication/messages')
            ->assertOk()
            ->assertJsonPath('unread_count', 1);
        $this->assertCount(2, $eoInbox->json('data'));

        $this->actingAs($directorOutside, 'sanctum')
            ->postJson('/api/communication/messages', [
                'school_id' => $outside['school']->id,
                'recipient_id' => $regionalEo->id,
                'body' => 'Out-of-region Director cannot message Region A officer',
            ])
            ->assertNotFound();

        $this->actingAs($directorOutside, 'sanctum')
            ->postJson("/api/communication/messages/{$eoMsgId}/read")
            ->assertNotFound();
    }

    public function test_announcements_are_blocked_for_education_officer_while_remaining_active_for_other_roles(): void
    {
        $schoolA = $this->createAttendanceScenario();
        $director = $this->createSchoolStaff($schoolA['school'], 'director', 'Director');
        $recordOfficer = $this->createSchoolStaff($schoolA['school'], 'record_officer', 'Record Officer');
        $studentUser = $this->attachStudentUser($schoolA['student']);
        $parentUser = $this->attachParentUser($schoolA['student'], $schoolA['school']);

        $eoUser = User::factory()->create();
        $this->assignRole($eoUser, 'education_officer', 'Education Officer');
        EducationOfficer::query()->create([
            'user_id' => $eoUser->id,
            'region_id' => $schoolA['school']->region_id,
            'access_level' => 'regional',
            'employee_number' => 'EO-ANN-1',
        ]);

        // Education Officer is blocked from reading or publishing announcements
        $this->actingAs($eoUser, 'sanctum')
            ->getJson('/api/communication/announcements')
            ->assertForbidden();

        // Targeting education_officer in announcement audience is rejected
        $this->actingAs($director, 'sanctum')
            ->postJson('/api/communication/announcements', [
                'school_id' => $schoolA['school']->id,
                'title' => 'Officer notice',
                'body' => 'Not for EO.',
                'audience_roles' => ['education_officer'],
            ])
            ->assertUnprocessable();

        // Other authorized roles retain full announcements workflow
        $this->actingAs($director, 'sanctum')
            ->postJson('/api/communication/announcements', [
                'school_id' => $schoolA['school']->id,
                'title' => 'School Assembly',
                'body' => 'Friday morning.',
                'audience_roles' => ['teacher', 'student', 'parent'],
            ])
            ->assertCreated();

        foreach ([$director, $recordOfficer, $schoolA['teacher_user'], $studentUser, $parentUser] as $allowedUser) {
            $this->actingAs($allowedUser, 'sanctum')
                ->getJson('/api/communication/announcements')
                ->assertOk();
        }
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
            'first_name' => 'Audit',
            'last_name' => 'Parent',
        ]);
        $parent->students()->attach($student, ['relationship' => 'parent', 'is_primary_contact' => true]);

        return $user;
    }
}
