<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\EducationOfficer;
use App\Models\Region;
use App\Models\RegionalReportingPeriod;
use App\Models\Role;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use Database\Seeders\EmsAccessControlSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\CreatesAttendanceScenario;
use Tests\TestCase;

class RegionalAttendanceReportTest extends TestCase
{
    use CreatesAttendanceScenario;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EmsAccessControlSeeder::class);
    }

    public function test_education_officer_gets_aggregate_approved_attendance_for_only_the_period_region(): void
    {
        $schoolA = $this->createAttendanceScenario();
        $schoolB = $this->createAttendanceScenario();
        $otherRegion = $this->createAttendanceScenario();
        $schoolB['school']->forceFill(['region_id' => $schoolA['school']->region_id])->save();
        $officer = $this->createOfficer($schoolA['school']->region);
        $period = RegionalReportingPeriod::query()->create([
            'region_id' => $schoolA['school']->region_id,
            'label' => 'Attendance period',
            'starts_on' => '2026-09-01',
            'ends_on' => '2026-12-31',
            'status' => 'active',
            'created_by' => $officer->id,
        ]);

        $approvedSession = $this->createSession($schoolA, '2026-10-02', 'approved');
        $this->createRecord($approvedSession, $schoolA['enrollment'], $officer, 'present');
        $lateStudent = Student::factory()->for($schoolA['school'])->create();
        $lateEnrollment = StudentEnrollment::factory()->for($lateStudent)
            ->for($schoolA['academic_year'])->for($schoolA['section']->schoolClass, 'schoolClass')
            ->for($schoolA['section'])->create();
        $this->createRecord($approvedSession, $lateEnrollment, $schoolA['teacher_user'], 'late');
        $this->createSession($schoolA, '2026-10-03', 'submitted');
        $this->createSession($schoolA, '2027-01-01', 'approved');
        $this->createSession($otherRegion, '2026-10-02', 'approved');

        $response = $this->actingAs($officer, 'sanctum')
            ->getJson('/api/regional-reporting/periods/'.$period->id.'/attendance-summary')
            ->assertOk()
            ->assertJsonPath('data.scope', 'region')
            ->assertJsonPath('data.totals.approved_session_count', 1)
            ->assertJsonPath('data.totals.attendance_record_count', 2)
            ->assertJsonPath('data.totals.records_by_status.present', 1)
            ->assertJsonPath('data.totals.records_by_status.late', 1)
            ->assertJsonPath('data.totals.records_by_status.absent', 0);

        $schools = collect($response->json('data.schools'))->keyBy('school_id');
        $this->assertCount(2, $schools);
        $this->assertSame(2, $schools[$schoolA['school']->id]['attendance_record_count']);
        $this->assertSame(0, $schools[$schoolB['school']->id]['approved_session_count']);
        $this->assertArrayNotHasKey($otherRegion['school']->id, $schools->all());
        $this->assertStringNotContainsString($schoolA['student']->registration_number, $response->getContent());

        $this->actingAs($officer, 'sanctum')
            ->getJson('/api/regional-reporting/periods/'.$period->id.'/attendance-summary?school_id='.$otherRegion['school']->id)
            ->assertNotFound();
    }

    public function test_education_officer_cannot_view_attendance_for_a_period_outside_their_region(): void
    {
        $school = $this->createAttendanceScenario();
        $foreignSchool = $this->createAttendanceScenario();
        $officer = $this->createOfficer($foreignSchool['school']->region);
        $period = RegionalReportingPeriod::query()->create([
            'region_id' => $school['school']->region_id,
            'label' => 'Foreign attendance period',
            'starts_on' => '2026-09-01',
            'ends_on' => '2026-12-31',
            'status' => 'active',
            'created_by' => $officer->id,
        ]);

        $this->actingAs($officer, 'sanctum')
            ->getJson('/api/regional-reporting/periods/'.$period->id.'/attendance-summary')
            ->assertForbidden();
    }

    /** @param array<string, mixed> $scenario */
    private function createSession(array $scenario, string $date, string $status): AttendanceSession
    {
        return AttendanceSession::query()->create([
            'school_id' => $scenario['school']->id,
            'academic_year_id' => $scenario['academic_year']->id,
            'section_id' => $scenario['section']->id,
            'recorded_by' => $scenario['teacher_user']->id,
            'attendance_date' => $date,
            'session_type' => 'daily',
            'period_number' => 0,
            'status' => $status,
            'submitted_at' => $status === 'submitted' ? now() : null,
        ]);
    }

    private function createRecord(
        AttendanceSession $session,
        StudentEnrollment $enrollment,
        User $recorder,
        string $status,
    ): void {
        AttendanceRecord::query()->create([
            'attendance_session_id' => $session->id,
            'student_enrollment_id' => $enrollment->id,
            'recorded_by' => $recorder->id,
            'status' => $status,
            'marked_at' => now(),
        ]);
    }

    private function createOfficer(Region $region): User
    {
        $user = User::factory()->create();
        $role = Role::query()->where('name', 'education_officer')->firstOrFail();
        $user->roles()->attach($role);
        EducationOfficer::query()->create([
            'user_id' => $user->id,
            'region_id' => $region->id,
            'access_level' => 'regional',
            'employee_number' => 'EO-'.fake()->unique()->numerify('######'),
        ]);

        return $user;
    }
}
