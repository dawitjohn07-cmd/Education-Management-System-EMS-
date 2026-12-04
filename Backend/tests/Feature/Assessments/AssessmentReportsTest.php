<?php

namespace Tests\Feature\Assessments;

use App\Models\Assessment;
use App\Models\AssessmentMark;
use App\Models\ClassSubject;
use App\Models\EducationOfficer;
use App\Models\GradeLevel;
use App\Models\Permission;
use App\Models\Region;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use Database\Seeders\EmsAccessControlSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\CreatesAttendanceScenario;
use Tests\TestCase;

class AssessmentReportsTest extends TestCase
{
    use CreatesAttendanceScenario;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EmsAccessControlSeeder::class);
    }

    public function test_legacy_regional_report_routes_require_explicit_shared_periods(): void
    {
        $scenario = $this->createAttendanceScenario();
        $officer = $this->createRegionalOfficer($scenario['school']->region);

        $this->actingAs($officer, 'sanctum')->getJson('/api/assessments/reports/regional-options')->assertStatus(410);
        $this->actingAs($officer, 'sanctum')->getJson('/api/assessments/reports/regional-summary?academic_year_id=1')->assertStatus(410);
    }

    public function test_school_level_class_report_remains_available_to_authorized_record_officer(): void
    {
        $scenario = $this->createAttendanceScenario();
        $term = $this->createPublishedAssessmentMark($scenario, '2026');
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $response = $this->actingAs($officer, 'sanctum')->get('/api/assessments/reports/class-results?school_id='.$scenario['school']->id
            .'&academic_year_id='.$scenario['academic_year']->id.'&term_id='.$term->id)->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString($scenario['student']->registration_number, $csv);
        $this->assertStringContainsString($scenario['student']->first_name, $csv);

        $systemAdmin = User::factory()->create();
        $this->assignRole($systemAdmin, 'system_admin', 'System Admin');
        $this->actingAs($systemAdmin, 'sanctum')->getJson('/api/assessments/reports/class-results?school_id='.$scenario['school']->id
            .'&academic_year_id='.$scenario['academic_year']->id.'&term_id='.$term->id)->assertForbidden();
    }

    public function test_school_level_report_preserves_marks_from_a_transferred_enrollment(): void
    {
        $scenario = $this->createAttendanceScenario();
        $destination = $this->createAttendanceScenario();
        $term = $this->createPublishedAssessmentMark($scenario, '2026');
        $scenario['enrollment']->forceFill(['status' => 'transferred'])->save();
        $scenario['student']->forceFill(['school_id' => $destination['school']->id])->save();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $response = $this->actingAs($officer, 'sanctum')->get('/api/assessments/reports/class-results?school_id='.$scenario['school']->id
            .'&academic_year_id='.$scenario['academic_year']->id.'&term_id='.$term->id)->assertOk();

        $this->assertStringContainsString($scenario['student']->registration_number, $response->streamedContent());
    }

    public function test_record_officer_class_results_export_supports_all_grade_section_and_combined_filters(): void
    {
        $scenario = $this->createAttendanceScenario();
        $school = $scenario['school'];
        $academicYear = $scenario['academic_year'];
        $gradeA = $scenario['section']->schoolClass->gradeLevel;
        $sectionA = $scenario['section'];
        $subject = $sectionA->classSubjects()->firstOrFail()->subject;

        // Second section in the same grade level
        $sectionB = Section::factory()->for($sectionA->schoolClass, 'schoolClass')->create(['name' => 'Section-B-'.uniqid()]);
        ClassSubject::factory()->for($sectionB)->for($subject)->create();
        $studentB = Student::factory()->for($school)->create([
            'registration_number' => 'REG-G7-B',
            'first_name' => 'Biniam',
            'last_name' => 'Tadesse',
        ]);
        $enrollmentB = StudentEnrollment::factory()
            ->for($studentB)
            ->for($academicYear)
            ->for($sectionA->schoolClass, 'schoolClass')
            ->for($sectionB)
            ->create();

        // Different grade level in the same school and academic year (Grade 8 - Section A)
        $gradeOther = GradeLevel::factory()->for($school)->create(['name' => 'Grade 8', 'sequence' => 8]);
        $classOther = SchoolClass::factory()->for($gradeOther, 'gradeLevel')->for($academicYear, 'academicYear')->create(['name' => 'Class 8']);
        $sectionOther = Section::factory()->for($classOther, 'schoolClass')->create(['name' => 'A']);
        $subjectOther = Subject::factory()->for($school)->create(['name' => 'Physics', 'code' => 'PHY-8']);
        ClassSubject::factory()->for($sectionOther)->for($subjectOther)->create();
        $studentOther = Student::factory()->for($school)->create([
            'registration_number' => 'REG-G8-A',
            'first_name' => 'Chaltu',
            'last_name' => 'Bekele',
        ]);
        $enrollmentOther = StudentEnrollment::factory()
            ->for($studentOther)
            ->for($academicYear)
            ->for($classOther, 'schoolClass')
            ->for($sectionOther)
            ->create();

        // Published assessments across all three sections
        $this->createPublishedMarkForEnrollment($school->id, $academicYear->id, $sectionA, $subject->id, $scenario['teacher']->id, $scenario['teacher_user']->id, $scenario['enrollment']->id, 18);
        $this->createPublishedMarkForEnrollment($school->id, $academicYear->id, $sectionB, $subject->id, $scenario['teacher']->id, $scenario['teacher_user']->id, $enrollmentB->id, 16);
        $this->createPublishedMarkForEnrollment($school->id, $academicYear->id, $sectionOther, $subjectOther->id, $scenario['teacher']->id, $scenario['teacher_user']->id, $enrollmentOther->id, 19);

        // Draft (unpublished) assessment in Grade 7 Section A must NOT be exported
        $unpublishedSubject = Subject::factory()->for($school)->create(['name' => 'Unpublished Subject', 'code' => 'UNPUB-1']);
        $unpublished = Assessment::query()->create([
            'school_id' => $school->id,
            'academic_year_id' => $academicYear->id,
            'term_id' => null,
            'school_class_id' => $sectionA->school_class_id,
            'section_id' => $sectionA->id,
            'subject_id' => $unpublishedSubject->id,
            'teacher_id' => $scenario['teacher']->id,
            'created_by' => $scenario['teacher_user']->id,
            'title' => 'Draft assessment',
            'type' => 'Quiz',
            'maximum_marks' => 20,
            'status' => 'open',
        ]);
        $unpublished->resultBatch()->create(['status' => 'submitted', 'revision' => 1]);
        AssessmentMark::query()->create([
            'assessment_id' => $unpublished->id,
            'student_enrollment_id' => $scenario['enrollment']->id,
            'entered_by' => $scenario['teacher_user']->id,
            'marks_obtained' => 11,
        ]);

        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($school, ['position' => 'Record Officer', 'status' => 'active']);

        // 1. All-filter export (no school_id, no grade_level_id, no section_id)
        $allCsv = $this->actingAs($officer, 'sanctum')
            ->get('/api/assessments/reports/class-results?academic_year_id='.$academicYear->id)
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString(
            'Registration number,Student,Subject,Marks,Maximum,Percentage,Grade',
            str_replace('"', '', $allCsv),
        );
        $this->assertStringContainsString($scenario['student']->registration_number, $allCsv);
        $this->assertStringContainsString($studentB->registration_number, $allCsv);
        $this->assertStringContainsString($studentOther->registration_number, $allCsv);
        $this->assertStringNotContainsString('Unpublished Subject', $allCsv);

        // 2. Grade-only filter
        $gradeOnlyCsv = $this->actingAs($officer, 'sanctum')
            ->get('/api/assessments/reports/class-results?academic_year_id='.$academicYear->id.'&grade_level_id='.$gradeA->id)
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString($scenario['student']->registration_number, $gradeOnlyCsv);
        $this->assertStringContainsString($studentB->registration_number, $gradeOnlyCsv);
        $this->assertStringNotContainsString($studentOther->registration_number, $gradeOnlyCsv);

        // 3. Section-only filter
        $sectionOnlyCsv = $this->actingAs($officer, 'sanctum')
            ->get('/api/assessments/reports/class-results?academic_year_id='.$academicYear->id.'&section_id='.$sectionB->id)
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString($studentB->registration_number, $sectionOnlyCsv);
        $this->assertStringNotContainsString($scenario['student']->registration_number, $sectionOnlyCsv);
        $this->assertStringNotContainsString($studentOther->registration_number, $sectionOnlyCsv);

        // 4. Combined grade + section filter
        $combinedCsv = $this->actingAs($officer, 'sanctum')
            ->get('/api/assessments/reports/class-results?academic_year_id='.$academicYear->id.'&grade_level_id='.$gradeA->id.'&section_id='.$sectionA->id)
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString($scenario['student']->registration_number, $combinedCsv);
        $this->assertStringNotContainsString($studentB->registration_number, $combinedCsv);
        $this->assertStringNotContainsString($studentOther->registration_number, $combinedCsv);
    }

    public function test_record_officer_class_results_export_rejects_out_of_school_and_mismatched_filters(): void
    {
        $schoolA = $this->createAttendanceScenario();
        $schoolB = $this->createAttendanceScenario();
        $termB = $this->createPublishedAssessmentMark($schoolB, '2026');

        $gradeOtherInA = GradeLevel::factory()->for($schoolA['school'])->create(['name' => 'Grade 8', 'sequence' => 8]);

        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($schoolA['school'], ['position' => 'Record Officer', 'status' => 'active']);

        // Reject out-of-school school_id
        $this->actingAs($officer, 'sanctum')
            ->getJson('/api/assessments/reports/class-results?school_id='.$schoolB['school']->id.'&academic_year_id='.$schoolB['academic_year']->id)
            ->assertNotFound();

        // Reject out-of-school academic_year_id
        $this->actingAs($officer, 'sanctum')
            ->getJson('/api/assessments/reports/class-results?academic_year_id='.$schoolB['academic_year']->id)
            ->assertNotFound();

        // Reject out-of-school grade_level_id
        $this->actingAs($officer, 'sanctum')
            ->getJson('/api/assessments/reports/class-results?academic_year_id='.$schoolA['academic_year']->id.'&grade_level_id='.$schoolB['section']->schoolClass->grade_level_id)
            ->assertNotFound();

        // Reject out-of-school section_id
        $this->actingAs($officer, 'sanctum')
            ->getJson('/api/assessments/reports/class-results?academic_year_id='.$schoolA['academic_year']->id.'&section_id='.$schoolB['section']->id)
            ->assertNotFound();

        // Reject out-of-school term_id
        $this->actingAs($officer, 'sanctum')
            ->getJson('/api/assessments/reports/class-results?academic_year_id='.$schoolA['academic_year']->id.'&term_id='.$termB->id)
            ->assertNotFound();

        // Reject mismatched grade_level_id and section_id within the assigned school
        $this->actingAs($officer, 'sanctum')
            ->getJson('/api/assessments/reports/class-results?academic_year_id='.$schoolA['academic_year']->id.'&grade_level_id='.$gradeOtherInA->id.'&section_id='.$schoolA['section']->id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('section_id');
    }

    private function createPublishedMarkForEnrollment(
        int $schoolId,
        int $academicYearId,
        Section $section,
        int $subjectId,
        int $teacherId,
        int $teacherUserId,
        int $enrollmentId,
        float $marks,
    ): void {
        $assessment = Assessment::query()->create([
            'school_id' => $schoolId,
            'academic_year_id' => $academicYearId,
            'term_id' => null,
            'school_class_id' => $section->school_class_id,
            'section_id' => $section->id,
            'subject_id' => $subjectId,
            'teacher_id' => $teacherId,
            'created_by' => $teacherUserId,
            'title' => 'Published class result test',
            'type' => 'Test',
            'maximum_marks' => 20,
            'status' => 'closed',
        ]);
        $assessment->resultBatch()->create(['status' => 'published', 'revision' => 1]);
        AssessmentMark::query()->create([
            'assessment_id' => $assessment->id,
            'student_enrollment_id' => $enrollmentId,
            'entered_by' => $teacherUserId,
            'marks_obtained' => $marks,
        ]);
    }

    /** @param array<string, mixed> $scenario */
    private function createPublishedAssessmentMark(array $scenario, string $academicYearName): Term
    {
        $scenario['academic_year']->forceFill(['name' => $academicYearName])->save();
        $term = Term::query()->create([
            'academic_year_id' => $scenario['academic_year']->id,
            'name' => 'Term 1',
            'sequence' => 1,
            'starts_on' => '2025-09-01',
            'ends_on' => '2025-12-31',
            'status' => 'active',
        ]);
        $classSubject = $scenario['section']->classSubjects()->firstOrFail();
        $assessment = Assessment::query()->create([
            'school_id' => $scenario['school']->id,
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => $term->id,
            'school_class_id' => $scenario['section']->school_class_id,
            'section_id' => $scenario['section']->id,
            'subject_id' => $classSubject->subject_id,
            'teacher_id' => $scenario['teacher']->id,
            'created_by' => $scenario['teacher_user']->id,
            'title' => 'Regional report assessment',
            'type' => 'Test',
            'maximum_marks' => 20,
            'status' => 'closed',
        ]);
        $assessment->resultBatch()->create(['status' => 'published', 'revision' => 1]);
        AssessmentMark::query()->create([
            'assessment_id' => $assessment->id,
            'student_enrollment_id' => $scenario['enrollment']->id,
            'entered_by' => $scenario['teacher_user']->id,
            'marks_obtained' => 15,
        ]);

        return $term;
    }

    private function createRegionalOfficer(Region $region): User
    {
        $user = User::factory()->create();
        $this->assignRole($user, 'education_officer', 'Education Officer');
        $role = Role::query()->where('name', 'education_officer')->firstOrFail();
        $role->permissions()->syncWithoutDetaching(
            Permission::query()->where('name', 'reports.view_region')->pluck('id'),
        );
        EducationOfficer::query()->create([
            'user_id' => $user->id,
            'region_id' => $region->id,
            'school_id' => null,
            'access_level' => 'regional',
            'employee_number' => 'EO-'.fake()->unique()->numerify('######'),
        ]);

        return $user;
    }
}
