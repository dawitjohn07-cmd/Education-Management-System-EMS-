<?php

namespace Tests\Feature\Auth;

use App\Models\EducationOfficer;
use App\Models\StudentParent;
use App\Models\Term;
use App\Models\User;
use Database\Seeders\EmsAccessControlSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\CreatesAttendanceScenario;
use Tests\TestCase;

class RoleAuthorizationMatrixTest extends TestCase
{
    use CreatesAttendanceScenario;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EmsAccessControlSeeder::class);
    }

    public function test_seven_roles_enforce_school_region_child_self_and_admin_boundaries(): void
    {
        $schoolA = $this->createAttendanceScenario();
        $schoolB = $this->createAttendanceScenario();

        $teacherA = $schoolA['teacher_user'];

        $recordOfficerA = User::factory()->create();
        $this->assignRole($recordOfficerA, 'record_officer', 'Record Officer');
        $recordOfficerA->schools()->attach($schoolA['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $directorA = User::factory()->create();
        $this->assignRole($directorA, 'director', 'Director');
        $directorA->schools()->attach($schoolA['school'], ['position' => 'Director', 'status' => 'active']);

        $studentAUser = User::factory()->create();
        $this->assignRole($studentAUser, 'student', 'Student');
        $schoolA['student']->forceFill(['user_id' => $studentAUser->id])->save();

        $studentBUser = User::factory()->create();
        $this->assignRole($studentBUser, 'student', 'Student');
        $schoolB['student']->forceFill(['user_id' => $studentBUser->id])->save();

        $parentAUser = User::factory()->create();
        $this->assignRole($parentAUser, 'parent', 'Parent');
        $parentA = StudentParent::query()->create([
            'user_id' => $parentAUser->id,
            'first_name' => 'Parent',
            'last_name' => 'Alpha',
        ]);
        $schoolA['student']->parents()->attach($parentA->id, ['relationship' => 'mother', 'is_primary_contact' => true]);

        $officerAUser = User::factory()->create();
        $this->assignRole($officerAUser, 'education_officer', 'Education Officer');
        EducationOfficer::query()->create([
            'user_id' => $officerAUser->id,
            'region_id' => $schoolA['school']->region_id,
            'access_level' => 'regional',
            'employee_number' => 'EO-MATRIX-'.uniqid(),
        ]);

        $systemAdmin = User::factory()->create();
        $this->assignRole($systemAdmin, 'system_admin', 'System Admin');

        // 1. System Admin: allowed account routes, denied ALL academic routes
        $this->actingAs($systemAdmin, 'sanctum')->getJson('/api/admin/accounts')->assertOk();
        $this->getJson('/api/students')->assertForbidden();
        $this->getJson('/api/attendance/sessions')->assertForbidden();
        $this->getJson('/api/assessments')->assertForbidden();
        $this->getJson('/api/results/me')->assertForbidden();
        $this->getJson('/api/timetables')->assertForbidden();
        $this->getJson('/api/exam-schedules')->assertForbidden();
        $this->getJson('/api/rankings?school_id='.$schoolA['school']->id.'&academic_year_id='.$schoolA['academic_year']->id.'&scope=school')->assertForbidden();
        $this->getJson('/api/assignments')->assertForbidden();
        $this->getJson('/api/communication/announcements')->assertForbidden();
        $this->getJson('/api/regional-reporting/periods')->assertForbidden();
        $this->getJson('/api/student-mobility')->assertForbidden();

        // 2. Non-System-Admins cannot manage staff accounts/roles
        foreach ([$teacherA, $recordOfficerA, $directorA, $studentAUser, $parentAUser, $officerAUser] as $nonAdmin) {
            $this->actingAs($nonAdmin, 'sanctum')->getJson('/api/admin/accounts')->assertForbidden();
            $this->postJson('/api/admin/accounts', ['name' => 'X', 'email' => uniqid().'@example.test', 'role' => 'teacher'])->assertForbidden();
            $this->putJson('/api/admin/accounts/'.$teacherA->id.'/access', ['role' => 'director', 'school_id' => $schoolA['school']->id])->assertForbidden();
            $this->putJson('/api/admin/accounts/'.$teacherA->id.'/status', ['is_active' => false])->assertForbidden();
        }

        // 3. Student self-scope & cross-student denial
        $this->actingAs($studentAUser, 'sanctum')->getJson('/api/results/me')->assertOk();
        $this->getJson('/api/results/students/'.$schoolA['student']->id)->assertOk();
        $this->getJson('/api/results/students/'.$schoolB['student']->id)->assertNotFound();
        $this->getJson('/api/attendance/students/'.$schoolA['student']->id.'/records')->assertOk();
        $this->getJson('/api/attendance/students/'.$schoolB['student']->id.'/records')->assertNotFound();
        $this->getJson('/api/students/'.$schoolB['student']->id.'/documents')->assertNotFound();
        $this->postJson('/api/assessments', [])->assertForbidden();

        // 4. Parent linked-child scope & cross-child denial
        $this->actingAs($parentAUser, 'sanctum')->getJson('/api/results/children')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/results/students/'.$schoolA['student']->id)->assertOk();
        $this->getJson('/api/results/students/'.$schoolB['student']->id)->assertNotFound();
        $this->getJson('/api/attendance/students/'.$schoolA['student']->id.'/records')->assertOk();
        $this->getJson('/api/attendance/students/'.$schoolB['student']->id.'/records')->assertNotFound();
        $this->getJson('/api/students/'.$schoolB['student']->id.'/id-card')->assertNotFound();

        // 5. Cross-school boundary for Teacher, Record Officer, Director
        $this->actingAs($teacherA, 'sanctum')->getJson('/api/students/'.$schoolB['student']->id)->assertNotFound();
        $this->postJson('/api/assessments', [
            'section_id' => $schoolB['section']->id,
            'subject_id' => $schoolB['section']->classSubjects()->firstOrFail()->subject_id,
            'title' => 'Cross School',
            'type' => 'Quiz',
            'maximum_marks' => 10,
        ])->assertNotFound();

        $this->actingAs($recordOfficerA, 'sanctum')->getJson('/api/students/'.$schoolA['student']->id)->assertOk();
        $this->getJson('/api/students/'.$schoolB['student']->id)->assertNotFound();
        $this->postJson('/api/students', [
            'school_id' => $schoolB['school']->id,
            'registration_number' => 'REG-CROSS-001',
            'first_name' => 'Cross',
            'last_name' => 'School',
            'academic_year_id' => $schoolB['academic_year']->id,
            'school_class_id' => $schoolB['section']->school_class_id,
            'section_id' => $schoolB['section']->id,
            'enrolled_on' => now()->toDateString(),
        ])->assertNotFound();

        $termB = Term::query()->create([
            'academic_year_id' => $schoolB['academic_year']->id,
            'name' => 'Term B',
            'sequence' => 1,
            'starts_on' => $schoolB['academic_year']->starts_on->toDateString(),
            'ends_on' => $schoolB['academic_year']->ends_on->toDateString(),
        ]);
        $this->actingAs($directorA, 'sanctum')->getJson('/api/regional-reporting/schools/'.$schoolB['school']->id.'/term-mappings')->assertNotFound();
        $this->getJson('/api/students/'.$schoolB['student']->id)->assertNotFound();

        // 6. Unauthorized approval / publishing operations
        $this->actingAs($recordOfficerA, 'sanctum')->getJson('/api/assessments/reports/class-results?school_id='.$schoolA['school']->id.'&academic_year_id='.$schoolA['academic_year']->id)->assertOk();
        $this->actingAs($teacherA, 'sanctum')->getJson('/api/assessments/reports/class-results?school_id='.$schoolA['school']->id.'&academic_year_id='.$schoolA['academic_year']->id)->assertForbidden();

        // 7. Education Officer cross-region denial & student CSV denial
        $this->actingAs($officerAUser, 'sanctum')->getJson('/api/assessments/reports/class-results?school_id='.$schoolA['school']->id.'&academic_year_id='.$schoolA['academic_year']->id)->assertForbidden();
        $this->postJson('/api/regional-reporting/periods', [
            'region_id' => $schoolB['school']->region_id,
            'label' => 'Cross Region',
            'starts_on' => '2026-09-01',
            'ends_on' => '2026-12-31',
        ])->assertForbidden();
    }
}
