<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\EmsAccessControlSeeder;
use Database\Seeders\RecordOfficerDemoDatasetSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\CreatesAttendanceScenario;
use Tests\TestCase;

class RecordOfficerDemoDatasetSeederTest extends TestCase
{
    use CreatesAttendanceScenario;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EmsAccessControlSeeder::class);
    }

    public function test_demo_seeder_is_idempotent_uses_test_emails_and_populates_all_record_officer_workflows(): void
    {
        Mail::fake();

        $scenario = $this->createAttendanceScenario();
        $recordOfficer = User::factory()->create();
        $this->assignRole($recordOfficer, 'record_officer', 'Record Officer');
        $recordOfficer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $director->schools()->attach($scenario['school'], ['position' => 'Director', 'status' => 'active']);

        // Run twice to verify idempotency and zero duplicates
        $this->seed(RecordOfficerDemoDatasetSeeder::class);
        $this->seed(RecordOfficerDemoDatasetSeeder::class);

        Mail::assertNothingSent();

        $demoStudents = DB::table('students')
            ->where('school_id', $scenario['school']->id)
            ->where('registration_number', 'like', 'DEMO-ST-%')
            ->get();
        $this->assertCount(30, $demoStudents);

        $demoTeachers = DB::table('teachers')
            ->where('school_id', $scenario['school']->id)
            ->where('employee_number', 'like', 'DEMO-T-%')
            ->get();
        $this->assertCount(5, $demoTeachers);

        // Verify all demo user emails use reserved .test domain
        $demoEmails = DB::table('users')->where('email', 'like', '%@ems-demo.test')->pluck('email');
        $this->assertCount(39, $demoEmails); // 5 teachers + 24 students + 10 parents

        // Verify 15 demo students linked and 15 unlinked
        $linkedCount = DB::table('parent_student')
            ->whereIn('student_id', $demoStudents->pluck('id'))
            ->count();
        $this->assertSame(15, $linkedCount);

        // Verify Record Officer APIs return the populated data cleanly
        $this->actingAs($recordOfficer, 'sanctum')
            ->getJson('/api/students?per_page=50')
            ->assertOk()
            ->assertJsonPath('meta.total', 31); // 30 demo + 1 scenario student

        $this->getJson('/api/students/parent-registration-options')
            ->assertOk()
            ->assertJsonCount(16, 'data'); // 15 unlinked demo + 1 unlinked scenario student

        $this->getJson('/api/students/school-parents')
            ->assertOk()
            ->assertJsonCount(10, 'data');

        $this->getJson('/api/teachers')
            ->assertOk()
            ->assertJsonCount(6, 'data'); // 5 demo + 1 scenario teacher

        $this->getJson('/api/timetables/options')
            ->assertOk()
            ->assertJsonCount(16, 'data.class_subjects'); // 15 demo + 1 scenario class subject

        $this->getJson('/api/timetables')
            ->assertOk()
            ->assertJsonCount(12, 'data');

        $this->getJson('/api/exam-schedules')
            ->assertOk()
            ->assertJsonCount(8, 'data');

        $this->getJson('/api/student-mobility')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $this->getJson('/api/schools/'.$scenario['school']->id.'/id-cards/bulk')
            ->assertOk()
            ->assertJsonCount(15, 'data');

        $this->getJson('/api/rankings?school_id='.$scenario['school']->id.'&academic_year_id='.$scenario['academic_year']->id.'&scope=school')
            ->assertOk()
            ->assertJsonCount(28, 'ranked_students');

        $csv = $this->get('/api/assessments/reports/class-results?academic_year_id='.$scenario['academic_year']->id)
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('DEMO-ST-001', $csv);
        $this->assertStringContainsString('DEMO-ST-029', $csv);
    }
}
