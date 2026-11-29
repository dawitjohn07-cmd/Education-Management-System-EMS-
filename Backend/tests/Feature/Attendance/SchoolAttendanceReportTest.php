<?php

namespace Tests\Feature\Attendance;

use App\Models\AttendanceSession;
use App\Models\Permission;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use Database\Seeders\EmsAccessControlSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\CreatesAttendanceScenario;
use Tests\TestCase;

class SchoolAttendanceReportTest extends TestCase
{
    use CreatesAttendanceScenario;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EmsAccessControlSeeder::class);
    }

    public function test_director_receives_aggregate_approved_attendance_for_their_school(): void
    {
        $scenario = $this->createAttendanceScenario();
        $session = $this->createApprovedSession($scenario);
        $director = $this->createSchoolDirector($scenario['school'], $session);

        $response = $this->actingAs($director, 'sanctum')->getJson($this->reportUrl($scenario['school']->id));

        $response->assertOk()
            ->assertJsonPath('data.totals.approved_session_count', 1)
            ->assertJsonPath('data.totals.attendance_record_count', 1)
            ->assertJsonPath('data.totals.present', 1)
            ->assertJsonPath('data.current_enrollment.student_count', 1)
            ->assertJsonPath('data.current_enrollment.sections.0.student_count', 1)
            ->assertJsonPath('data.sections.0.records_by_status.present', 1);
        $response->assertJsonMissingPath('data.sections.0.student_id');
        $this->assertStringNotContainsString($scenario['student']->registration_number, $response->getContent());
        $this->assertStringNotContainsString($scenario['student']->first_name, $response->getContent());
    }

    public function test_director_cannot_read_another_school_attendance_report(): void
    {
        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();
        $session = $this->createApprovedSession($scenario);
        $director = $this->createSchoolDirector($scenario['school'], $session);

        $this->actingAs($director, 'sanctum')
            ->getJson($this->reportUrl($otherSchool['school']->id))
            ->assertNotFound();
    }

    public function test_teacher_is_forbidden_from_the_school_wide_attendance_report(): void
    {
        $scenario = $this->createAttendanceScenario();

        $this->actingAs($scenario['teacher_user'], 'sanctum')
            ->getJson($this->reportUrl($scenario['school']->id))
            ->assertForbidden();
    }

    public function test_school_attendance_export_contains_aggregates_without_student_identifiers(): void
    {
        $scenario = $this->createAttendanceScenario();
        $session = $this->createApprovedSession($scenario);
        $director = $this->createSchoolDirector($scenario['school'], $session);

        $response = $this->actingAs($director, 'sanctum')->get($this->reportUrl($scenario['school']->id, '/export'));

        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString('Approved sessions', $csv);
        $this->assertStringContainsString('Attendance records', $csv);
        $this->assertStringContainsString('Current enrollment total', $csv);
        $this->assertStringNotContainsString($scenario['student']->registration_number, $csv);
        $this->assertStringNotContainsString($scenario['student']->first_name, $csv);
    }

    /** @param array<string, mixed> $scenario */
    private function createApprovedSession(array $scenario): AttendanceSession
    {
        $teacher = $scenario['teacher_user'];
        $sessionResponse = $this->actingAs($teacher, 'sanctum')->postJson('/api/attendance/sessions', [
            'section_id' => $scenario['section']->id,
            'attendance_date' => now()->toDateString(),
            'session_type' => 'daily',
            'records' => [[
                'student_enrollment_id' => $scenario['enrollment']->id,
                'status' => 'present',
            ]],
        ])->assertCreated();
        $sessionId = (int) $sessionResponse->json('data.id');

        $this->actingAs($teacher, 'sanctum')
            ->postJson("/api/attendance/sessions/{$sessionId}/submit")
            ->assertOk();

        $director = $this->createSchoolDirector($scenario['school']);
        $this->actingAs($director, 'sanctum')
            ->postJson("/api/attendance/sessions/{$sessionId}/review", ['decision' => 'approved'])
            ->assertOk();

        return AttendanceSession::query()->findOrFail($sessionId);
    }

    private function createSchoolDirector(School $school, ?AttendanceSession $session = null): User
    {
        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $director->schools()->attach($school, ['position' => 'Director', 'status' => 'active']);

        $permission = Permission::query()->where('name', 'attendance.review')->firstOrFail();
        Role::query()->where('name', 'director')->firstOrFail()->permissions()->syncWithoutDetaching([$permission->id]);
        $director->refresh();

        if ($session !== null) {
            $this->assertSame((int) $school->id, (int) $session->school_id);
        }

        return $director;
    }

    private function reportUrl(int $schoolId, string $suffix = ''): string
    {
        $date = now()->toDateString();

        return "/api/attendance/reports/school-summary{$suffix}?school_id={$schoolId}&from_date={$date}&to_date={$date}";
    }
}
