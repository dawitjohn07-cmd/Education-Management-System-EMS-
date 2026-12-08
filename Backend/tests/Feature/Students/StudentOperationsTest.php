<?php

namespace Tests\Feature\Students;

use App\Mail\InitialAccountPassword;
use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentParent;
use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\EmsAccessControlSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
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

    public function test_record_officer_registers_and_enrolls_a_student_without_parent_data(): void
    {
        $scenario = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $response = $this->actingAs($officer, 'sanctum')->postJson('/api/students', [
            'registration_number' => 'REG-NEW-001',
            'first_name' => 'Samira',
            'last_name' => 'Student',
            'academic_year_id' => $scenario['academic_year']->id,
            'school_class_id' => $scenario['section']->school_class_id,
            'section_id' => $scenario['section']->id,
            'enrolled_on' => now()->toDateString(),
        ])->assertCreated();

        $studentId = $response->json('data.id');
        $response->assertJsonPath(
            'data.enrollments.0.class',
            'Class '.$scenario['section']->schoolClass->gradeLevel->sequence.'/'.$scenario['section']->name,
        )->assertJsonPath('data.enrollments.0.grade', $scenario['section']->schoolClass->gradeLevel->name)
            ->assertJsonPath('data.enrollments.0.section', $scenario['section']->name);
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
        $this->assertSame(0, DB::table('parent_student')->where('student_id', $studentId)->count());
    }

    public function test_record_officer_can_edit_and_permanently_purge_student_data(): void
    {
        $scenario = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);
        $studentUser = User::factory()->create(['email' => 'student.archive@example.test']);
        $this->assignRole($studentUser, 'student', 'Student');
        $scenario['student']->forceFill(['user_id' => $studentUser->id])->save();

        $this->actingAs($officer, 'sanctum')
            ->putJson('/api/students/'.$scenario['student']->id, [
                'first_name' => 'Updated',
                'middle_name' => null,
                'last_name' => 'Student',
            ])->assertOk()
            ->assertJsonPath('data.first_name', 'Updated');

        $this->deleteJson('/api/students/'.$scenario['student']->id)
            ->assertOk()
            ->assertJsonPath('message', 'Student and all linked account data were permanently deleted.');

        $this->assertDatabaseMissing('students', ['id' => $scenario['student']->id]);
        $this->assertDatabaseMissing('student_enrollments', ['student_id' => $scenario['student']->id]);
        $this->assertDatabaseMissing('users', ['id' => $studentUser->id]);
        $this->assertDatabaseHas('account_audit_events', [
            'actor_user_id' => $officer->id,
            'subject_email' => '[permanently deleted]',
            'action' => 'student.purged',
        ]);
    }

    public function test_student_deletion_purges_messages_and_personal_account_data(): void
    {
        $scenario = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);
        $studentUser = User::factory()->create(['email' => 'student.with.history@example.test']);
        $this->assignRole($studentUser, 'student', 'Student');
        $scenario['student']->forceFill(['user_id' => $studentUser->id])->save();
        $parentUser = User::factory()->create(['email' => 'student.parent.remains@example.test']);
        $this->assignRole($parentUser, 'parent', 'Parent');
        $parent = StudentParent::query()->create([
            'user_id' => $parentUser->id,
            'first_name' => 'Parent',
            'last_name' => 'Remains',
        ]);
        $parent->students()->attach($scenario['student'], ['relationship' => 'guardian']);
        if (Schema::hasTable('personal_access_tokens')) {
            DB::table('personal_access_tokens')->insert([
                'tokenable_type' => User::class,
                'tokenable_id' => $studentUser->id,
                'name' => 'student-test-token',
                'token' => hash('sha256', 'student-test-token'),
                'abilities' => json_encode(['*'], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        DB::table('password_reset_tokens')->insert([
            'email' => $studentUser->email,
            'token' => 'test-reset-token',
            'created_at' => now(),
        ]);
        DB::table('sessions')->insert([
            'id' => 'student-session-token',
            'user_id' => $studentUser->id,
            'payload' => 'test-session',
            'last_activity' => now()->timestamp,
        ]);
        DB::table('student_documents')->insert([
            'student_id' => $scenario['student']->id,
            'school_id' => $scenario['school']->id,
            'uploaded_by' => $officer->id,
            'document_type' => 'transfer',
            'original_name' => 'transfer-record.pdf',
            'storage_path' => 'student-documents/transfer-record.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 100,
            'status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('student_id_cards')->insert([
            'student_id' => $scenario['student']->id,
            'school_id' => $scenario['school']->id,
            'issued_by' => $officer->id,
            'card_number' => 'CARD-PURGE-001',
            'issued_on' => now()->toDateString(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('messages')->insert([
            'school_id' => $scenario['school']->id,
            'student_id' => $scenario['student']->id,
            'section_id' => $scenario['section']->id,
            'sender_id' => $studentUser->id,
            'recipient_id' => $officer->id,
            'body' => 'Remove this student message history.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($officer, 'sanctum')
            ->deleteJson('/api/students/'.$scenario['student']->id)
            ->assertOk();

        $this->assertDatabaseMissing('users', ['id' => $studentUser->id]);
        $this->assertDatabaseMissing('students', ['id' => $scenario['student']->id]);
        $this->assertDatabaseMissing('student_enrollments', ['student_id' => $scenario['student']->id]);
        $this->assertDatabaseMissing('messages', ['body' => 'Remove this student message history.']);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'student.with.history@example.test']);
        $this->assertDatabaseMissing('sessions', ['id' => 'student-session-token']);
        if (Schema::hasTable('personal_access_tokens')) {
            $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $studentUser->id]);
        }
        $this->assertDatabaseMissing('student_documents', ['original_name' => 'transfer-record.pdf']);
        $this->assertDatabaseMissing('student_id_cards', ['card_number' => 'CARD-PURGE-001']);
        $this->assertDatabaseMissing('parent_student', ['student_id' => $scenario['student']->id]);
        $this->assertDatabaseHas('users', ['id' => $parentUser->id]);
        $this->assertDatabaseHas('parents', ['id' => $parent->id, 'user_id' => $parentUser->id]);
        $this->assertDatabaseHas('account_audit_events', [
            'actor_user_id' => $officer->id,
            'subject_user_id' => null,
            'subject_email' => '[permanently deleted]',
            'action' => 'student.purged',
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

    public function test_record_officer_parent_registration_options_only_list_active_students_at_their_school(): void
    {
        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        Student::factory()->for($scenario['school'])->create(['status' => 'inactive']);
        $linkedParentUser = User::factory()->create();
        $this->assignRole($linkedParentUser, 'parent', 'Parent');
        $linkedParent = StudentParent::query()->create([
            'user_id' => $linkedParentUser->id,
            'first_name' => 'Linked',
            'last_name' => 'Parent',
        ]);
        $linkedParent->students()->attach($scenario['student'], ['relationship' => 'guardian']);
        $unlinkedStudent = Student::factory()->for($scenario['school'])->create(['status' => 'active']);

        $this->actingAs($officer, 'sanctum')
            ->getJson('/api/students/parent-registration-options')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $unlinkedStudent->id)
            ->assertJsonPath('data.0.registration_number', $unlinkedStudent->registration_number);

        $this->getJson('/api/students/parent-registration-options?school_id='.$otherSchool['school']->id)->assertNotFound();
        $this->getJson('/api/schools/'.$scenario['school']->id.'/parents')->assertOk();
        $this->getJson('/api/schools/'.$otherSchool['school']->id.'/parents')->assertNotFound();
        $this->postJson('/api/schools/'.$otherSchool['school']->id.'/parents', [
            'student_ids' => [$scenario['student']->id],
            'first_name' => 'Cross',
            'last_name' => 'School',
            'email' => 'cross.school.parent@example.test',
        ])->assertNotFound();
        $this->assertDatabaseHas('students', ['id' => $otherSchool['student']->id, 'school_id' => $otherSchool['school']->id]);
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
        $this->assertStringContainsString('Class,"Academic year"', $csv);
        $this->assertStringContainsString(
            'Class '.$scenario['section']->schoolClass->gradeLevel->sequence.'/'.$scenario['section']->name,
            $csv,
        );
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

    public function test_student_registration_rejects_parent_account_and_parent_link_payloads(): void
    {
        $scenario = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $this->actingAs($officer, 'sanctum')->postJson('/api/students', [
            'registration_number' => 'REG-PARENT-SEPARATE-001',
            'first_name' => 'Student',
            'last_name' => 'Separate',
            'academic_year_id' => $scenario['academic_year']->id,
            'school_class_id' => $scenario['section']->school_class_id,
            'section_id' => $scenario['section']->id,
            'enrolled_on' => now()->toDateString(),
            'parent_accounts' => [['email' => 'parent.separate@example.test']],
            'parent_links' => [['parent_id' => 999999]],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_accounts', 'parent_links']);

        $this->assertDatabaseMissing('students', ['registration_number' => 'REG-PARENT-SEPARATE-001']);
        $this->assertDatabaseMissing('users', ['email' => 'parent.separate@example.test']);
    }

    public function test_record_officer_can_create_student_account_without_parent_account_during_registration(): void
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
        ])->assertCreated();

        $student = Student::query()->where('registration_number', 'REG-ACCOUNTS-001')->firstOrFail();
        $studentUser = User::query()->where('email', 'student.account@example.test')->firstOrFail();
        $this->assertSame($studentUser->id, $student->user_id);
        $this->assertTrue($studentUser->hasRole('student'));
        $this->assertTrue($studentUser->must_change_password);
        $this->assertSame(0, $student->parents()->count());
        $this->assertArrayNotHasKey('initial_credentials', $response->json());
        $this->assertArrayNotHasKey('temporary_password', $response->json());
        Mail::assertSent(InitialAccountPassword::class, 1);
        Mail::assertSent(InitialAccountPassword::class, fn (InitialAccountPassword $mail): bool => $mail->hasTo('student.account@example.test')
            && $mail->fullName === 'Student Account'
            && $mail->emailAddress === 'student.account@example.test'
            && $mail->roleName === 'Student');
        $this->assertDatabaseHas('account_audit_events', [
            'actor_user_id' => $officer->id,
            'subject_user_id' => $studentUser->id,
            'action' => 'account.created',
        ]);
        $this->getJson('/api/students/parent-registration-options')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $student->id,
                'registration_number' => 'REG-ACCOUNTS-001',
                'first_name' => 'Student',
                'last_name' => 'Account',
            ]);
        $this->assertSame(1, $officer->roles()->where('name', 'record_officer')->count());
        $this->assertFalse($officer->hasRole('director'));
    }

    public function test_record_officer_registers_parent_for_existing_student_and_parent_only_sees_linked_children(): void
    {
        Mail::fake();
        $scenario = $this->createAttendanceScenario();
        $secondStudent = Student::factory()->for($scenario['school'])->create(['status' => 'active']);
        $otherSchool = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $response = $this->actingAs($officer, 'sanctum')
            ->postJson('/api/schools/'.$scenario['school']->id.'/parents', [
                'student_ids' => [$scenario['student']->id, $secondStudent->id],
                'first_name' => 'Pat',
                'last_name' => 'Guardian',
                'email' => 'parent.account@example.test',
                'phone' => '555-0101',
                'relationship' => 'guardian',
            ])
            ->assertCreated()
            ->assertJsonPath('data.student_ids', [$scenario['student']->id, $secondStudent->id])
            ->assertJsonPath('data.email', 'parent.account@example.test');

        $parentUser = User::query()->where('email', 'parent.account@example.test')->firstOrFail();
        $parent = StudentParent::query()->where('user_id', $parentUser->id)->firstOrFail();
        $this->assertTrue($parentUser->hasRole('parent'));
        $this->assertTrue($parentUser->must_change_password);
        $this->assertTrue($parent->students()->whereKey($scenario['student']->id)->exists());
        $this->assertTrue($parent->students()->whereKey($secondStudent->id)->exists());
        $this->assertArrayNotHasKey('initial_credentials', $response->json());
        $this->assertArrayNotHasKey('temporary_password', $response->json());
        Mail::assertSent(InitialAccountPassword::class, 1);
        Mail::assertSent(InitialAccountPassword::class, fn (InitialAccountPassword $mail): bool => $mail->hasTo('parent.account@example.test')
            && $mail->fullName === 'Pat Guardian'
            && $mail->emailAddress === 'parent.account@example.test'
            && $mail->roleName === 'Parent');
        $this->assertDatabaseHas('account_audit_events', [
            'actor_user_id' => $officer->id,
            'subject_user_id' => $parentUser->id,
            'action' => 'account.created',
            'subject_email' => 'parent.account@example.test',
        ]);

        $this->actingAs($parentUser, 'sanctum')
            ->getJson('/api/results/children')
            ->assertStatus(423);
        $parentUser->forceFill(['must_change_password' => false])->save();

        $childrenResponse = $this->actingAs($parentUser, 'sanctum')
            ->getJson('/api/results/children');
        $childrenResponse->assertOk()->assertJsonCount(2, 'data');
        $this->assertEqualsCanonicalizing(
            [(int) $scenario['student']->id, (int) $secondStudent->id],
            array_map('intval', array_column($childrenResponse->json('data'), 'id')),
        );
        $this->getJson('/api/students/'.$scenario['student']->id)->assertOk();
        $this->getJson('/api/students/'.$otherSchool['student']->id)->assertNotFound();
        $this->getJson('/api/results/students/'.$otherSchool['student']->id)->assertNotFound();
    }

    public function test_record_officer_can_list_edit_and_delete_only_parents_linked_within_their_school(): void
    {
        Mail::fake();
        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $this->actingAs($officer, 'sanctum')
            ->postJson('/api/students/parents', [
                'student_ids' => [$scenario['student']->id],
                'first_name' => 'Manage',
                'last_name' => 'Parent',
                'email' => 'manage.parent@example.test',
                'phone' => '555-0101',
            ])->assertCreated();
        $parentUser = User::query()->where('email', 'manage.parent@example.test')->firstOrFail();
        $parent = StudentParent::query()->where('user_id', $parentUser->id)->firstOrFail();

        $outsideUser = User::factory()->create(['email' => 'outside.parent@example.test']);
        $this->assignRole($outsideUser, 'parent', 'Parent');
        $outsideParent = StudentParent::query()->create([
            'user_id' => $outsideUser->id,
            'first_name' => 'Outside',
            'last_name' => 'Parent',
        ]);
        $outsideParent->students()->attach($otherSchool['student'], ['relationship' => 'guardian']);

        $this->getJson('/api/students/school-parents')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $parent->id);
        $this->putJson('/api/students/school-parents/'.$outsideParent->id, [
            'first_name' => 'Cross',
            'last_name' => 'School',
            'email' => 'outside.parent@example.test',
        ])->assertNotFound();
        $this->deleteJson('/api/students/school-parents/'.$outsideParent->id)->assertNotFound();

        $this->putJson('/api/students/school-parents/'.$parent->id, [
            'first_name' => 'Updated',
            'last_name' => 'Parent',
            'email' => 'updated.parent@example.test',
            'phone' => null,
        ])->assertOk()->assertJsonPath('data.email', 'updated.parent@example.test');
        $this->assertDatabaseHas('users', ['id' => $parentUser->id, 'email' => 'updated.parent@example.test']);

        $this->deleteJson('/api/students/school-parents/'.$parent->id)
            ->assertOk()
            ->assertJsonPath('message', 'Parent account deleted. Students remain and are now available to link to another parent.');
        $this->assertDatabaseMissing('users', ['id' => $parentUser->id]);
        $this->assertDatabaseMissing('parents', ['id' => $parent->id]);
        $this->assertDatabaseHas('students', ['id' => $scenario['student']->id]);
        $this->assertDatabaseMissing('parent_student', ['parent_id' => $parent->id]);
        $this->assertDatabaseMissing('school_user', ['user_id' => $parentUser->id]);
        $this->getJson('/api/students/parent-registration-options')
            ->assertOk()
            ->assertJsonFragment(['id' => $scenario['student']->id]);

        $this->postJson('/api/students/parents', [
            'student_ids' => [$scenario['student']->id],
            'first_name' => 'Replacement',
            'last_name' => 'Parent',
            'email' => 'replacement.parent@example.test',
        ])->assertCreated();
        $replacementParent = StudentParent::query()
            ->whereHas('user', fn (Builder $query) => $query->where('email', 'replacement.parent@example.test'))
            ->firstOrFail();
        $this->assertTrue($replacementParent->students()->whereKey($scenario['student']->id)->exists());

        $this->assertDatabaseHas('account_audit_events', [
            'subject_user_id' => null,
            'subject_email' => '[permanently deleted]',
            'action' => 'account.purged',
        ]);
    }

    public function test_deleting_students_preserves_the_parent_and_remaining_links_and_allows_relink_after_last_child(): void
    {
        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $secondStudent = Student::factory()->for($scenario['school'])->create(['status' => 'active']);
        $replacementStudent = Student::factory()->for($scenario['school'])->create(['status' => 'active']);
        $parentUser = User::factory()->create(['email' => 'relink.parent@example.test']);
        $this->assignRole($parentUser, 'parent', 'Parent');
        $parent = StudentParent::query()->create([
            'user_id' => $parentUser->id,
            'first_name' => 'Relink',
            'last_name' => 'Parent',
        ]);
        $parent->students()->attach($scenario['student'], ['relationship' => 'guardian']);
        $parent->students()->attach($secondStudent, ['relationship' => 'guardian']);

        $this->actingAs($officer, 'sanctum')
            ->deleteJson('/api/students/'.$scenario['student']->id)
            ->assertOk();

        $this->assertDatabaseHas('users', ['id' => $parentUser->id, 'is_active' => true]);
        $this->assertDatabaseHas('parents', ['id' => $parent->id, 'user_id' => $parentUser->id]);
        $this->assertDatabaseMissing('parent_student', [
            'parent_id' => $parent->id,
            'student_id' => $scenario['student']->id,
        ]);
        $this->assertDatabaseHas('parent_student', [
            'parent_id' => $parent->id,
            'student_id' => $secondStudent->id,
        ]);
        $this->getJson('/api/students/school-parents')
            ->assertOk()
            ->assertJsonPath('data.0.id', $parent->id)
            ->assertJsonPath('data.0.students.0.id', $secondStudent->id);

        $this->deleteJson('/api/students/'.$secondStudent->id)->assertOk();
        $this->assertDatabaseHas('users', ['id' => $parentUser->id, 'is_active' => true]);
        $this->assertDatabaseHas('parents', ['id' => $parent->id, 'user_id' => $parentUser->id]);
        $this->assertDatabaseHas('school_user', [
            'school_id' => $scenario['school']->id,
            'user_id' => $parentUser->id,
            'status' => 'active',
        ]);
        $this->getJson('/api/students/school-parents')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $parent->id)
            ->assertJsonPath('data.0.students', []);

        $otherOfficer = User::factory()->create();
        $this->assignRole($otherOfficer, 'record_officer', 'Record Officer');
        $otherOfficer->schools()->attach($otherSchool['school'], ['position' => 'Record Officer', 'status' => 'active']);
        $this->actingAs($otherOfficer, 'sanctum')
            ->getJson('/api/students/school-parents')
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->postJson('/api/students/school-parents/'.$parent->id.'/students', [
            'student_id' => $otherSchool['student']->id,
        ])->assertNotFound();

        $this->actingAs($officer, 'sanctum');
        $this->postJson('/api/students/school-parents/'.$parent->id.'/students', [
            'student_id' => $replacementStudent->id,
            'relationship' => 'guardian',
        ])->assertOk()->assertJsonPath('data.students.0.id', $replacementStudent->id);
        $this->assertDatabaseHas('parent_student', [
            'parent_id' => $parent->id,
            'student_id' => $replacementStudent->id,
        ]);
        $this->assertDatabaseHas('account_audit_events', [
            'actor_user_id' => $officer->id,
            'subject_user_id' => $parentUser->id,
            'action' => 'parent.student_linked',
        ]);
        $this->postJson('/api/students/school-parents/'.$parent->id.'/students', [
            'student_id' => $replacementStudent->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('student_id');
        $this->postJson('/api/students/school-parents/'.$parent->id.'/students', [
            'student_id' => $otherSchool['student']->id,
        ])->assertNotFound();
    }

    public function test_duplicate_parent_email_is_rejected_without_creating_a_second_parent_or_link(): void
    {
        Mail::fake();
        $scenario = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);
        $existingParentUser = User::factory()->create(['email' => 'existing.parent@example.test']);
        $this->assignRole($existingParentUser, 'parent', 'Parent');
        $existingParent = StudentParent::query()->create([
            'user_id' => $existingParentUser->id,
            'first_name' => 'Existing',
            'last_name' => 'Parent',
        ]);
        $existingParent->students()->attach($scenario['student'], ['relationship' => 'guardian']);

        $this->actingAs($officer, 'sanctum')
            ->postJson('/api/students/parents', [
                'student_ids' => [$scenario['student']->id],
                'first_name' => 'Duplicate',
                'last_name' => 'Parent',
                'email' => 'existing.parent@example.test',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertSame(1, StudentParent::query()->where('user_id', $existingParentUser->id)->count());
        $this->assertSame(1, DB::table('parent_student')->where('parent_id', $existingParent->id)->count());
        Mail::assertNothingSent();
    }

    public function test_parent_registration_rejects_students_already_linked_to_another_parent(): void
    {
        Mail::fake();
        $scenario = $this->createAttendanceScenario();
        $unlinkedStudent = Student::factory()->for($scenario['school'])->create(['status' => 'active']);
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);
        $existingParentUser = User::factory()->create(['email' => 'existing.linked.parent@example.test']);
        $this->assignRole($existingParentUser, 'parent', 'Parent');
        $existingParent = StudentParent::query()->create([
            'user_id' => $existingParentUser->id,
            'first_name' => 'Existing',
            'last_name' => 'Parent',
        ]);
        $existingParent->students()->attach($scenario['student'], ['relationship' => 'guardian']);

        $this->actingAs($officer, 'sanctum')
            ->postJson('/api/students/parents', [
                'student_ids' => [$scenario['student']->id, $unlinkedStudent->id],
                'first_name' => 'Second',
                'last_name' => 'Parent',
                'email' => 'second.parent@example.test',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('student_ids');

        $this->assertDatabaseMissing('users', ['email' => 'second.parent@example.test']);
        $this->assertSame(1, DB::table('parent_student')->where('student_id', $scenario['student']->id)->count());
        $this->assertDatabaseMissing('parent_student', ['student_id' => $unlinkedStudent->id]);
        Mail::assertNothingSent();
    }

    public function test_parent_registration_rejects_cross_school_students_and_client_role_or_scope_fields(): void
    {
        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);
        $payload = [
            'first_name' => 'Scoped',
            'last_name' => 'Parent',
            'email' => 'scoped.parent@example.test',
        ];

        $this->actingAs($officer, 'sanctum')
            ->postJson('/api/students/parents', [...$payload, 'student_ids' => [$otherSchool['student']->id]])
            ->assertNotFound();
        $this->postJson('/api/students/parents', [
            ...$payload,
            'student_ids' => [$scenario['student']->id],
            'school_id' => $scenario['school']->id,
            'role' => 'director',
        ])->assertUnprocessable()->assertJsonValidationErrors(['school_id', 'role']);

        $this->assertDatabaseMissing('users', ['email' => 'scoped.parent@example.test']);
    }

    public function test_non_record_officers_cannot_load_parent_registration_students_or_create_parent_accounts(): void
    {
        $scenario = $this->createAttendanceScenario();
        $parentUser = User::factory()->create();
        $this->assignRole($parentUser, 'parent', 'Parent');

        $this->actingAs($parentUser, 'sanctum')
            ->getJson('/api/students/parent-registration-options')
            ->assertForbidden();
        $this->postJson('/api/students/parents', [
            'student_ids' => [$scenario['student']->id],
            'first_name' => 'Unauthorized',
            'last_name' => 'Parent',
            'email' => 'unauthorized.parent@example.test',
        ])->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'unauthorized.parent@example.test']);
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
        Mail::assertSent(InitialAccountPassword::class, fn (InitialAccountPassword $mail): bool => $mail->hasTo('aster.teacher@example.test')
            && $mail->fullName === 'Aster Teacher'
            && $mail->emailAddress === 'aster.teacher@example.test'
            && $mail->roleName === 'Teacher');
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

    public function test_record_officer_can_manage_teachers_only_at_their_assigned_school(): void
    {
        Mail::fake();
        $scenario = $this->createAttendanceScenario();
        $otherSchool = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $this->actingAs($officer, 'sanctum')
            ->postJson('/api/teachers', [
                'name' => 'Managed Teacher',
                'email' => 'managed.teacher@example.test',
                'first_name' => 'Managed',
                'last_name' => 'Teacher',
                'employee_number' => 'MANAGED-001',
            ])->assertCreated();
        $user = User::query()->where('email', 'managed.teacher@example.test')->firstOrFail();
        $teacher = Teacher::query()->where('user_id', $user->id)->firstOrFail();

        $this->getJson('/api/teachers')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['id' => $teacher->id]);
        $this->putJson('/api/teachers/'.$teacher->id, [
            'name' => 'Updated Teacher',
            'email' => 'updated.teacher@example.test',
            'first_name' => 'Updated',
            'last_name' => 'Teacher',
            'employee_number' => 'MANAGED-002',
            'phone' => '555-0123',
        ])->assertOk()->assertJsonPath('data.employee_number', 'MANAGED-002');

        $outsideUser = User::factory()->create(['email' => 'outside.teacher@example.test']);
        $this->assignRole($outsideUser, 'teacher', 'Teacher');
        $outsideTeacher = Teacher::query()->create([
            'user_id' => $outsideUser->id,
            'school_id' => $otherSchool['school']->id,
            'employee_number' => 'OUTSIDE-001',
            'first_name' => 'Outside',
            'last_name' => 'Teacher',
            'status' => 'active',
        ]);
        $this->putJson('/api/teachers/'.$outsideTeacher->id, [
            'name' => 'Cross School',
            'email' => 'outside.teacher@example.test',
            'first_name' => 'Cross',
            'last_name' => 'School',
            'employee_number' => 'OUTSIDE-001',
        ])->assertNotFound();
        $this->deleteJson('/api/teachers/'.$outsideTeacher->id)->assertNotFound();

        $this->deleteJson('/api/teachers/'.$teacher->id)->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('teachers', ['id' => $teacher->id]);
    }

    public function test_teacher_deletion_purges_linked_assignment_data_and_account(): void
    {
        $scenario = $this->createAttendanceScenario();
        $officer = User::factory()->create();
        $this->assignRole($officer, 'record_officer', 'Record Officer');
        $officer->schools()->attach($scenario['school'], ['position' => 'Record Officer', 'status' => 'active']);

        $this->actingAs($officer, 'sanctum')
            ->deleteJson('/api/teachers/'.$scenario['teacher']->id)
            ->assertOk();

        $this->assertDatabaseMissing('teacher_assignments', [
            'teacher_id' => $scenario['teacher']->id,
        ]);
        $this->assertDatabaseMissing('teachers', ['id' => $scenario['teacher']->id]);
        $this->assertDatabaseMissing('users', ['id' => $scenario['teacher_user']->id]);
    }

    public function test_director_sees_all_authorized_students_across_pages_without_cross_school_exposure(): void
    {
        $schoolA = $this->createAttendanceScenario();
        $schoolB = $this->createAttendanceScenario();
        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $director->schools()->attach($schoolA['school'], ['position' => 'Director', 'status' => 'active']);

        $futureYear = AcademicYear::factory()->for($schoolA['school'])->create([
            'name' => '2028-2029',
            'is_current' => false,
            'status' => 'active',
        ]);
        $futureClass = SchoolClass::factory()->for($schoolA['section']->schoolClass->gradeLevel)->for($futureYear)->create([
            'name' => 'Future Grade',
        ]);
        $futureSection = Section::factory()->for($futureClass)->create(['name' => 'Z']);

        $expectedIds = [(int) $schoolA['student']->id];
        $schoolA['student']->forceFill(['middle_name' => 'Tesfaye'])->save();

        for ($i = 1; $i <= 27; $i++) {
            $student = Student::factory()->for($schoolA['school'])->create([
                'registration_number' => sprintf('DIR-A-%03d', $i),
                'first_name' => $i <= 4 ? 'Same' : 'Student'.$i,
                'last_name' => $i <= 4 ? 'Name' : 'Last'.$i,
                'status' => 'active',
            ]);
            StudentEnrollment::factory()->create([
                'student_id' => $student->id,
                'academic_year_id' => $schoolA['academic_year']->id,
                'school_class_id' => $schoolA['section']->school_class_id,
                'section_id' => $schoolA['section']->id,
                'status' => 'active',
            ]);
            $expectedIds[] = (int) $student->id;
        }

        $futureStudent = Student::factory()->for($schoolA['school'])->create([
            'registration_number' => 'DIR-FUTURE-001',
            'first_name' => 'Future',
            'last_name' => 'Enrolled',
            'status' => 'active',
        ]);
        StudentEnrollment::factory()->create([
            'student_id' => $futureStudent->id,
            'academic_year_id' => $futureYear->id,
            'school_class_id' => $futureClass->id,
            'section_id' => $futureSection->id,
            'status' => 'active',
        ]);
        $expectedIds[] = (int) $futureStudent->id;

        $graduatedStudent = Student::factory()->for($schoolA['school'])->create([
            'registration_number' => 'DIR-GRAD-001',
            'first_name' => 'Graduated',
            'last_name' => 'Unenrolled',
            'status' => 'graduated',
        ]);
        $expectedIds[] = (int) $graduatedStudent->id;

        $outsideStudent = Student::factory()->for($schoolB['school'])->create([
            'registration_number' => 'OUTSIDE-B-001',
            'first_name' => 'Outside',
            'last_name' => 'Student',
            'status' => 'active',
        ]);

        $page1 = $this->actingAs($director, 'sanctum')
            ->getJson('/api/students?per_page=25&page=1')
            ->assertOk()
            ->assertJsonPath('meta.total', 30)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonCount(25, 'data');

        $page2 = $this->actingAs($director, 'sanctum')
            ->getJson('/api/students?per_page=25&page=2')
            ->assertOk()
            ->assertJsonPath('meta.total', 30)
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonCount(5, 'data');

        $returnedIds = collect($page1->json('data'))
            ->merge($page2->json('data'))
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $this->assertCount(30, array_unique($returnedIds));
        sort($expectedIds);
        sort($returnedIds);
        $this->assertSame($expectedIds, $returnedIds);
        $this->assertNotContains((int) $schoolB['student']->id, $returnedIds);
        $this->assertNotContains((int) $outsideStudent->id, $returnedIds);

        // Filters work cleanly without exposing out-of-scope students
        $this->getJson('/api/students?status=graduated')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $graduatedStudent->id);

        $this->getJson('/api/students?academic_year_id='.$futureYear->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $futureStudent->id);

        $this->getJson('/api/students?search='.urlencode('  Tesfaye  '))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $schoolA['student']->id);

        $this->getJson('/api/students?school_id='.$schoolB['school']->id)->assertNotFound();
    }

    public function test_director_with_multiple_authorized_schools_sees_all_authorized_schools_and_excludes_inactive_membership(): void
    {
        $schoolA = $this->createAttendanceScenario();
        $schoolB = $this->createAttendanceScenario();
        $schoolC = $this->createAttendanceScenario();
        $director = User::factory()->create();
        $this->assignRole($director, 'director', 'Director');
        $director->schools()->attach($schoolA['school'], ['position' => 'Director', 'status' => 'active']);
        $director->schools()->attach($schoolB['school'], ['position' => 'Director', 'status' => 'active']);
        $director->schools()->attach($schoolC['school'], ['position' => 'Director', 'status' => 'inactive']);

        $allAuthorized = $this->actingAs($director, 'sanctum')
            ->getJson('/api/students?per_page=25')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $ids = collect($allAuthorized->json('data'))->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $this->assertContains((int) $schoolA['student']->id, $ids);
        $this->assertContains((int) $schoolB['student']->id, $ids);
        $this->assertNotContains((int) $schoolC['student']->id, $ids);

        $this->getJson('/api/students?school_id='.$schoolA['school']->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $schoolA['student']->id);

        $this->getJson('/api/students?school_id='.$schoolC['school']->id)->assertNotFound();
    }
}
