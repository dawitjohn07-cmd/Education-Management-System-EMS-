<?php

namespace Tests\Feature\Assessments;

use App\Models\Assessment;
use App\Models\AssessmentMark;
use App\Models\EducationOfficer;
use App\Models\Permission;
use App\Models\Region;
use App\Models\Role;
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
