<?php

namespace Tests\Feature;

use App\Models\EducationOfficer;
use App\Models\User;
use Database\Seeders\EmsAccessControlSeeder;
use Database\Seeders\FullEmsDemoDatasetSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\CreatesAttendanceScenario;
use Tests\TestCase;

class FullEmsDemoDatasetSeederTest extends TestCase
{
    use CreatesAttendanceScenario;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EmsAccessControlSeeder::class);
    }

    public function test_full_demo_seeder_is_idempotent_and_populates_all_authorized_role_workflows(): void
    {
        Mail::fake();

        $scenario = $this->createAttendanceScenario();
        $recordOfficer = User::factory()->create();
        $this->assignRole($recordOfficer, 'record_officer', 'Record Officer');
        $recordOfficer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $director->schools()->attach($scenario['school'], ['position' => 'Director', 'status' => 'active']);

        $educationOfficer = User::factory()->create();
        $this->assignRole($educationOfficer, 'education_officer', 'Education Officer');
        EducationOfficer::query()->create([
            'user_id' => $educationOfficer->id,
            'first_name' => 'Global',
            'last_name' => 'Officer',
            'employee_number' => 'EO-DEMO-TEST',
            'access_level' => 'global',
            'status' => 'active',
        ]);

        $systemAdmin = User::factory()->create();
        $this->assignRole($systemAdmin, 'system_admin', 'System Admin');

        // Run twice to verify full idempotency across all tables
        $this->seed(FullEmsDemoDatasetSeeder::class);
        $this->seed(FullEmsDemoDatasetSeeder::class);

        Mail::assertNothingSent();

        $this->assertSame(6, DB::table('attendance_sessions')->where('school_id', $scenario['school']->id)->count());
        $this->assertSame(60, DB::table('attendance_records')->count());
        $this->assertSame(6, DB::table('assignments')->where('school_id', $scenario['school']->id)->count());
        $this->assertSame(9, DB::table('assignment_submissions')->count());
        $this->assertSame(7, DB::table('messages')->where('school_id', $scenario['school']->id)->count());
        $this->assertSame(3, DB::table('regional_reporting_periods')->where('region_id', $scenario['school']->region_id)->count());
        $this->assertSame(5, DB::table('regional_subjects')->where('region_id', $scenario['school']->region_id)->count());

        // Director sees attendance sessions, school report, result review queue, and school mappings
        $this->actingAs($director, 'sanctum')
            ->getJson('/api/attendance/sessions')
            ->assertOk()
            ->assertJsonCount(6, 'data');

        $this->getJson('/api/attendance/reports/school-summary?school_id='.$scenario['school']->id.'&from_date=2026-11-01&to_date='.now()->toDateString())
            ->assertOk()
            ->assertJsonPath('data.totals.approved_session_count', 3);

        $this->getJson('/api/assessments/review?status=submitted')
            ->assertOk();

        // Teacher sees assigned section options, assignments & messages
        $demoTeacherUser = User::query()->where('email', 'demo.teacher.math@ems-demo.test')->firstOrFail();
        $demoTeacherUser->forceFill(['must_change_password' => false])->save();
        $this->actingAs($demoTeacherUser, 'sanctum')
            ->getJson('/api/assessments/options')
            ->assertOk()
            ->assertJsonCount(3, 'data.assignments');
        $this->getJson('/api/assignments')
            ->assertOk();
        $this->getJson('/api/communication/messages')
            ->assertOk();

        // Student sees only own permitted data (published assignments, submitted/approved attendance, published results)
        $demoStudentUser = User::query()->where('email', 'demo.student.001@ems-demo.test')->firstOrFail();
        $demoStudentUser->forceFill(['must_change_password' => false])->save();
        $this->actingAs($demoStudentUser, 'sanctum')
            ->getJson('/api/assignments')
            ->assertOk();
        $this->getJson('/api/results/me')
            ->assertOk();
        $this->getJson('/api/communication/announcements')
            ->assertOk();

        // Parent sees linked children's permitted data
        $demoParentUser = User::query()->where('email', 'demo.parent.01@ems-demo.test')->firstOrFail();
        $demoParentUser->forceFill(['must_change_password' => false])->save();
        $this->actingAs($demoParentUser, 'sanctum')
            ->getJson('/api/results/children')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        // Education Officer sees regional performance & regional attendance summary
        $periodId = (int) DB::table('regional_reporting_periods')->where('label', '2026-2027 Term 1')->value('id');
        $this->actingAs($educationOfficer, 'sanctum')
            ->getJson('/api/regional-reporting/periods/'.$periodId.'/summary')
            ->assertOk();
        $this->getJson('/api/regional-reporting/periods/'.$periodId.'/attendance-summary')
            ->assertOk()
            ->assertJsonPath('data.totals.approved_session_count', 3);

        // System Admin remains restricted from academic/communication/regional endpoints
        $this->actingAs($systemAdmin, 'sanctum')->getJson('/api/students')->assertForbidden();
        $this->actingAs($systemAdmin, 'sanctum')->getJson('/api/communication/announcements')->assertForbidden();
        $this->actingAs($systemAdmin, 'sanctum')->getJson('/api/regional-reporting/periods')->assertForbidden();

        // Record Officer remains denied on Attendance and Assignments
        $this->actingAs($recordOfficer, 'sanctum')->getJson('/api/attendance/sessions')->assertForbidden();
        $this->actingAs($recordOfficer, 'sanctum')->getJson('/api/assignments')->assertForbidden();
    }
}
