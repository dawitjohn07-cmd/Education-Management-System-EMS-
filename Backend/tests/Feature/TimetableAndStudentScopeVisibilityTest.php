<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\Assignment;
use App\Models\AttendanceSession;
use App\Models\ClassSubject;
use App\Models\EducationOfficer;
use App\Models\Permission;
use App\Models\Role;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentParent;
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
        ];

        // Running a second time must not duplicate records
        $this->seed(DawitYohansDemoSectionSeeder::class);
        $this->assertSame($firstCounts['timetables'], Timetable::query()->where('section_id', $scenario['section']->id)->count());
        $this->assertSame($firstCounts['assignments'], Assignment::query()->where('section_id', $scenario['section']->id)->count());
        $this->assertSame($firstCounts['assessments'], Assessment::query()->where('section_id', $scenario['section']->id)->count());
        $this->assertSame($firstCounts['attendance'], AttendanceSession::query()->where('section_id', $scenario['section']->id)->count());
        $this->assertSame(0, Timetable::query()->where('section_id', $scenario['section']->id)->where('weekday', 7)->count());
        Mail::assertNothingSent();

        // Student sees 14 approved timetables (pending hidden), 3 published assignments (draft hidden), 3 published assessments (submitted hidden), 5 submitted/approved attendance records (draft hidden)
        $this->actingAs($studentUser, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(14, 'data');
        $this->actingAs($studentUser, 'sanctum')->getJson('/api/assignments')->assertOk()->assertJsonCount(3, 'data');
        $this->actingAs($studentUser, 'sanctum')->getJson('/api/results/me')->assertOk()->assertJsonCount(3, 'data.assessment_results');
        $this->actingAs($studentUser, 'sanctum')->getJson('/api/attendance/students/'.$scenario['student']->id.'/records')->assertOk()->assertJsonCount(5, 'data');

        // Linked Parent sees exact same scoped records for Dawit
        $this->actingAs($parentUser, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(14, 'data');
        $this->actingAs($parentUser, 'sanctum')->getJson('/api/assignments')->assertOk()->assertJsonCount(3, 'data');
        $this->actingAs($parentUser, 'sanctum')->getJson('/api/results/students/'.$scenario['student']->id)->assertOk()->assertJsonCount(3, 'data.assessment_results');
        $this->actingAs($parentUser, 'sanctum')->getJson('/api/attendance/students/'.$scenario['student']->id.'/records')->assertOk()->assertJsonCount(5, 'data');

        // School staff see full school scope (including pending timetable)
        $this->actingAs($recordOfficer, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(15, 'data');
        $this->actingAs($director, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(15, 'data');

        // Unrelated student & parent are strictly denied
        $this->actingAs($unrelatedStudentUser, 'sanctum')->getJson('/api/timetables')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($unrelatedStudentUser, 'sanctum')->getJson('/api/results/students/'.$scenario['student']->id)->assertNotFound();
        $this->actingAs($unrelatedParentUser, 'sanctum')->getJson('/api/results/students/'.$scenario['student']->id)->assertNotFound();
        $this->actingAs($unrelatedParentUser, 'sanctum')->getJson('/api/attendance/students/'.$scenario['student']->id.'/records')->assertNotFound();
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
