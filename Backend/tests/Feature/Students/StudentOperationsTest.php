<?php

namespace Tests\Feature\Students;

use App\Mail\InitialAccountPassword;
use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentParent;
use App\Models\User;
use Database\Seeders\EmsAccessControlSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Tests\Support\CreatesAttendanceScenario;
use Tests\TestCase;

class StudentOperationsTest extends TestCase
{
    use CreatesAttendanceScenario;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EmsAccessControlSeeder::class);
    }

    public function test_record_officer_registers_student_enrolls_them_and_links_a_parent(): void
    {
        $scenario = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);
        $parentUser = User::factory()->create();
        $this->assignRole($parentUser, 'parent', 'Parent');
        $parent = StudentParent::query()->create([
            'user_id' => $parentUser->id,
            'first_name' => 'Parent',
            'last_name' => 'Example',
        ]);

        $response = $this->actingAs($officer, 'sanctum')->postJson('/api/students', [
            'registration_number' => 'REG-NEW-001',
            'first_name' => 'Samira',
            'last_name' => 'Student',
            'academic_year_id' => $scenario['academic_year']->id,
            'school_class_id' => $scenario['section']->school_class_id,
            'section_id' => $scenario['section']->id,
            'enrolled_on' => now()->toDateString(),
            'parent_links' => [[
                'parent_id' => $parent->id,
                'relationship' => 'mother',
                'is_primary_contact' => true,
            ]],
        ])->assertCreated();

        $studentId = $response->json('data.id');
        $this->assertDatabaseHas('students', [
            'id' => $studentId,
            'school_id' => $scenario['school']->id,
            'registration_number' => 'REG-NEW-001',
        ]);
        $this->assertDatabaseHas('student_enrollments', [
            'student_id' => $studentId,
            'academic_year_id' => $scenario['academic_year']->id,
            'section_id' => $scenario['section']->id,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('parent_student', [
            'parent_id' => $parent->id,
            'student_id' => $studentId,
            'relationship' => 'mother',
            'is_primary_contact' => true,
        ]);
    }

    public function test_record_officer_cannot_register_student_in_another_school(): void
    {
        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $this->actingAs($officer, 'sanctum')->postJson('/api/students', [
            'school_id' => $otherSchool['school']->id,
            'registration_number' => 'REG-OUT-001',
            'first_name' => 'Cross',
            'last_name' => 'School',
            'academic_year_id' => $otherSchool['academic_year']->id,
            'school_class_id' => $otherSchool['section']->school_class_id,
            'section_id' => $otherSchool['section']->id,
            'enrolled_on' => now()->toDateString(),
        ])->assertNotFound();

        $this->assertSame(0, Student::query()->where('registration_number', 'REG-OUT-001')->count());
    }

    public function test_record_officer_exports_only_their_active_school_roster(): void
    {
        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $response = $this->actingAs($officer, 'sanctum')->get('/api/schools/'.$scenario['school']->id.'/students/roster/export?academic_year_id='
            .$scenario['academic_year']->id);

        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString($scenario['student']->registration_number, $csv);
        $this->assertStringContainsString($scenario['student']->first_name, $csv);
        $this->assertStringNotContainsString($otherSchool['student']->registration_number, $csv);
        $this->assertStringNotContainsString('date_of_birth', $csv);
    }

    public function test_record_officer_cannot_export_another_school_roster(): void
    {
        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $this->actingAs($officer, 'sanctum')
            ->getJson('/api/schools/'.$otherSchool['school']->id.'/students/roster/export?academic_year_id='
                .$otherSchool['academic_year']->id)
            ->assertNotFound();
    }

    public function test_record_officer_enrolls_existing_student_once_per_academic_year(): void
    {
        $scenario = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $year = AcademicYear::factory()->for($scenario['school'])->create([
            'name' => 'Next academic year',
            'starts_on' => '2027-01-01',
            'ends_on' => '2027-12-31',
            'is_current' => false,
        ]);
        $grade = $scenario['section']->schoolClass->gradeLevel;
        $schoolClass = SchoolClass::factory()
            ->for($grade, 'gradeLevel')
            ->for($year, 'academicYear')
            ->create();
        $section = Section::factory()->for($schoolClass, 'schoolClass')->create();
        $payload = [
            'academic_year_id' => $year->id,
            'school_class_id' => $schoolClass->id,
            'section_id' => $section->id,
            'enrolled_on' => '2027-01-04',
        ];

        $this->actingAs($officer, 'sanctum')
            ->postJson('/api/students/'.$scenario['student']->id.'/enrollments', $payload)
            ->assertCreated()
            ->assertJsonPath('data.academic_year_id', $year->id)
            ->assertJsonPath('data.section_id', $section->id);

        $this->assertDatabaseHas('student_enrollments', [
            'student_id' => $scenario['student']->id,
            'academic_year_id' => $year->id,
            'school_class_id' => $schoolClass->id,
            'section_id' => $section->id,
            'status' => 'active',
        ]);

        $this->actingAs($officer, 'sanctum')
            ->postJson('/api/students/'.$scenario['student']->id.'/enrollments', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('academic_year_id');

        $this->assertSame(2, $scenario['student']->enrollments()->count());
    }

    public function test_record_officer_can_create_student_and_parent_accounts_during_registration(): void
    {
        Mail::fake();
        $scenario = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $response = $this->actingAs($officer, 'sanctum')->postJson('/api/students', [
            'registration_number' => 'REG-ACCOUNTS-001',
            'first_name' => 'Student',
            'last_name' => 'Account',
            'academic_year_id' => $scenario['academic_year']->id,
            'school_class_id' => $scenario['section']->school_class_id,
            'section_id' => $scenario['section']->id,
            'enrolled_on' => now()->toDateString(),
            'student_account_email' => 'student.account@example.test',
            'parent_accounts' => [[
                'email' => 'parent.account@example.test',
                'first_name' => 'Pat',
                'last_name' => 'Guardian',
                'relationship' => 'guardian',
                'is_primary_contact' => true,
            ]],
        ])->assertCreated();

        $student = Student::query()->where('registration_number', 'REG-ACCOUNTS-001')->firstOrFail();
        $studentUser = User::query()->where('email', 'student.account@example.test')->firstOrFail();
        $parentUser = User::query()->where('email', 'parent.account@example.test')->firstOrFail();
        $this->assertSame($studentUser->id, $student->user_id);
        $this->assertTrue($studentUser->hasRole('student'));
        $this->assertTrue($parentUser->hasRole('parent'));
        $this->assertTrue($studentUser->must_change_password);
        $this->assertTrue($parentUser->must_change_password);
        $this->assertTrue($student->parents()->where('parents.user_id', $parentUser->id)->exists());
        $this->assertArrayNotHasKey('initial_credentials', $response->json());
        $this->assertArrayNotHasKey('temporary_password', $response->json());
        Mail::assertSent(InitialAccountPassword::class, 2);
        Mail::assertSent(InitialAccountPassword::class, fn (InitialAccountPassword $mail): bool => $mail->hasTo('student.account@example.test'));
        Mail::assertSent(InitialAccountPassword::class, fn (InitialAccountPassword $mail): bool => $mail->hasTo('parent.account@example.test'));
        $this->assertDatabaseHas('account_audit_events', [
            'actor_user_id' => $officer->id,
            'subject_user_id' => $studentUser->id,
            'action' => 'account.created',
        ]);
        $this->assertDatabaseHas('account_audit_events', [
            'actor_user_id' => $officer->id,
            'subject_user_id' => $parentUser->id,
            'action' => 'account.created',
        ]);
        $this->assertSame(1, $officer->roles()->where('name', 'record_officer')->count());
        $this->assertFalse($officer->hasRole('director'));
    }

    public function test_record_officer_cannot_choose_registration_school_or_assign_role_or_scope(): void
    {
        $scenario = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $this->actingAs($officer, 'sanctum')->postJson('/api/students', [
            'school_id' => $scenario['school']->id,
            'role' => 'director',
            'registration_number' => 'REG-SCOPE-001',
            'first_name' => 'Scoped',
            'last_name' => 'Student',
            'academic_year_id' => $scenario['academic_year']->id,
            'school_class_id' => $scenario['section']->school_class_id,
            'section_id' => $scenario['section']->id,
            'enrolled_on' => now()->toDateString(),
        ])->assertUnprocessable()->assertJsonValidationErrors(['school_id', 'role']);

        $this->assertDatabaseMissing('students', ['registration_number' => 'REG-SCOPE-001']);
    }

    public function test_record_officer_cannot_filter_another_school_and_multiple_assignments_block_access(): void
    {
        $scenario = $this->createAttendanceScenario();
        $other = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $this->actingAs($officer, 'sanctum')
            ->getJson('/api/students')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $scenario['student']->id);
        $this->getJson('/api/students?school_id='.$scenario['school']->id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['school_id']);
        $this->actingAs($officer, 'sanctum')->getJson('/api/students?school_id='.$other['school']->id)->assertNotFound();
        $officer->schools()->attach($other['school'], ['position' => 'Record Officer', 'status' => 'active']);
        $this->getJson('/api/students')->assertForbidden();
    }

    public function test_record_officer_can_create_teacher_account_for_assigned_school_only(): void
    {
        Mail::fake();
        $scenario = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $response = $this->actingAs($officer, 'sanctum')->postJson('/api/teachers', [
            'name' => 'Aster Teacher',
            'email' => 'aster.teacher@example.test',
            'first_name' => 'Aster',
            'last_name' => 'Teacher',
            'employee_number' => 'TEACHER-NEW-001',
        ])->assertCreated()->assertJsonMissingPath('data.temporary_password');

        $teacherUser = User::query()->where('email', 'aster.teacher@example.test')->firstOrFail();
        $this->assertSame($scenario['school']->id, $teacherUser->teacherProfile->school_id);
        $this->assertSame([$scenario['school']->id], $teacherUser->schools()->wherePivot('status', 'active')->pluck('schools.id')->all());
        $this->assertTrue($teacherUser->must_change_password);
        Mail::assertSent(InitialAccountPassword::class, fn (InitialAccountPassword $mail): bool => $mail->hasTo('aster.teacher@example.test'));
        $this->assertDatabaseHas('account_audit_events', [
            'actor_user_id' => $officer->id,
            'subject_user_id' => $teacherUser->id,
            'action' => 'account.created',
        ]);

        $this->postJson('/api/teachers', [
            'name' => 'Injected Teacher',
            'email' => 'injected.teacher@example.test',
            'first_name' => 'Injected',
            'last_name' => 'Teacher',
            'employee_number' => 'INJECTED-001',
            'school_id' => $scenario['school']->id,
            'role' => 'director',
        ])->assertUnprocessable()->assertJsonValidationErrors(['school_id', 'role']);
        $this->assertDatabaseMissing('users', ['email' => 'injected.teacher@example.test']);

        $this->postJson('/api/teachers', [
            'name' => 'Cross-school Teacher',
            'email' => 'cross.school.teacher@example.test',
            'first_name' => 'Cross',
            'last_name' => 'School',
            'employee_number' => 'CROSS-001',
            'school_id' => 999999,
        ])->assertNotFound();
        $this->assertDatabaseMissing('users', ['email' => 'cross.school.teacher@example.test']);
    }
}
