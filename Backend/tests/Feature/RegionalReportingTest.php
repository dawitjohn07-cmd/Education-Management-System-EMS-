<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\AssessmentMark;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassSubject;
use App\Models\EducationOfficer;
use App\Models\GradeLevel;
use App\Models\Region;
use App\Models\RegionalReportingAuditEvent;
use App\Models\RegionalReportingPeriod;
use App\Models\RegionalSubject;
use App\Models\SchoolClass;
use App\Models\SchoolTermReportingPeriod;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentMobilityRequest;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use Database\Seeders\EmsAccessControlSeeder;
use Database\Seeders\RegionalReportingAnalyticsQaSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\CreatesAttendanceScenario;
use Tests\TestCase;

class RegionalReportingTest extends TestCase
{
    use CreatesAttendanceScenario;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EmsAccessControlSeeder::class);
    }

    public function test_education_officer_can_manage_periods_only_in_authorized_region(): void
    {
        $scenario = $this->createAttendanceScenario();
        $officer = $this->createOfficer($scenario['school']->region);
        $other = $this->createAttendanceScenario();

        $response = $this->actingAs($officer, 'sanctum')->postJson('/api/regional-reporting/periods', [
            'region_id' => $scenario['school']->region_id,
            'label' => 'Semester A', 'starts_on' => '2026-09-01', 'ends_on' => '2026-12-31',
        ])->assertCreated();
        $periodId = (int) $response->json('data.id');
        $this->termFor($scenario);

        $this->actingAs($officer, 'sanctum')->postJson('/api/regional-reporting/periods', [
            'region_id' => $scenario['school']->region_id, 'label' => 'Invalid dates',
            'starts_on' => '2026-12-31', 'ends_on' => '2026-09-01',
        ])->assertUnprocessable()->assertJsonValidationErrors('ends_on');

        $this->assertDatabaseHas('regional_reporting_audit_events', [
            'actor_user_id' => $officer->id, 'action' => 'period.created',
            'region_id' => $scenario['school']->region_id,
        ]);
        $createdEvent = RegionalReportingAuditEvent::query()->where('action', 'period.created')->firstOrFail();
        $this->assertSame('Semester A', $createdEvent->new_values['label']);
        $this->assertNotNull($createdEvent->created_at);
        $this->actingAs($officer, 'sanctum')->putJson('/api/regional-reporting/periods/'.$periodId, [
            'label' => 'Semester A archived', 'starts_on' => '2026-09-01', 'ends_on' => '2026-12-31', 'status' => 'archived',
        ])->assertOk();
        $this->assertDatabaseHas('regional_reporting_audit_events', [
            'actor_user_id' => $officer->id, 'action' => 'period.archived', 'regional_reporting_period_id' => $periodId,
        ]);
        $archivedEvent = RegionalReportingAuditEvent::query()->where('action', 'period.archived')->firstOrFail();
        $this->assertSame('active', $archivedEvent->old_values['status']);
        $this->assertSame('archived', $archivedEvent->new_values['status']);
        $otherOfficer = $this->createOfficer($other['school']->region);
        $this->actingAs($otherOfficer, 'sanctum')->getJson('/api/regional-reporting/periods/'.$periodId.'/summary')->assertForbidden();
        $this->actingAs($officer, 'sanctum')->getJson('/api/regional-reporting/periods/'.$periodId.'/unmapped-terms')
            ->assertOk()->assertJsonPath('data.0.exclusion_reason', 'not included: period not mapped');
        $sameRegionSchool = $this->createAttendanceScenario();
        $sameRegionSchool['school']->forceFill(['region_id' => $scenario['school']->region_id])->save();
        $schoolOfficer = $this->createOfficer($scenario['school']->region);
        $schoolOfficer->educationOfficerProfile->forceFill([
            'access_level' => 'school', 'school_id' => $scenario['school']->id,
        ])->save();
        $this->actingAs($schoolOfficer, 'sanctum')->getJson('/api/regional-reporting/periods')->assertOk()
            ->assertJsonPath('data.can_manage', false);
        $this->actingAs($schoolOfficer, 'sanctum')->getJson('/api/regional-reporting/periods/'.$periodId.'/summary')
            ->assertOk()->assertJsonPath('data.enrollment.total', 1);
        $this->actingAs($schoolOfficer, 'sanctum')->getJson('/api/regional-reporting/periods/'.$periodId.'/summary?school_id='.$sameRegionSchool['school']->id)
            ->assertNotFound();
        $this->actingAs($schoolOfficer, 'sanctum')->postJson('/api/regional-reporting/periods', [
            'region_id' => $scenario['school']->region_id, 'label' => 'Not allowed',
            'starts_on' => '2027-01-01', 'ends_on' => '2027-06-30',
        ])->assertForbidden();
        $this->actingAs($officer, 'sanctum')->postJson('/api/regional-reporting/periods', [
            'region_id' => $other['school']->region_id,
            'label' => 'Outside', 'starts_on' => '2026-09-01', 'ends_on' => '2026-12-31',
        ])->assertForbidden();
        $this->assertSame(1, RegionalReportingAuditEvent::query()->where('action', 'period.created')->count());
        $this->assertSame('Semester A', $response->json('data.label'));
    }

    public function test_system_admin_and_record_officer_cannot_manage_regional_periods_or_mappings(): void
    {
        $scenario = $this->createAttendanceScenario();
        $officer = $this->createOfficer($scenario['school']->region);
        $period = $this->createPeriod($officer, (int) $scenario['school']->region_id);
        $systemAdmin = User::factory()->create();
        $this->assignRole($systemAdmin, 'system_admin', 'System Admin');
        $this->actingAs($systemAdmin, 'sanctum')->getJson('/api/regional-reporting/periods')->assertForbidden();
        $this->actingAs($systemAdmin, 'sanctum')->getJson('/api/regional-reporting/periods/'.$period->id.'/summary')->assertForbidden();

        $recordOfficer = User::factory()->create();
        $this->assignRole($recordOfficer, 'record_officer', 'Record Officer');
        $recordOfficer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);
        $this->actingAs($recordOfficer, 'sanctum')->getJson('/api/regional-reporting/periods')->assertForbidden();

        $term = $this->termFor($scenario);
        $otherRoles = [$scenario['teacher_user']];
        foreach (['student' => 'Student', 'parent' => 'Parent'] as $role => $label) {
            $user = User::factory()->create();
            $this->assignRole($user, $role, $label);
            $otherRoles[] = $user;
        }
        foreach ([$systemAdmin, $recordOfficer, ...$otherRoles] as $user) {
            $this->actingAs($user, 'sanctum')->putJson('/api/regional-reporting/schools/'.$scenario['school']->id.'/terms/'.$term->id, [
                'regional_reporting_period_id' => $period->id,
            ])->assertForbidden();
        }
    }

    public function test_regional_subject_catalog_and_school_mappings_enforce_roles_scope_and_audit(): void
    {
        $scenario = $this->createAttendanceScenario();
        $outside = $this->createAttendanceScenario();
        $officer = $this->createOfficer($scenario['school']->region);

        $created = $this->actingAs($officer, 'sanctum')->postJson('/api/regional-reporting/subjects', [
            'region_id' => $scenario['school']->region_id, 'name' => 'Regional Mathematics', 'code' => 'MATH-R',
        ])->assertCreated()->json('data');
        $regionalSubject = RegionalSubject::query()->findOrFail($created['regional_subject_id']);
        $this->actingAs($officer, 'sanctum')->postJson('/api/regional-reporting/subjects', [
            'region_id' => $outside['school']->region_id, 'name' => 'Outside subject', 'code' => 'OUT-1',
        ])->assertForbidden();

        $this->actingAs($officer, 'sanctum')->putJson('/api/regional-reporting/subjects/'.$regionalSubject->id, [
            'name' => 'Regional Mathematics Updated', 'code' => 'MATH-R2', 'status' => 'inactive',
        ])->assertOk();
        $this->assertDatabaseHas('regional_reporting_audit_events', [
            'actor_user_id' => $officer->id, 'region_id' => $scenario['school']->region_id,
            'action' => 'regional_subject.deactivated',
        ]);
        $catalogEvent = RegionalReportingAuditEvent::query()->where('action', 'regional_subject.deactivated')->firstOrFail();
        $this->assertSame('Regional Mathematics', $catalogEvent->old_values['name']);
        $this->assertSame('Regional Mathematics Updated', $catalogEvent->new_values['name']);
        $this->actingAs($officer, 'sanctum')->putJson('/api/regional-reporting/subjects/'.$regionalSubject->id, [
            'name' => $regionalSubject->name, 'code' => $regionalSubject->code, 'status' => 'active',
        ])->assertOk();
        $this->assertDatabaseHas('regional_reporting_audit_events', [
            'actor_user_id' => $officer->id, 'action' => 'regional_subject.activated', 'region_id' => $scenario['school']->region_id,
        ]);
        $activationEvent = RegionalReportingAuditEvent::query()->where('action', 'regional_subject.activated')->firstOrFail();
        $this->assertSame('inactive', $activationEvent->old_values['status']);
        $this->assertSame('active', $activationEvent->new_values['status']);

        $schoolOfficer = $this->createOfficer($scenario['school']->region);
        $schoolOfficer->educationOfficerProfile->forceFill(['access_level' => 'school', 'school_id' => $scenario['school']->id, 'region_id' => null])->save();
        $this->actingAs($schoolOfficer, 'sanctum')->postJson('/api/regional-reporting/subjects', [
            'region_id' => $scenario['school']->region_id, 'name' => 'School-scope allowed', 'code' => 'SCOPE-1',
        ])->assertCreated();
        $this->actingAs($schoolOfficer, 'sanctum')->postJson('/api/regional-reporting/subjects', [
            'region_id' => $outside['school']->region_id, 'name' => 'School-scope denied', 'code' => 'SCOPE-2',
        ])->assertForbidden();

        $director = $this->directorFor($scenario['school']);
        $localSubject = $scenario['section']->classSubjects()->with('subject')->firstOrFail()->subject;
        $activeCatalog = $this->createRegionalSubject($officer, $scenario['school']->region, 'Math Catalog', 'MATH-1');
        $this->actingAs($director, 'sanctum')->putJson('/api/regional-reporting/schools/'.$scenario['school']->id.'/subjects/'.$localSubject->id, [
            'regional_subject_id' => $activeCatalog->id,
        ])->assertOk();
        $mappingEvent = RegionalReportingAuditEvent::query()->where('action', 'school_subject.mapped')->firstOrFail();
        $this->assertSame($director->id, $mappingEvent->actor_user_id);
        $this->assertSame($localSubject->id, $mappingEvent->new_values['subject_id']);
        $this->assertSame($activeCatalog->id, $mappingEvent->new_values['regional_subject_id']);
        $this->assertSame($localSubject->name, $mappingEvent->new_values['subject_name']);
        $this->assertSame($activeCatalog->code, $mappingEvent->new_values['regional_subject_code']);

        $this->actingAs($director, 'sanctum')->putJson('/api/regional-reporting/schools/'.$outside['school']->id.'/subjects/'.$localSubject->id, [
            'regional_subject_id' => $activeCatalog->id,
        ])->assertNotFound();
        $outsideCatalog = $this->createRegionalSubject($this->createOfficer($outside['school']->region), $outside['school']->region,
            'Outside Mathematics', 'MATH-OUT');
        $this->actingAs($director, 'sanctum')->putJson('/api/regional-reporting/schools/'.$scenario['school']->id.'/subjects/'.$localSubject->id, [
            'regional_subject_id' => $outsideCatalog->id,
        ])->assertForbidden();

        $replacementCatalog = $this->createRegionalSubject($officer, $scenario['school']->region, 'Replacement Math', 'MATH-REPLACEMENT');
        $this->actingAs($director, 'sanctum')->putJson('/api/regional-reporting/schools/'.$scenario['school']->id.'/subjects/'.$localSubject->id, [
            'regional_subject_id' => $replacementCatalog->id,
        ])->assertOk();
        $remapEvent = RegionalReportingAuditEvent::query()->where('action', 'school_subject.remapped')->firstOrFail();
        $this->assertSame($activeCatalog->id, $remapEvent->old_values['regional_subject_id']);
        $this->assertSame($replacementCatalog->id, $remapEvent->new_values['regional_subject_id']);
        $this->assertSame($activeCatalog->code, $remapEvent->old_values['regional_subject_code']);
        $this->assertSame($replacementCatalog->code, $remapEvent->new_values['regional_subject_code']);
        $this->actingAs($director, 'sanctum')->deleteJson('/api/regional-reporting/schools/'.$scenario['school']->id.'/subjects/'.$localSubject->id)
            ->assertOk();
        $this->assertDatabaseMissing('school_subject_regional_subjects', ['subject_id' => $localSubject->id]);
        $unmapEvent = RegionalReportingAuditEvent::query()->where('action', 'school_subject.unmapped')->firstOrFail();
        $this->assertSame($replacementCatalog->id, $unmapEvent->old_values['regional_subject_id']);
        $this->assertNull($unmapEvent->new_values);

        $recordOfficer = User::factory()->create();
        $this->assignRole($recordOfficer, 'record_officer', 'Record Officer');
        $this->actingAs($recordOfficer, 'sanctum')->getJson('/api/regional-reporting/subjects')->assertForbidden();
        $this->actingAs($recordOfficer, 'sanctum')->getJson('/api/regional-reporting/schools/'.$scenario['school']->id.'/subject-mappings')->assertForbidden();
        foreach (['teacher' => 'Teacher', 'student' => 'Student', 'parent' => 'Parent'] as $role => $label) {
            $user = User::factory()->create();
            $this->assignRole($user, $role, $label);
            $this->actingAs($user, 'sanctum')->getJson('/api/regional-reporting/subjects')->assertForbidden();
            $this->actingAs($user, 'sanctum')->getJson('/api/regional-reporting/schools/'.$scenario['school']->id.'/subject-mappings')->assertForbidden();
        }
        $systemAdmin = User::factory()->create();
        $this->assignRole($systemAdmin, 'system_admin', 'System Admin');
        $periodId = $this->createPeriod($officer, (int) $scenario['school']->region_id)->id;
        $this->actingAs($systemAdmin, 'sanctum')->getJson('/api/regional-reporting/subjects')->assertForbidden();
        $this->actingAs($systemAdmin, 'sanctum')->getJson('/api/regional-reporting/periods/'.$periodId.'/summary')->assertForbidden();
    }

    public function test_regional_subject_mapping_combines_only_explicit_matches_and_reports_unmapped_subjects(): void
    {
        $first = $this->createAttendanceScenario();
        $second = $this->createAttendanceScenario();
        $third = $this->createAttendanceScenario();
        $second['school']->forceFill(['region_id' => $first['school']->region_id])->save();
        $third['school']->forceFill(['region_id' => $first['school']->region_id])->save();
        $officer = $this->createOfficer($first['school']->region);
        $director = $this->directorFor($first['school']);
        $director->schools()->attach($second['school'], ['position' => 'Director', 'status' => 'active']);
        $director->schools()->attach($third['school'], ['position' => 'Director', 'status' => 'active']);
        $period = $this->createPeriod($officer, (int) $first['school']->region_id);
        $firstTerm = $this->termFor($first);
        $secondTerm = $this->termFor($second);
        $thirdTerm = $this->termFor($third);
        $firstAssessment = $this->publishedAssessment($first, $firstTerm, 16);
        $secondAssessment = $this->publishedAssessment($second, $secondTerm, 12);
        $thirdAssessment = $this->publishedAssessment($third, $thirdTerm, 10);
        $firstLocal = Subject::query()->findOrFail($firstAssessment->subject_id);
        $secondLocal = Subject::query()->findOrFail($secondAssessment->subject_id);
        $secondLocal->update(['name' => $firstLocal->name, 'code' => $firstLocal->code]);
        $thirdLocal = Subject::query()->findOrFail($thirdAssessment->subject_id);
        $thirdLocal->update(['name' => $firstLocal->name, 'code' => $firstLocal->code]);
        $sharedSubject = $this->createRegionalSubject($officer, $first['school']->region, 'Shared Mathematics', 'SH-MATH');
        $this->mapSchoolSubject($director, $first['school'], $firstLocal, $sharedSubject);
        $this->mapSchoolSubject($director, $second['school'], $secondLocal, $sharedSubject);
        $unmappedLocal = $thirdLocal;
        $this->map($director, $first['school']->id, $firstTerm->id, $period->id);
        $this->map($director, $second['school']->id, $secondTerm->id, $period->id);
        $this->map($director, $third['school']->id, $thirdTerm->id, $period->id);
        $response = $this->actingAs($officer, 'sanctum')->getJson('/api/regional-reporting/periods/'.$period->id.'/summary')->assertOk();

        $this->assertCount(1, $response->json('data.regional_subjects'));
        $this->assertSame($sharedSubject->id, $response->json('data.regional_subjects.0.regional_subject_id'));
        $this->assertSame(2, $response->json('data.regional_subjects.0.student_count'));
        $this->assertEquals(70.0, $response->json('data.regional_subjects.0.average_percent'));
        $this->assertSame($firstLocal->id, $firstAssessment->fresh()->subject_id);
        $this->assertSame($secondLocal->id, $secondAssessment->fresh()->subject_id);
        $this->assertContains($unmappedLocal->id, collect($response->json('data.unmapped_subjects'))->pluck('subject_id')->all());
        $unmapped = collect($response->json('data.unmapped_subjects'))->firstWhere('subject_id', $unmappedLocal->id);
        $this->assertSame('not included: subject not mapped to regional subject', $unmapped['exclusion_reason']);

        $csv = $this->actingAs($officer, 'sanctum')->get('/api/regional-reporting/periods/'.$period->id.'/export')->assertOk()->streamedContent();
        $this->assertStringNotContainsString($first['student']->registration_number, $csv);
        $this->assertStringNotContainsString($second['student']->registration_number, $csv);
        $this->assertStringContainsString('Shared Mathematics', $csv);

        $this->actingAs($officer, 'sanctum')->putJson('/api/regional-reporting/subjects/'.$sharedSubject->id, [
            'name' => $sharedSubject->name, 'code' => $sharedSubject->code, 'status' => 'inactive',
        ])->assertOk();
        $inactiveReport = $this->actingAs($officer, 'sanctum')->getJson('/api/regional-reporting/periods/'.$period->id.'/summary')->assertOk();
        $this->assertSame([], $inactiveReport->json('data.regional_subjects'));
        $this->assertSame(2, collect($inactiveReport->json('data.unmapped_subjects'))->where('exclusion_reason', 'not included: regional subject inactive')->count());
    }

    public function test_director_maps_only_own_school_terms_to_periods_in_its_region(): void
    {
        $scenario = $this->createAttendanceScenario();
        $outside = $this->createAttendanceScenario();
        $director = $this->directorFor($scenario['school']);
        $officer = $this->createOfficer($scenario['school']->region);
        $period = $this->createPeriod($officer, (int) $scenario['school']->region_id);
        $term = $this->termFor($scenario);

        $this->actingAs($director, 'sanctum')->putJson('/api/regional-reporting/schools/'.$scenario['school']->id.'/terms/'.$term->id, [
            'regional_reporting_period_id' => $period->id,
        ])->assertOk();

        $this->assertDatabaseHas('school_term_reporting_periods', [
            'term_id' => $term->id, 'school_id' => $scenario['school']->id,
            'region_id' => $scenario['school']->region_id, 'regional_reporting_period_id' => $period->id,
        ]);
        $this->assertDatabaseHas('regional_reporting_audit_events', [
            'actor_user_id' => $director->id, 'action' => 'school_term.mapped', 'term_id' => $term->id,
        ]);
        $mappedEvent = RegionalReportingAuditEvent::query()->where('action', 'school_term.mapped')->firstOrFail();
        $this->assertNull($mappedEvent->old_values);
        $this->assertSame($period->id, $mappedEvent->new_values['regional_reporting_period_id']);
        $this->assertNotNull($mappedEvent->created_at);
        $this->actingAs($director, 'sanctum')->putJson('/api/regional-reporting/schools/'.$scenario['school']->id.'/terms/'.$term->id, [
            'regional_reporting_period_id' => $period->id,
        ])->assertOk();
        $this->assertSame(1, SchoolTermReportingPeriod::query()->where('term_id', $term->id)->count());
        $this->assertDatabaseHas('regional_reporting_audit_events', [
            'actor_user_id' => $director->id, 'action' => 'school_term.remapped', 'term_id' => $term->id,
        ]);
        $remappedEvent = RegionalReportingAuditEvent::query()->where('action', 'school_term.remapped')->firstOrFail();
        $this->assertSame($period->id, $remappedEvent->new_values['regional_reporting_period_id']);
        $this->assertNotNull($remappedEvent->created_at);
        $this->actingAs($director, 'sanctum')->putJson('/api/regional-reporting/schools/'.$outside['school']->id.'/terms/'.$this->termFor($outside)->id, [
            'regional_reporting_period_id' => $period->id,
        ])->assertNotFound();
        $this->actingAs($director, 'sanctum')->putJson('/api/regional-reporting/schools/'.$scenario['school']->id.'/terms/'.$term->id, [
            'regional_reporting_period_id' => $this->createPeriod($this->createOfficer($outside['school']->region), (int) $outside['school']->region_id)->id,
        ])->assertForbidden();
        $this->actingAs($director, 'sanctum')->deleteJson('/api/regional-reporting/schools/'.$scenario['school']->id.'/terms/'.$term->id)
            ->assertOk();
        $this->assertDatabaseMissing('school_term_reporting_periods', ['term_id' => $term->id]);
        $unmappedEvent = RegionalReportingAuditEvent::query()->where('action', 'school_term.unmapped')->firstOrFail();
        $this->assertSame($director->id, $unmappedEvent->actor_user_id);
        $this->assertSame($period->id, $unmappedEvent->old_values['regional_reporting_period_id']);
        $this->assertNull($unmappedEvent->new_values);
    }

    public function test_regional_average_weights_unique_students_and_csv_excludes_identifiers(): void
    {
        $first = $this->createAttendanceScenario();
        $second = $this->createAttendanceScenario();
        $second['school']->forceFill(['region_id' => $first['school']->region_id])->save();
        $officer = $this->createOfficer($first['school']->region);
        $director = $this->directorFor($first['school']);
        $director->schools()->attach($second['school'], ['position' => 'Director', 'status' => 'active']);
        $period = $this->createPeriod($officer, (int) $first['school']->region_id);
        $firstTerm = $this->termFor($first);
        $secondTerm = $this->termFor($second);
        Term::query()->create(['academic_year_id' => $second['academic_year']->id, 'name' => 'Not mapped', 'sequence' => 2,
            'starts_on' => '2026-09-01', 'ends_on' => '2026-12-31', 'status' => 'active']);
        $firstAssessment = $this->publishedAssessment($first, $firstTerm, 16);
        $secondAssessment = $this->publishedAssessment($second, $secondTerm, 12);
        $firstLocal = Subject::query()->findOrFail($firstAssessment->subject_id);
        $secondLocal = Subject::query()->findOrFail($secondAssessment->subject_id);
        $firstRegionalSubject = $this->createRegionalSubject($officer, $first['school']->region, 'Regional '.$firstLocal->name, 'R-'.$firstLocal->code);
        $secondRegionalSubject = $this->createRegionalSubject($officer, $first['school']->region, 'Regional '.$secondLocal->name, 'R-'.$secondLocal->code);
        $this->mapSchoolSubject($director, $first['school'], $firstLocal, $firstRegionalSubject);
        $this->mapSchoolSubject($director, $second['school'], $secondLocal, $secondRegionalSubject);
        $students = [$first['student'], $second['student']];

        foreach ([1, 2] as $index) {
            $student = Student::factory()->for($second['school'])->create();
            $students[] = $student;
            $enrollment = StudentEnrollment::query()->create([
                'student_id' => $student->id, 'academic_year_id' => $second['academic_year']->id,
                'school_class_id' => $second['section']->school_class_id, 'section_id' => $second['section']->id,
                'enrolled_on' => '2026-09-01', 'status' => 'active',
            ]);
            AssessmentMark::query()->create(['assessment_id' => $secondAssessment->id, 'student_enrollment_id' => $enrollment->id,
                'entered_by' => $second['teacher_user']->id, 'marks_obtained' => 12]);
        }

        $this->map($director, $first['school']->id, $firstTerm->id, $period->id);
        $this->map($director, $second['school']->id, $secondTerm->id, $period->id);
        $response = $this->actingAs($officer, 'sanctum')->getJson('/api/regional-reporting/periods/'.$period->id.'/summary')->assertOk();

        $regionalSubjects = collect($response->json('data.regional_subjects'))->keyBy('subject_name');
        $firstSubjectName = 'Regional '.$firstLocal->name;
        $secondSubjectName = 'Regional '.$secondLocal->name;
        $this->assertCount(2, $regionalSubjects);
        $this->assertSame(1, $regionalSubjects[$firstSubjectName]['student_count']);
        $this->assertEquals(80.0, $regionalSubjects[$firstSubjectName]['average_percent']);
        $this->assertSame(3, $regionalSubjects[$secondSubjectName]['student_count']);
        $this->assertEquals(60.0, $regionalSubjects[$secondSubjectName]['average_percent']);
        $this->assertSame(4, collect($response->json('data.regional_subjects'))->sum('student_count'));
        $this->assertSame(4, $response->json('data.enrollment.total'));
        $this->assertSame('not included: period not mapped', $response->json('data.unmapped_terms.0.exclusion_reason'));
        $csv = $this->actingAs($officer, 'sanctum')->get('/api/regional-reporting/periods/'.$period->id.'/export')->assertOk()->streamedContent();
        foreach ($students as $student) {
            $this->assertStringNotContainsString($student->registration_number, $csv);
            $this->assertStringNotContainsString($student->first_name, $csv);
        }
        $this->assertSame([
            'Scope',
            'School',
            'Subject',
            'Represented students with published marks',
            'Represented schools',
            'Average percentage',
        ], str_getcsv(strtok($csv, "\n")));
        $this->assertNotNull($firstAssessment->resultBatch);
    }

    public function test_regional_average_weights_each_eligible_student_for_the_same_subject(): void
    {
        $scenario = $this->createAttendanceScenario();
        $officer = $this->createOfficer($scenario['school']->region);
        $director = $this->directorFor($scenario['school']);
        $period = $this->createPeriod($officer, (int) $scenario['school']->region_id);
        $term = $this->termFor($scenario);
        $assessment = $this->publishedAssessment($scenario, $term, 16);
        $localSubject = Subject::query()->findOrFail($assessment->subject_id);
        $regionalSubject = $this->createRegionalSubject($officer, $scenario['school']->region, 'Regional '.$localSubject->name, 'R-'.$localSubject->code);
        $this->mapSchoolSubject($director, $scenario['school'], $localSubject, $regionalSubject);
        $this->publishedAssessment($scenario, $term, 16);
        $studentsWithPublishedMarks = [$scenario['student']];

        foreach ([1, 2, 3] as $index) {
            $student = Student::factory()->for($scenario['school'])->create();
            $studentsWithPublishedMarks[] = $student;
            $enrollment = StudentEnrollment::query()->create([
                'student_id' => $student->id, 'academic_year_id' => $scenario['academic_year']->id,
                'school_class_id' => $scenario['section']->school_class_id, 'section_id' => $scenario['section']->id,
                'enrolled_on' => '2026-09-01', 'status' => 'active',
            ]);
            AssessmentMark::query()->create([
                'assessment_id' => $assessment->id, 'student_enrollment_id' => $enrollment->id,
                'entered_by' => $scenario['teacher_user']->id, 'marks_obtained' => 12,
            ]);
        }

        $studentWithoutMarks = Student::factory()->for($scenario['school'])->create();
        $this->makeEnrollment($studentWithoutMarks, $scenario, '2026-09-01');
        $studentWithUnpublishedMark = Student::factory()->for($scenario['school'])->create();
        $unpublishedEnrollment = $this->makeEnrollment($studentWithUnpublishedMark, $scenario, '2026-09-01');
        $unpublishedAssessment = Assessment::query()->create([
            'school_id' => $scenario['school']->id, 'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => $term->id, 'school_class_id' => $scenario['section']->school_class_id,
            'section_id' => $scenario['section']->id,
            'subject_id' => $scenario['section']->classSubjects()->firstOrFail()->subject_id,
            'teacher_id' => $scenario['teacher']->id, 'created_by' => $scenario['teacher_user']->id,
            'title' => 'Unpublished assessment', 'type' => 'Test', 'maximum_marks' => 20, 'status' => 'closed',
        ]);
        $unpublishedAssessment->resultBatch()->create(['status' => 'approved', 'revision' => 1]);
        AssessmentMark::query()->create([
            'assessment_id' => $unpublishedAssessment->id, 'student_enrollment_id' => $unpublishedEnrollment->id,
            'entered_by' => $scenario['teacher_user']->id, 'marks_obtained' => 20,
        ]);

        $this->map($director, (int) $scenario['school']->id, (int) $term->id, (int) $period->id);
        $response = $this->actingAs($officer, 'sanctum')
            ->getJson('/api/regional-reporting/periods/'.$period->id.'/summary')
            ->assertOk();

        $subject = $response->json('data.regional_subjects.0');
        $this->assertSame(4, $subject['student_count']);
        $this->assertSame(1, $subject['represented_school_count']);
        $this->assertEquals(65.0, $subject['average_percent']);
        $this->assertSame(6, $response->json('data.enrollment.total'));
        $this->assertSame(1, $response->json('data.coverage.schools_with_published_results'));
        $this->assertCount(4, $studentsWithPublishedMarks);
    }

    public function test_period_end_enrollment_counts_known_transfers_and_flags_end_date_transfer(): void
    {
        $schoolA = $this->createAttendanceScenario();
        $schoolB = $this->createAttendanceScenario();
        $outside = $this->createAttendanceScenario();
        $schoolB['school']->forceFill(['region_id' => $schoolA['school']->region_id])->save();
        $officer = $this->createOfficer($schoolA['school']->region);
        $period = $this->createPeriod($officer, (int) $schoolA['school']->region_id);
        $director = $this->directorFor($schoolA['school']);
        $director->schools()->attach($schoolB['school'], ['position' => 'Director', 'status' => 'active']);
        $originalSchoolTerm = $this->termFor($schoolA);
        $historicalAssessment = $this->publishedAssessment($schoolA, $originalSchoolTerm, 16);
        $historicalLocalSubject = Subject::query()->findOrFail($historicalAssessment->subject_id);
        $historicalRegionalSubject = $this->createRegionalSubject($officer, $schoolA['school']->region,
            'Regional '.$historicalLocalSubject->name, 'R-'.$historicalLocalSubject->code);
        $this->mapSchoolSubject($director, $schoolA['school'], $historicalLocalSubject, $historicalRegionalSubject);
        $this->map($director, (int) $schoolA['school']->id, (int) $originalSchoolTerm->id, (int) $period->id);

        $movedBetweenRegionalSchools = $schoolA['student'];
        $regionalDestination = $this->makeEnrollment($movedBetweenRegionalSchools, $schoolB, '2026-12-31');
        $this->recordApprovedTransfer($movedBetweenRegionalSchools, $schoolA, $schoolB, $regionalDestination, '2026-12-31');

        $movedOut = $schoolB['student'];
        $outsideDestination = $this->makeEnrollment($movedOut, $outside, '2026-12-01');
        $this->recordApprovedTransfer($movedOut, $schoolB, $outside, $outsideDestination, '2026-12-01');

        $movedIn = Student::factory()->for($outside['school'])->create();
        $outsideSource = StudentEnrollment::query()->create(['student_id' => $movedIn->id, 'academic_year_id' => $outside['academic_year']->id,
            'school_class_id' => $outside['section']->school_class_id, 'section_id' => $outside['section']->id, 'enrolled_on' => '2026-01-01', 'status' => 'transferred']);
        $regionalIncoming = $this->makeEnrollment($movedIn, $schoolA, '2026-12-01');
        $this->recordApprovedTransfer($movedIn, $outside, $schoolA, $regionalIncoming, '2026-12-01', $outsideSource);

        $report = $this->actingAs($officer, 'sanctum')->getJson('/api/regional-reporting/periods/'.$period->id.'/summary')->assertOk();
        $this->assertSame(1, $report->json('data.enrollment.total'));
        $this->assertSame(1, $report->json('data.enrollment.unresolved_transfer_student_count'));
        $schoolCounts = collect($report->json('data.enrollment.schools'))->keyBy('school_id');
        $this->assertSame(1, $schoolCounts[$schoolA['school']->id]['student_count']);
        $this->assertArrayNotHasKey($schoolB['school']->id, $schoolCounts->all());
        $this->assertArrayNotHasKey($outside['school']->id, $schoolCounts->all());

        $historical = $this->actingAs($officer, 'sanctum')->getJson('/api/regional-reporting/periods/'.$period->id.'/schools/'.$schoolA['school']->id)->assertOk();
        $this->assertEquals(80.0, $historical->json('data.regional_subjects.0.average_percent'));
        $this->assertSame((int) $schoolA['school']->id, $historical->json('data.schools.0.school_id'));
    }

    public function test_period_end_snapshot_excludes_transfers_without_effective_dates(): void
    {
        $source = $this->createAttendanceScenario();
        $destination = $this->createAttendanceScenario();
        $destination['school']->forceFill(['region_id' => $source['school']->region_id])->save();
        $officer = $this->createOfficer($source['school']->region);
        $period = $this->createPeriod($officer, (int) $source['school']->region_id);
        $student = $source['student'];
        $targetEnrollment = $this->makeEnrollment($student, $destination, '2026-12-01');
        $source['enrollment']->forceFill(['status' => 'transferred'])->save();
        $student->forceFill(['school_id' => $destination['school']->id])->save();
        StudentMobilityRequest::query()->create([
            'student_id' => $student->id,
            'from_enrollment_id' => $source['enrollment']->id,
            'to_enrollment_id' => $targetEnrollment->id,
            'from_school_id' => $source['school']->id,
            'to_school_id' => $destination['school']->id,
            'to_academic_year_id' => $destination['academic_year']->id,
            'to_school_class_id' => $destination['section']->school_class_id,
            'to_section_id' => $destination['section']->id,
            'requested_by' => $source['teacher_user']->id,
            'reviewed_by' => $destination['teacher_user']->id,
            'type' => 'transfer',
            'status' => 'approved',
            'effective_on' => null,
            'reviewed_at' => now(),
        ]);

        $report = $this->actingAs($officer, 'sanctum')
            ->getJson('/api/regional-reporting/periods/'.$period->id.'/summary')
            ->assertOk();

        $this->assertSame(1, $report->json('data.enrollment.total'));
        $this->assertSame(1, $report->json('data.enrollment.unresolved_transfer_student_count'));
    }

    public function test_archived_regional_report_mappings_and_labels_are_immutable(): void
    {
        $scenario = $this->createAttendanceScenario();
        $officer = $this->createOfficer($scenario['school']->region);
        $director = $this->directorFor($scenario['school']);
        $period = $this->createPeriod($officer, (int) $scenario['school']->region_id);
        $replacementPeriod = $this->createPeriod($officer, (int) $scenario['school']->region_id);
        $term = $this->termFor($scenario);
        $assessment = $this->publishedAssessment($scenario, $term, 16);
        $localSubject = Subject::query()->findOrFail($assessment->subject_id);
        $regionalSubject = $this->createRegionalSubject($officer, $scenario['school']->region, 'Archived '.$localSubject->name, 'AR-'.$localSubject->code);
        $replacementSubject = $this->createRegionalSubject($officer, $scenario['school']->region, 'Replacement '.$localSubject->name, 'RP-'.$localSubject->code);
        $this->mapSchoolSubject($director, $scenario['school'], $localSubject, $regionalSubject);
        $this->map($director, (int) $scenario['school']->id, (int) $term->id, (int) $period->id);

        $this->actingAs($officer, 'sanctum')->putJson('/api/regional-reporting/periods/'.$period->id, [
            'label' => $period->label,
            'starts_on' => $period->starts_on->toDateString(),
            'ends_on' => $period->ends_on->toDateString(),
            'status' => 'archived',
        ])->assertOk();

        $this->actingAs($director, 'sanctum')->putJson('/api/regional-reporting/schools/'.$scenario['school']->id.'/terms/'.$term->id, [
            'regional_reporting_period_id' => $replacementPeriod->id,
        ])->assertConflict();
        $this->deleteJson('/api/regional-reporting/schools/'.$scenario['school']->id.'/terms/'.$term->id)->assertConflict();
        $this->putJson('/api/regional-reporting/schools/'.$scenario['school']->id.'/subjects/'.$localSubject->id, [
            'regional_subject_id' => $replacementSubject->id,
        ])->assertConflict();
        $this->deleteJson('/api/regional-reporting/schools/'.$scenario['school']->id.'/subjects/'.$localSubject->id)->assertConflict();
        $this->actingAs($officer, 'sanctum')->putJson('/api/regional-reporting/subjects/'.$regionalSubject->id, [
            'name' => 'Renamed archived subject',
            'code' => 'RENAMED',
            'status' => 'inactive',
        ])->assertConflict();
        $this->putJson('/api/regional-reporting/periods/'.$period->id, [
            'label' => 'Changed archived period',
            'starts_on' => $period->starts_on->toDateString(),
            'ends_on' => $period->ends_on->toDateString(),
            'status' => 'active',
        ])->assertConflict();

        $this->getJson('/api/regional-reporting/periods/'.$period->id.'/summary')
            ->assertOk()
            ->assertJsonPath('data.regional_subjects.0.subject_name', $regionalSubject->name)
            ->assertJsonPath('data.regional_subjects.0.average_percent', 80);
    }

    public function test_global_officer_report_is_limited_to_selected_period_region(): void
    {
        $periodRegion = $this->createAttendanceScenario();
        $otherRegion = $this->createAttendanceScenario();
        $officer = $this->createOfficer($periodRegion['school']->region);
        $officer->educationOfficerProfile->forceFill(['access_level' => 'global', 'region_id' => null])->save();
        $period = $this->createPeriod($officer, (int) $periodRegion['school']->region_id);
        $this->termFor($periodRegion);
        $this->termFor($otherRegion);

        $response = $this->actingAs($officer, 'sanctum')
            ->getJson('/api/regional-reporting/periods/'.$period->id.'/summary')
            ->assertOk();

        $this->assertSame(1, $response->json('data.enrollment.total'));
        $this->assertSame(
            [$periodRegion['school']->name],
            collect($response->json('data.unmapped_terms'))->pluck('school')->unique()->values()->all(),
        );
        $this->actingAs($officer, 'sanctum')
            ->getJson('/api/regional-reporting/periods/'.$period->id.'/summary?school_id='.$otherRegion['school']->id)
            ->assertNotFound();
        $this->actingAs($officer, 'sanctum')
            ->getJson('/api/regional-reporting/periods/'.$period->id.'/schools/'.$otherRegion['school']->id)
            ->assertForbidden();
    }

    public function test_regional_reporting_excludes_absent_assessments_from_earned_and_maximum_totals(): void
    {
        $scenario = $this->createAttendanceScenario();
        $officer = $this->createOfficer($scenario['school']->region);
        $director = $this->directorFor($scenario['school']);
        $period = $this->createPeriod($officer, (int) $scenario['school']->region_id);
        $term = $this->termFor($scenario);
        $this->map($director, (int) $scenario['school']->id, (int) $term->id, (int) $period->id);

        $localSubject = $scenario['section']->classSubjects()->with('subject')->firstOrFail()->subject;
        $regionalSubject = $this->createRegionalSubject($officer, $scenario['school']->region, 'Regional '.$localSubject->name, 'R-ABS-'.$localSubject->code);
        $this->mapSchoolSubject($director, $scenario['school'], $localSubject, $regionalSubject);

        // Student 1: 18/20 on first assessment, Absent (null) on second 80-mark assessment -> should be 18/20 = 90.00%, NOT 18/100 = 18.00%
        $scoredAssessment = $this->publishedAssessment($scenario, $term, 18);
        $absentAssessment = Assessment::query()->create([
            'school_id' => $scenario['school']->id,
            'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => $term->id,
            'school_class_id' => $scenario['section']->school_class_id,
            'section_id' => $scenario['section']->id,
            'subject_id' => $localSubject->id,
            'teacher_id' => $scenario['teacher']->id,
            'created_by' => $scenario['teacher_user']->id,
            'title' => 'Absent Assessment',
            'type' => 'Exam',
            'maximum_marks' => 80,
            'status' => 'closed',
        ]);
        $absentAssessment->resultBatch()->create(['status' => 'published', 'revision' => 1]);
        AssessmentMark::query()->create([
            'assessment_id' => $absentAssessment->id,
            'student_enrollment_id' => $scenario['enrollment']->id,
            'entered_by' => $scenario['teacher_user']->id,
            'marks_obtained' => null,
            'is_absent' => true,
        ]);

        // Student 2: Absent on scoredAssessment AND absent on absentAssessment -> completely excluded from student_count
        $absentOnlyStudent = Student::factory()->for($scenario['school'])->create();
        $absentOnlyEnrollment = $this->makeEnrollment($absentOnlyStudent, $scenario, '2026-09-02');
        AssessmentMark::query()->create([
            'assessment_id' => $scoredAssessment->id,
            'student_enrollment_id' => $absentOnlyEnrollment->id,
            'entered_by' => $scenario['teacher_user']->id,
            'marks_obtained' => null,
            'is_absent' => true,
        ]);
        AssessmentMark::query()->create([
            'assessment_id' => $absentAssessment->id,
            'student_enrollment_id' => $absentOnlyEnrollment->id,
            'entered_by' => $scenario['teacher_user']->id,
            'marks_obtained' => null,
            'is_absent' => true,
        ]);

        $response = $this->actingAs($officer, 'sanctum')
            ->getJson('/api/regional-reporting/periods/'.$period->id.'/summary')
            ->assertOk()
            ->assertJsonPath('data.regional_subjects.0.student_count', 1);

        $this->assertEquals(90.0, $response->json('data.regional_subjects.0.average_percent'));
        $this->assertEquals(90.0, $response->json('data.schools.0.subjects.0.average_percent'));

        $csv = $this->actingAs($officer, 'sanctum')
            ->get('/api/regional-reporting/periods/'.$period->id.'/export')
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('90.00', $csv);
    }

    public function test_director_can_view_aggregated_regional_reports_only_for_own_region_without_student_identifiers(): void
    {
        $schoolA = $this->createAttendanceScenario();
        $schoolB = $this->createAttendanceScenario();
        $outside = $this->createAttendanceScenario();
        $schoolB['school']->forceFill(['region_id' => $schoolA['school']->region_id])->save();

        $officerA = $this->createOfficer($schoolA['school']->region);
        $officerB = $this->createOfficer($outside['school']->region);
        $periodA = $this->createPeriod($officerA, (int) $schoolA['school']->region_id);
        $periodB = $this->createPeriod($officerB, (int) $outside['school']->region_id);

        $directorA = $this->directorFor($schoolA['school']);
        $directorB = $this->directorFor($schoolB['school']);
        $termA = $this->termFor($schoolA);
        $termB = $this->termFor($schoolB);

        $assessmentA = $this->publishedAssessment($schoolA, $termA, 16);
        $assessmentB = $this->publishedAssessment($schoolB, $termB, 12);
        $localA = Subject::query()->findOrFail($assessmentA->subject_id);
        $localB = Subject::query()->findOrFail($assessmentB->subject_id);
        $sharedSubject = $this->createRegionalSubject($officerA, $schoolA['school']->region, 'Region Math', 'REG-MATH');
        $this->mapSchoolSubject($directorA, $schoolA['school'], $localA, $sharedSubject);
        $this->mapSchoolSubject($directorB, $schoolB['school'], $localB, $sharedSubject);
        $this->map($directorA, (int) $schoolA['school']->id, (int) $termA->id, (int) $periodA->id);
        $this->map($directorB, (int) $schoolB['school']->id, (int) $termB->id, (int) $periodA->id);

        // Director sees ONLY their own region's reporting periods (read-only can_manage=false)
        $periodsResp = $this->actingAs($directorA, 'sanctum')
            ->getJson('/api/regional-reporting/periods')
            ->assertOk()
            ->assertJsonPath('data.can_manage', false)
            ->assertJsonCount(1, 'data.periods')
            ->assertJsonPath('data.periods.0.id', $periodA->id);
        $this->assertSame([(int) $schoolA['school']->region_id], $periodsResp->json('data.regions.*.id'));

        // Director sees aggregated non-PII results across authorized schools in their region
        $summaryResp = $this->actingAs($directorA, 'sanctum')
            ->getJson('/api/regional-reporting/periods/'.$periodA->id.'/summary')
            ->assertOk()
            ->assertJsonPath('data.regional_subjects.0.regional_subject_id', $sharedSubject->id)
            ->assertJsonPath('data.regional_subjects.0.student_count', 2)
            ->assertJsonPath('data.regional_subjects.0.represented_school_count', 2);
        $this->assertEquals(70.0, $summaryResp->json('data.regional_subjects.0.average_percent'));
        $this->assertStringNotContainsString($schoolA['student']->registration_number, $summaryResp->getContent());
        $this->assertStringNotContainsString($schoolB['student']->registration_number, $summaryResp->getContent());

        $this->actingAs($directorA, 'sanctum')
            ->getJson('/api/regional-reporting/periods/'.$periodA->id.'/attendance-summary')
            ->assertOk()
            ->assertJsonPath('data.scope', 'region');

        $this->actingAs($directorA, 'sanctum')
            ->getJson('/api/regional-reporting/periods/'.$periodA->id.'/schools/'.$schoolB['school']->id)
            ->assertOk()
            ->assertJsonPath('data.schools.0.school_id', $schoolB['school']->id);

        $csv = $this->actingAs($directorA, 'sanctum')
            ->get('/api/regional-reporting/periods/'.$periodA->id.'/export')
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('Region Math', $csv);
        $this->assertStringNotContainsString($schoolA['student']->registration_number, $csv);
        $this->assertStringNotContainsString($schoolB['student']->registration_number, $csv);

        // Director CANNOT view another region's period/school, create/edit periods or catalog, or map unassigned schools
        $this->actingAs($directorA, 'sanctum')->getJson('/api/regional-reporting/periods/'.$periodB->id.'/summary')->assertForbidden();
        $this->actingAs($directorA, 'sanctum')->getJson('/api/regional-reporting/periods/'.$periodB->id.'/attendance-summary')->assertForbidden();
        $this->actingAs($directorA, 'sanctum')->get('/api/regional-reporting/periods/'.$periodB->id.'/export')->assertForbidden();
        $this->actingAs($directorA, 'sanctum')->getJson('/api/regional-reporting/periods/'.$periodA->id.'/summary?school_id='.$outside['school']->id)->assertNotFound();
        $this->actingAs($directorA, 'sanctum')->getJson('/api/regional-reporting/periods/'.$periodA->id.'/schools/'.$outside['school']->id)->assertForbidden();
        $this->actingAs($directorA, 'sanctum')->postJson('/api/regional-reporting/periods', [
            'region_id' => $schoolA['school']->region_id, 'label' => 'Blocked', 'starts_on' => '2026-09-01', 'ends_on' => '2026-12-31',
        ])->assertForbidden();
        $this->actingAs($directorA, 'sanctum')->getJson('/api/regional-reporting/subjects')->assertForbidden();
        $this->actingAs($directorA, 'sanctum')->putJson('/api/regional-reporting/schools/'.$schoolB['school']->id.'/terms/'.$termB->id, [
            'regional_reporting_period_id' => $periodA->id,
        ])->assertNotFound();

        // Inactive school assignment revokes regional report access
        $directorA->schools()->updateExistingPivot($schoolA['school']->id, ['status' => 'inactive']);
        $this->actingAs($directorA->fresh(), 'sanctum')->getJson('/api/regional-reporting/periods')->assertForbidden();
        $this->actingAs($directorA->fresh(), 'sanctum')->getJson('/api/regional-reporting/periods/'.$periodA->id.'/summary')->assertForbidden();
    }

    public function test_education_officer_access_level_metadata_filtering_and_exports_enforce_scope(): void
    {
        $schoolA = $this->createAttendanceScenario();
        $schoolB = $this->createAttendanceScenario();
        $outside = $this->createAttendanceScenario();
        $schoolB['school']->forceFill(['region_id' => $schoolA['school']->region_id])->save();

        $regionalEo = $this->createOfficer($schoolA['school']->region);
        $globalEo = $this->createOfficer($schoolA['school']->region);
        $globalEo->educationOfficerProfile->forceFill(['access_level' => 'global', 'region_id' => null])->save();
        $schoolEo = $this->createOfficer($schoolA['school']->region);
        $schoolEo->educationOfficerProfile->forceFill([
            'access_level' => 'school',
            'region_id' => $schoolA['school']->region_id,
            'school_id' => $schoolA['school']->id,
        ])->save();

        $directorA = $this->directorFor($schoolA['school']);
        $directorB = $this->directorFor($schoolB['school']);
        $periodA = $this->createPeriod($regionalEo, (int) $schoolA['school']->region_id);
        $periodB = $this->createPeriod($globalEo, (int) $outside['school']->region_id);
        $termA = $this->termFor($schoolA);
        $termB = $this->termFor($schoolB);
        $assessmentA = $this->publishedAssessment($schoolA, $termA, 18);
        $assessmentB = $this->publishedAssessment($schoolB, $termB, 10);
        $shared = $this->createRegionalSubject($regionalEo, $schoolA['school']->region, 'Physics', 'PHY-R');
        $this->mapSchoolSubject($directorA, $schoolA['school'], Subject::query()->findOrFail($assessmentA->subject_id), $shared);
        $this->mapSchoolSubject($directorB, $schoolB['school'], Subject::query()->findOrFail($assessmentB->subject_id), $shared);
        $this->map($directorA, (int) $schoolA['school']->id, (int) $termA->id, (int) $periodA->id);
        $this->map($directorB, (int) $schoolB['school']->id, (int) $termB->id, (int) $periodA->id);

        // /api/auth/me exposes exact Education Officer access_level scope
        $this->actingAs($regionalEo, 'sanctum')->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.education_officer_scope.access_level', 'regional')
            ->assertJsonPath('data.education_officer_scope.region_id', $schoolA['school']->region_id);

        $this->actingAs($schoolEo, 'sanctum')->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.education_officer_scope.access_level', 'school')
            ->assertJsonPath('data.education_officer_scope.school_id', $schoolA['school']->id);

        // Regional officer gets periods + regional schools (2), filters summary & CSV cleanly by school_id, denied outside region
        $regionalPeriods = $this->actingAs($regionalEo, 'sanctum')->getJson('/api/regional-reporting/periods')
            ->assertOk()
            ->assertJsonPath('data.access_level', 'regional')
            ->assertJsonCount(2, 'data.schools');
        $this->assertSame([$periodA->id], $regionalPeriods->json('data.periods.*.id'));

        $filteredSummary = $this->actingAs($regionalEo, 'sanctum')
            ->getJson("/api/regional-reporting/periods/{$periodA->id}/summary?school_id={$schoolA['school']->id}")
            ->assertOk()
            ->assertJsonPath('data.regional_subjects.0.represented_school_count', 1);
        $this->assertEquals(90.0, $filteredSummary->json('data.regional_subjects.0.average_percent'));

        $filteredCsv = $this->actingAs($regionalEo, 'sanctum')
            ->get("/api/regional-reporting/periods/{$periodA->id}/export?school_id={$schoolA['school']->id}")
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString($schoolA['school']->name, $filteredCsv);
        $this->assertStringNotContainsString($schoolB['school']->name, $filteredCsv);

        // School-level officer sees only assigned school in /periods, blocked from another school even in the same region
        $this->actingAs($schoolEo, 'sanctum')->getJson('/api/regional-reporting/periods')
            ->assertOk()
            ->assertJsonPath('data.access_level', 'school')
            ->assertJsonCount(1, 'data.schools')
            ->assertJsonPath('data.schools.0.id', $schoolA['school']->id);
        $this->actingAs($schoolEo, 'sanctum')->getJson("/api/regional-reporting/periods/{$periodA->id}/summary?school_id={$schoolB['school']->id}")->assertNotFound();

        // Global officer sees periods & schools across both regions
        $this->actingAs($globalEo, 'sanctum')->getJson('/api/regional-reporting/periods')
            ->assertOk()
            ->assertJsonPath('data.access_level', 'global')
            ->assertJsonCount(2, 'data.periods')
            ->assertJsonCount(3, 'data.schools');
        $this->assertNotNull($periodB->id);
    }

    public function test_regional_reporting_filters_trends_grade_enrollment_and_report_type_exports_enforce_scope(): void
    {
        $schoolA = $this->createAttendanceScenario();
        $schoolB = $this->createAttendanceScenario();
        $outside = $this->createAttendanceScenario();
        $schoolB['school']->forceFill(['region_id' => $schoolA['school']->region_id])->save();

        $officer = $this->createOfficer($schoolA['school']->region);
        $directorA = $this->directorFor($schoolA['school']);
        $directorB = $this->directorFor($schoolB['school']);

        $period1 = RegionalReportingPeriod::query()->create([
            'region_id' => $schoolA['school']->region_id,
            'label' => 'Period 1 (Fall)',
            'starts_on' => '2026-09-01',
            'ends_on' => '2026-12-31',
            'status' => 'active',
            'created_by' => $officer->id,
        ]);
        $period2 = RegionalReportingPeriod::query()->create([
            'region_id' => $schoolA['school']->region_id,
            'label' => 'Period 2 (Spring)',
            'starts_on' => '2027-01-01',
            'ends_on' => '2027-04-30',
            'status' => 'active',
            'created_by' => $officer->id,
        ]);

        // Grade 8 setup in School A (alongside default Grade 7)
        $grade8 = GradeLevel::factory()->for($schoolA['school'])->create(['name' => 'Grade 8', 'sequence' => 8]);
        $class8 = SchoolClass::factory()->for($grade8, 'gradeLevel')->for($schoolA['academic_year'], 'academicYear')->create(['name' => 'Class 8']);
        $section8 = Section::factory()->for($class8, 'schoolClass')->create(['name' => 'A']);
        $localMathA = Subject::query()->findOrFail($schoolA['section']->classSubjects()->firstOrFail()->subject_id);
        $localSciA = Subject::factory()->for($schoolA['school'])->create(['name' => 'Local Science', 'code' => 'L-SCI']);
        ClassSubject::factory()->for($section8)->for($localSciA)->create();
        $student8 = Student::factory()->for($schoolA['school'])->create();
        $enroll8 = StudentEnrollment::query()->create([
            'student_id' => $student8->id,
            'academic_year_id' => $schoolA['academic_year']->id,
            'school_class_id' => $class8->id,
            'section_id' => $section8->id,
            'enrolled_on' => '2026-09-05',
            'status' => 'active',
        ]);

        $term1A = $this->termFor($schoolA);
        $term2A = Term::query()->create([
            'academic_year_id' => $schoolA['academic_year']->id,
            'name' => 'Term 2',
            'sequence' => 2,
            'starts_on' => '2027-01-05',
            'ends_on' => '2027-04-20',
            'status' => 'active',
        ]);
        $term1B = $this->termFor($schoolB);

        $mathReg = $this->createRegionalSubject($officer, $schoolA['school']->region, 'Regional Math', 'R-MATH');
        $sciReg = $this->createRegionalSubject($officer, $schoolA['school']->region, 'Regional Science', 'R-SCI');
        $this->mapSchoolSubject($directorA, $schoolA['school'], $localMathA, $mathReg);
        $this->mapSchoolSubject($directorA, $schoolA['school'], $localSciA, $sciReg);
        $localB = Subject::query()->findOrFail($schoolB['section']->classSubjects()->firstOrFail()->subject_id);
        $this->mapSchoolSubject($directorB, $schoolB['school'], $localB, $mathReg);

        $this->map($directorA, $schoolA['school']->id, $term1A->id, $period1->id);
        $this->map($directorA, $schoolA['school']->id, $term2A->id, $period2->id);
        $this->map($directorB, $schoolB['school']->id, $term1B->id, $period1->id);

        // Period 1 published assessments: Grade 7 Math (16/20=80% at A, 12/20=60% at B) & Grade 8 Sci (18/20=90% at A)
        $this->publishedAssessment($schoolA, $term1A, 16);
        $this->publishedAssessment($schoolB, $term1B, 12);
        $sciAssess1 = Assessment::query()->create([
            'school_id' => $schoolA['school']->id,
            'academic_year_id' => $schoolA['academic_year']->id,
            'term_id' => $term1A->id,
            'school_class_id' => $class8->id,
            'section_id' => $section8->id,
            'subject_id' => $localSciA->id,
            'teacher_id' => $schoolA['teacher']->id,
            'created_by' => $schoolA['teacher_user']->id,
            'title' => 'Sci P1',
            'type' => 'Test',
            'maximum_marks' => 20,
            'status' => 'closed',
        ]);
        $sciAssess1->resultBatch()->create(['status' => 'published', 'revision' => 1]);
        AssessmentMark::query()->create([
            'assessment_id' => $sciAssess1->id,
            'student_enrollment_id' => $enroll8->id,
            'entered_by' => $schoolA['teacher_user']->id,
            'marks_obtained' => 18,
        ]);

        // Period 2 published assessment: Grade 7 Math (19/20=95% at A)
        $this->publishedAssessment($schoolA, $term2A, 19);

        // Approved attendance sessions in Period 1 & Period 2
        $attSession1 = AttendanceSession::query()->create([
            'school_id' => $schoolA['school']->id,
            'academic_year_id' => $schoolA['academic_year']->id,
            'section_id' => $schoolA['section']->id,
            'recorded_by' => $schoolA['teacher_user']->id,
            'attendance_date' => '2026-10-05',
            'session_type' => 'daily',
            'period_number' => 0,
            'status' => 'approved',
        ]);
        AttendanceRecord::query()->create([
            'attendance_session_id' => $attSession1->id,
            'student_enrollment_id' => $schoolA['enrollment']->id,
            'recorded_by' => $schoolA['teacher_user']->id,
            'status' => 'present',
            'marked_at' => now(),
        ]);

        // 1. Summary with grade filter + filter_options check
        $grade8Summary = $this->actingAs($officer, 'sanctum')
            ->getJson("/api/regional-reporting/periods/{$period1->id}/summary?grade=Grade+8")
            ->assertOk()
            ->assertJsonPath('data.enrollment.total', 1)
            ->assertJsonPath('data.enrollment.by_grade.0.grade_name', 'Grade 8')
            ->assertJsonCount(1, 'data.regional_subjects')
            ->assertJsonPath('data.regional_subjects.0.regional_subject_id', $sciReg->id);
        $this->assertEquals(90.0, $grade8Summary->json('data.regional_subjects.0.average_percent'));
        $this->assertNotEmpty($grade8Summary->json('data.filter_options.grades'));
        $this->assertNotEmpty($grade8Summary->json('data.filter_options.terms'));
        $this->assertNotEmpty($grade8Summary->json('data.school_comparison'));

        // 2. Subject & mapped term filters
        $this->actingAs($officer, 'sanctum')
            ->getJson("/api/regional-reporting/periods/{$period1->id}/summary?regional_subject_id={$mathReg->id}&term_id={$term1A->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.regional_subjects')
            ->assertJsonPath('data.regional_subjects.0.student_count', 1)
            ->assertJsonPath('data.regional_subjects.0.average_percent', 80);

        // 3. Multi-period trends endpoint respects scope & filters
        $trendsResp = $this->actingAs($officer, 'sanctum')
            ->getJson("/api/regional-reporting/trends?region_id={$schoolA['school']->region_id}&grade=Grade+7&regional_subject_id={$mathReg->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data.periods')
            ->assertJsonPath('data.periods.0.period.id', $period1->id)
            ->assertJsonPath('data.periods.0.enrollment_total', 2)
            ->assertJsonPath('data.periods.0.academic_average_percent', 70)
            ->assertJsonPath('data.periods.1.period.id', $period2->id)
            ->assertJsonPath('data.periods.1.academic_average_percent', 95);
        $this->assertSame(100, $trendsResp->json('data.periods.0.present_share_percent'));

        // 4. Out-of-scope / nonexistent filter values uniformly 404 without leaking existence
        $this->actingAs($officer, 'sanctum')->getJson("/api/regional-reporting/periods/{$period1->id}/summary?school_id={$outside['school']->id}")->assertNotFound();
        $this->actingAs($officer, 'sanctum')->getJson("/api/regional-reporting/periods/{$period1->id}/summary?school_id=999999")->assertNotFound();
        $this->actingAs($officer, 'sanctum')->getJson("/api/regional-reporting/periods/{$period1->id}/summary?academic_year_id={$outside['academic_year']->id}")->assertNotFound();
        $this->actingAs($officer, 'sanctum')->getJson("/api/regional-reporting/trends?school_id={$outside['school']->id}")->assertNotFound();
        $this->actingAs($officer, 'sanctum')->get("/api/regional-reporting/periods/{$period1->id}/export?school_id={$outside['school']->id}")->assertNotFound();

        // 5. Typed aggregate exports include scope, filters, generation date, and zero PII
        foreach (['overview', 'enrollment', 'academic', 'attendance'] as $exportType) {
            $csv = $this->actingAs($officer, 'sanctum')
                ->get("/api/regional-reporting/periods/{$period1->id}/export?report_type={$exportType}&school_id={$schoolA['school']->id}&grade=Grade+8")
                ->assertOk()
                ->streamedContent();
            $this->assertStringContainsString('Access scope', $csv);
            $this->assertStringContainsString('Generated at', $csv);
            $this->assertStringContainsString($schoolA['school']->name, $csv);
            $this->assertStringNotContainsString($schoolA['student']->registration_number, $csv);
            $this->assertStringNotContainsString($student8->registration_number, $csv);
            $this->assertStringNotContainsString($student8->first_name, $csv);
        }
    }

    public function test_regional_reporting_analytics_qa_seeder_is_idempotent_and_populates_real_analytics(): void
    {
        $schoolA = $this->createAttendanceScenario();
        $schoolB = $this->createAttendanceScenario();
        $schoolB['school']->forceFill(['region_id' => $schoolA['school']->region_id])->save();
        $officer = $this->createOfficer($schoolA['school']->region);
        $termA = $this->termFor($schoolA);
        $termB = $this->termFor($schoolB);
        $this->publishedAssessment($schoolA, $termA, 16);

        $seeder = new RegionalReportingAnalyticsQaSeeder;
        $seeder->run();

        $periodCount = RegionalReportingPeriod::query()->where('region_id', $schoolA['school']->region_id)->count();
        $subjectCount = RegionalSubject::query()->where('region_id', $schoolA['school']->region_id)->count();
        $termMapCount = SchoolTermReportingPeriod::query()->where('region_id', $schoolA['school']->region_id)->count();
        $this->assertGreaterThanOrEqual(1, $periodCount);
        $this->assertGreaterThanOrEqual(2, $subjectCount);
        $this->assertSame(2, $termMapCount);

        // Second run must be 100% non-destructive and duplicate-free
        $seeder->run();
        $this->assertSame($periodCount, RegionalReportingPeriod::query()->where('region_id', $schoolA['school']->region_id)->count());
        $this->assertSame($subjectCount, RegionalSubject::query()->where('region_id', $schoolA['school']->region_id)->count());
        $this->assertSame($termMapCount, SchoolTermReportingPeriod::query()->where('region_id', $schoolA['school']->region_id)->count());

        $periodId = (int) $this->actingAs($officer, 'sanctum')
            ->getJson('/api/regional-reporting/periods')
            ->assertOk()
            ->json('data.periods.0.id');

        $this->actingAs($officer, 'sanctum')
            ->getJson("/api/regional-reporting/periods/{$periodId}/summary")
            ->assertOk()
            ->assertJsonPath('data.enrollment.total', 2)
            ->assertJsonPath('data.coverage.schools_with_published_results', 2);

        $attResp = $this->actingAs($officer, 'sanctum')
            ->getJson("/api/regional-reporting/periods/{$periodId}/attendance-summary")
            ->assertOk();
        $this->assertGreaterThanOrEqual(1, $attResp->json('data.totals.approved_session_count'));
        $this->assertGreaterThanOrEqual(1, $attResp->json('data.totals.attendance_record_count'));
        $this->assertNotEmpty($attResp->json('data.by_grade'));

        $this->assertNotNull($termB->id);
    }

    /** @param array<string, mixed> $scenario */
    private function termFor(array $scenario): Term
    {
        return Term::query()->create(['academic_year_id' => $scenario['academic_year']->id, 'name' => 'Common name', 'sequence' => 1,
            'starts_on' => '2026-09-01', 'ends_on' => '2026-12-31', 'status' => 'active']);
    }

    /** @param array<string, mixed> $scenario */
    private function publishedAssessment(array $scenario, Term $term, int $mark): Assessment
    {
        $assessment = Assessment::query()->create(['school_id' => $scenario['school']->id, 'academic_year_id' => $scenario['academic_year']->id,
            'term_id' => $term->id, 'school_class_id' => $scenario['section']->school_class_id, 'section_id' => $scenario['section']->id,
            'subject_id' => $scenario['section']->classSubjects()->firstOrFail()->subject_id, 'teacher_id' => $scenario['teacher']->id,
            'created_by' => $scenario['teacher_user']->id, 'title' => 'Assessment', 'type' => 'Test', 'maximum_marks' => 20, 'status' => 'closed']);
        $assessment->resultBatch()->create(['status' => 'published', 'revision' => 1]);
        AssessmentMark::query()->create(['assessment_id' => $assessment->id, 'student_enrollment_id' => $scenario['enrollment']->id,
            'entered_by' => $scenario['teacher_user']->id, 'marks_obtained' => $mark]);

        return $assessment;
    }

    private function createOfficer(Region $region): User
    {
        $user = User::factory()->create();
        $this->assignRole($user, 'education_officer', 'Education Officer');
        EducationOfficer::query()->create(['user_id' => $user->id, 'region_id' => $region->id, 'access_level' => 'regional',
            'employee_number' => 'EO-'.fake()->unique()->numerify('######')]);

        return $user;
    }

    private function directorFor($school): User
    {
        $user = User::factory()->create();
        $this->assignRole($user, 'director', 'Director');
        $user->schools()->attach($school, ['position' => 'Director', 'status' => 'active']);

        return $user;
    }

    private function createRegionalSubject(User $officer, Region $region, string $name, string $code): RegionalSubject
    {
        $response = $this->actingAs($officer, 'sanctum')->postJson('/api/regional-reporting/subjects', [
            'region_id' => $region->id, 'name' => $name, 'code' => $code,
        ])->assertCreated();

        return RegionalSubject::query()->findOrFail($response->json('data.regional_subject_id'));
    }

    private function mapSchoolSubject(User $director, $school, Subject $subject, RegionalSubject $regionalSubject): void
    {
        $this->actingAs($director, 'sanctum')->putJson('/api/regional-reporting/schools/'.$school->id.'/subjects/'.$subject->id, [
            'regional_subject_id' => $regionalSubject->id,
        ])->assertOk();
    }

    private function createPeriod(User $officer, int $regionId): RegionalReportingPeriod
    {
        $response = $this->actingAs($officer, 'sanctum')->postJson('/api/regional-reporting/periods', [
            'region_id' => $regionId, 'label' => 'Period '.fake()->unique()->numerify('####'),
            'starts_on' => '2026-09-01', 'ends_on' => '2026-12-31',
        ])->assertCreated();

        return RegionalReportingPeriod::query()->findOrFail($response->json('data.id'));
    }

    private function map(User $director, int $schoolId, int $termId, int $periodId): void
    {
        $this->actingAs($director, 'sanctum')->putJson('/api/regional-reporting/schools/'.$schoolId.'/terms/'.$termId, [
            'regional_reporting_period_id' => $periodId,
        ])->assertOk();
    }

    /** @param array<string, mixed> $destination */
    private function makeEnrollment(Student $student, array $destination, string $date): StudentEnrollment
    {
        return StudentEnrollment::query()->create(['student_id' => $student->id, 'academic_year_id' => $destination['academic_year']->id,
            'school_class_id' => $destination['section']->school_class_id, 'section_id' => $destination['section']->id,
            'enrolled_on' => $date, 'status' => 'active']);
    }

    /** @param array<string, mixed> $source @param array<string, mixed> $destination */
    private function recordApprovedTransfer(Student $student, array $source, array $destination, StudentEnrollment $target, string $effectiveOn, ?StudentEnrollment $sourceEnrollment = null): void
    {
        $from = $sourceEnrollment ?? $source['enrollment'];
        $from->forceFill(['status' => 'transferred'])->save();
        $student->forceFill(['school_id' => $destination['school']->id])->save();
        StudentMobilityRequest::query()->create(['student_id' => $student->id, 'from_enrollment_id' => $from->id, 'to_enrollment_id' => $target->id,
            'from_school_id' => $source['school']->id, 'to_school_id' => $destination['school']->id,
            'to_academic_year_id' => $destination['academic_year']->id, 'to_school_class_id' => $destination['section']->school_class_id,
            'to_section_id' => $destination['section']->id, 'requested_by' => $source['teacher_user']->id,
            'reviewed_by' => $destination['teacher_user']->id, 'type' => 'transfer', 'status' => 'approved', 'effective_on' => $effectiveOn,
            'reason' => 'Regional reporting test', 'reviewed_at' => now()]);
    }
}
