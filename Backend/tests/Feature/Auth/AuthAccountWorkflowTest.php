<?php

namespace Tests\Feature\Auth;

use App\Mail\InitialAccountPassword;
use App\Mail\PasswordResetOtpMail;
use App\Models\AccountAuditEvent;
use App\Models\EducationOfficer;
use App\Models\Role;
use App\Models\School;
use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\EmsAccessControlSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthAccountWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    public function test_profile_and_password_changes_require_authentication(): void
    {
        $this->putJson('/api/auth/profile', [])->assertUnauthorized();
        $this->putJson('/api/auth/password', [])->assertUnauthorized();
    }

    public function test_local_frontend_login_starts_a_session_and_preserves_first_login_requirement(): void
    {
        $user = User::factory()->create([
            'password' => 'Temporary test password 2026',
            'must_change_password' => true,
        ]);

        $this->withHeaders([
            'Origin' => 'http://localhost:4200',
            'Referer' => 'http://localhost:4200/login',
        ])->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'Temporary test password 2026',
        ])->assertOk()->assertJsonPath('data.must_change_password', true);

        $this->getJson('/api/auth/me')->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.must_change_password', true);
    }

    public function test_public_auth_routes_share_a_six_request_rate_limit(): void
    {
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('cache.limiter'));

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/auth/password/forgot', ['email' => 'not-an-email'])
                ->assertUnprocessable();
        }

        $this->postJson('/api/auth/password/reset', [])->assertUnprocessable();

        $this->postJson('/api/auth/password/forgot', ['email' => 'not-an-email'])
            ->assertTooManyRequests();
    }

    public function test_user_updates_only_their_own_profile_after_confirming_password(): void
    {
        Notification::fake();
        $user = User::factory()->create([
            'name' => 'Original Name',
            'email' => 'profile-before@example.test',
            'password' => 'Current password 123',
        ]);
        $this->actingAs($user, 'sanctum')->putJson('/api/auth/profile', [
            'name' => 'Updated Name',
            'email' => 'profile-after@example.test',
            'current_password' => 'Current password 123',
            'is_active' => false,
            'roles' => ['director'],
        ])->assertOk()
            ->assertJsonPath('data.name', 'Updated Name')
            ->assertJsonPath('data.email', 'profile-after@example.test')
            ->assertJsonMissingPath('data.password');

        $user->refresh();
        $this->assertNull($user->email_verified_at);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('Current password 123', $user->password));
        $this->assertSame(0, $user->roles()->count());
        Notification::assertSentTo($user, VerifyEmail::class);
        $verification = Notification::sent($user, VerifyEmail::class)->first();
        $this->assertInstanceOf(VerifyEmail::class, $verification);
        $verificationMail = $verification->toMail($user);
        $this->assertStringContainsString('/api/auth/email/verify/'.$user->id.'/', $verificationMail->actionUrl);

        $verificationPath = parse_url($verificationMail->actionUrl, PHP_URL_PATH);
        $verificationQuery = parse_url($verificationMail->actionUrl, PHP_URL_QUERY);
        $this->get($verificationPath.'?'.$verificationQuery)
            ->assertRedirect(rtrim((string) config('services.ems.frontend_url'), '/').'/login?emailVerified=1');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_user_cannot_change_profile_with_an_incorrect_current_password(): void
    {
        $user = User::factory()->create([
            'name' => 'Original Name',
            'email' => 'profile-locked@example.test',
            'password' => 'Current password 123',
        ]);

        $this->actingAs($user, 'sanctum')->putJson('/api/auth/profile', [
            'name' => 'Changed Name',
            'email' => 'profile-changed@example.test',
            'current_password' => 'wrong password',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Original Name',
            'email' => 'profile-locked@example.test',
        ]);
    }

    public function test_user_can_resend_verification_for_their_own_email(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $this->actingAs($user, 'sanctum')->postJson('/api/auth/email/verification-notification')
            ->assertAccepted()
            ->assertJsonPath('message', 'A verification link has been sent to your email address.');

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_user_changes_password_after_confirming_the_current_password(): void
    {
        $user = User::factory()->create(['password' => 'Current password 123']);
        $previousRememberToken = $user->remember_token;

        $this->actingAs($user, 'sanctum')->putJson('/api/auth/password', [
            'current_password' => 'Current password 123',
            'password' => 'A stronger password 2026',
            'password_confirmation' => 'A stronger password 2026',
        ])->assertOk()->assertJsonPath('message', 'Password changed successfully.');

        $this->assertTrue(Hash::check('A stronger password 2026', $user->fresh()->password));
        $this->assertFalse(Hash::check('Current password 123', $user->fresh()->password));
        $this->assertNotSame($previousRememberToken, $user->fresh()->remember_token);
    }

    public function test_password_reset_otp_response_is_generic_never_exposes_code_and_valid_otp_resets_password_once(): void
    {
        Mail::fake();
        $user = User::factory()->create([
            'email' => 'recovery@example.test',
            'password' => 'Original password 2026',
            'must_change_password' => true,
            'temporary_password' => 'Temporary recovery password 2026',
            'is_active' => true,
        ]);
        $inactiveUser = User::factory()->create([
            'email' => 'inactive.recovery@example.test',
            'is_active' => false,
        ]);
        DB::table('sessions')->insert([
            'id' => 'existing-recovery-session',
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => 'serialized',
            'last_activity' => now()->timestamp,
        ]);

        $knownEmailResponse = $this->postJson('/api/auth/password/forgot', ['email' => 'RECOVERY@example.test'])
            ->assertAccepted();
        $unknownEmailResponse = $this->postJson('/api/auth/password/forgot', ['email' => 'unknown@example.test'])
            ->assertAccepted();
        $inactiveEmailResponse = $this->postJson('/api/auth/password/forgot', ['email' => $inactiveUser->email])
            ->assertAccepted();

        $this->assertSame($knownEmailResponse->json('message'), $unknownEmailResponse->json('message'));
        $this->assertSame($knownEmailResponse->json('message'), $inactiveEmailResponse->json('message'));
        $this->assertSame(['message'], array_keys($knownEmailResponse->json()));

        $otpCode = null;
        Mail::assertSent(PasswordResetOtpMail::class, 1);
        Mail::assertSent(PasswordResetOtpMail::class, function (PasswordResetOtpMail $mail) use ($user, &$otpCode): bool {
            $otpCode = $mail->otpCode;

            return $mail->hasTo($user->email)
                && $mail->fullName === $user->name
                && preg_match('/^\d{6}$/', $mail->otpCode) === 1
                && $mail->expiresInMinutes === 10;
        });
        $this->assertNotNull($otpCode);
        $this->assertStringNotContainsString((string) $otpCode, $knownEmailResponse->getContent());

        // Stored OTP must be hashed, never plaintext
        $storedToken = DB::table('password_reset_tokens')->where('email', $user->email)->value('token');
        $this->assertNotNull($storedToken);
        $this->assertNotSame($otpCode, $storedToken);
        $this->assertTrue(Hash::check((string) $otpCode, (string) $storedToken));

        $previousRememberToken = $user->remember_token;

        $this->postJson('/api/auth/password/reset', [
            'email' => 'RECOVERY@example.test',
            'otp' => $otpCode,
            'password' => 'Recovered password 2026',
            'password_confirmation' => 'Recovered password 2026',
        ])->assertOk()->assertJsonPath('message', 'Password reset successfully.');

        $freshUser = $user->fresh();
        $this->assertTrue(Hash::check('Recovered password 2026', $freshUser->password));
        $this->assertFalse($freshUser->must_change_password);
        $this->assertNull($freshUser->temporary_password);
        $this->assertNotSame($previousRememberToken, $freshUser->remember_token);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        $this->assertDatabaseMissing('sessions', ['id' => 'existing-recovery-session']);

        // Reusing the same OTP must be rejected
        $this->postJson('/api/auth/password/reset', [
            'email' => $user->email,
            'otp' => $otpCode,
            'password' => 'Another password 2026!',
            'password_confirmation' => 'Another password 2026!',
        ])->assertUnprocessable()->assertJsonValidationErrors('otp');

        $this->assertTrue(Hash::check('Recovered password 2026', $user->fresh()->password));
    }

    public function test_password_reset_rejects_invalid_and_cross_account_otps_without_changing_password(): void
    {
        Mail::fake();
        $userA = User::factory()->create(['email' => 'user-a@example.test', 'password' => 'Current password A 123']);
        $userB = User::factory()->create(['email' => 'user-b@example.test', 'password' => 'Current password B 123']);

        $this->postJson('/api/auth/password/forgot', ['email' => $userA->email])->assertAccepted();

        $codeForA = null;
        Mail::assertSent(PasswordResetOtpMail::class, function (PasswordResetOtpMail $mail) use (&$codeForA): bool {
            $codeForA = $mail->otpCode;

            return true;
        });

        $wrongCode = $codeForA === '123456' ? '654321' : '123456';

        // Wrong 6-digit OTP
        $this->postJson('/api/auth/password/reset', [
            'email' => $userA->email,
            'otp' => $wrongCode,
            'password' => 'Recovered password 2026',
            'password_confirmation' => 'Recovered password 2026',
        ])->assertUnprocessable()->assertJsonValidationErrors('otp');

        // Valid OTP for User A cannot reset User B
        $this->postJson('/api/auth/password/reset', [
            'email' => $userB->email,
            'otp' => $codeForA,
            'password' => 'Recovered password 2026',
            'password_confirmation' => 'Recovered password 2026',
        ])->assertUnprocessable()->assertJsonValidationErrors('otp');

        // Malformed OTP format rejected
        $this->postJson('/api/auth/password/reset', [
            'email' => $userA->email,
            'otp' => 'invalid-token',
            'password' => 'Recovered password 2026',
            'password_confirmation' => 'Recovered password 2026',
        ])->assertUnprocessable()->assertJsonValidationErrors('otp');

        $this->assertTrue(Hash::check('Current password A 123', $userA->fresh()->password));
        $this->assertTrue(Hash::check('Current password B 123', $userB->fresh()->password));
    }

    public function test_password_reset_rejects_expired_otp_and_invalidates_previous_otp_on_new_request(): void
    {
        Mail::fake();
        $user = User::factory()->create([
            'email' => 'expiry.otp@example.test',
            'password' => 'Initial password 2026',
        ]);

        // Request code #1 and let it expire
        $this->postJson('/api/auth/password/forgot', ['email' => $user->email])->assertAccepted();
        $sentCodes = [];
        Mail::assertSent(PasswordResetOtpMail::class, function (PasswordResetOtpMail $mail) use (&$sentCodes): bool {
            $sentCodes[] = $mail->otpCode;

            return true;
        });
        $expiredCode = $sentCodes[0];

        $this->travel(11)->minutes();

        $this->postJson('/api/auth/password/reset', [
            'email' => $user->email,
            'otp' => $expiredCode,
            'password' => 'Expired attempt pass 2026',
            'password_confirmation' => 'Expired attempt pass 2026',
        ])->assertUnprocessable()->assertJsonValidationErrors('otp');
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        $this->assertTrue(Hash::check('Initial password 2026', $user->fresh()->password));

        // Request code #2, then immediately request code #3 — code #2 must be invalidated
        $this->postJson('/api/auth/password/forgot', ['email' => $user->email])->assertAccepted();
        $this->postJson('/api/auth/password/forgot', ['email' => $user->email])->assertAccepted();

        $allMails = Mail::sent(PasswordResetOtpMail::class);
        $this->assertCount(3, $allMails);
        $supersededCode = $allMails[1]->otpCode;
        $latestCode = $allMails[2]->otpCode;

        if ($supersededCode !== $latestCode) {
            $this->postJson('/api/auth/password/reset', [
                'email' => $user->email,
                'otp' => $supersededCode,
                'password' => 'Old code password 2026',
                'password_confirmation' => 'Old code password 2026',
            ])->assertUnprocessable()->assertJsonValidationErrors('otp');
        }

        $this->postJson('/api/auth/password/reset', [
            'email' => $user->email,
            'otp' => $latestCode,
            'password' => 'Latest code password 2026',
            'password_confirmation' => 'Latest code password 2026',
        ])->assertOk();

        $this->assertTrue(Hash::check('Latest code password 2026', $user->fresh()->password));
    }

    public function test_password_reset_otp_rate_limits_code_requests_and_verification_attempts(): void
    {
        Mail::fake();
        $user = User::factory()->create([
            'email' => 'ratelimit.otp@example.test',
            'password' => 'Protected password 2026',
        ]);

        // 3 OTP requests within 10 minutes succeed; 4th is rate-limited (429) even outside the 1-minute route throttle
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/auth/password/forgot', ['email' => $user->email])->assertAccepted();
        }
        $this->travel(2)->minutes();
        $this->postJson('/api/auth/password/forgot', ['email' => $user->email])->assertTooManyRequests();
        Mail::assertSent(PasswordResetOtpMail::class, 3);

        $latestCode = Mail::sent(PasswordResetOtpMail::class)->last()->otpCode;
        $wrongCode = $latestCode === '111111' ? '222222' : '111111';

        // 5 failed OTP verification attempts invalidate the code and trigger verification rate limiting (429)
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/auth/password/reset', [
                'email' => $user->email,
                'otp' => $wrongCode,
                'password' => 'Attempted password 2026',
                'password_confirmation' => 'Attempted password 2026',
            ])->assertUnprocessable()->assertJsonValidationErrors('otp');
        }

        // Active OTP was burned after 5 failed attempts
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);

        // Even after passing the 1-minute route throttle, the 6th verification attempt returns 429
        $this->travel(2)->minutes();
        $this->postJson('/api/auth/password/reset', [
            'email' => $user->email,
            'otp' => $latestCode,
            'password' => 'Attempted password 2026',
            'password_confirmation' => 'Attempted password 2026',
        ])->assertTooManyRequests();

        $this->assertTrue(Hash::check('Protected password 2026', $user->fresh()->password));
    }

    public function test_system_admin_can_create_school_staff_and_change_role_and_scope_with_audit_events(): void
    {
        $this->seed(EmsAccessControlSeeder::class);
        $admin = $this->createSystemAdmin();
        $firstSchool = School::factory()->create();
        $secondSchool = School::factory()->create();

        $created = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/accounts', [
            'name' => 'Taylor Director',
            'email' => 'taylor.director@example.test',
            'role' => 'director',
            'school_id' => $firstSchool->id,
        ]);
        $this->assertSame(201, $created->status(), $created->getContent());
        $created->assertJsonPath('data.must_change_password', true)
            ->assertJsonPath('data.roles.0', 'director')
            ->assertJsonMissingPath('data.temporary_password');

        $staff = User::query()->where('email', 'taylor.director@example.test')->firstOrFail();
        $staffAccount = collect($this->actingAs($admin, 'sanctum')->getJson('/api/admin/accounts')->assertOk()->json('data'))
            ->firstWhere('id', $staff->id);
        $this->assertArrayNotHasKey('temporary_password', $staffAccount);
        $this->assertTrue($staff->must_change_password);
        $this->assertTrue($admin->hasPermissionTo('accounts.manage'));
        $this->assertFalse($admin->hasPermissionTo('results.view'));
        $this->assertFalse($admin->hasPermissionTo('attendance.review'));
        $this->assertDatabaseHas('school_user', [
            'user_id' => $staff->id,
            'school_id' => $firstSchool->id,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('account_audit_events', [
            'actor_user_id' => $admin->id,
            'subject_user_id' => $staff->id,
            'action' => 'account.created',
        ]);

        $this->putJson('/api/admin/accounts/'.$staff->id.'/access', [
            'role' => 'director',
            'school_id' => $secondSchool->id,
        ])->assertOk();

        $this->assertDatabaseHas('account_audit_events', [
            'actor_user_id' => $admin->id,
            'subject_user_id' => $staff->id,
            'action' => 'account.scope_changed',
        ]);
        $scopeEvent = AccountAuditEvent::query()
            ->where('subject_user_id', $staff->id)
            ->where('action', 'account.scope_changed')
            ->firstOrFail();
        $this->assertSame([(int) $firstSchool->id], $scopeEvent->old_values['school_ids']);
        $this->assertSame([(int) $secondSchool->id], $scopeEvent->new_values['school_ids']);
        $this->assertNotNull($scopeEvent->created_at);
        $this->assertDatabaseHas('school_user', [
            'user_id' => $staff->id,
            'school_id' => $firstSchool->id,
            'status' => 'inactive',
        ]);
        $this->assertDatabaseHas('school_user', [
            'user_id' => $staff->id,
            'school_id' => $secondSchool->id,
            'status' => 'active',
        ]);

        $this->putJson('/api/admin/accounts/'.$staff->id.'/access', [
            'role' => 'record_officer',
            'school_id' => $secondSchool->id,
        ])->assertOk();
        $this->assertDatabaseHas('account_audit_events', [
            'actor_user_id' => $admin->id,
            'subject_user_id' => $staff->id,
            'action' => 'account.role_changed',
        ]);
        $roleEvent = AccountAuditEvent::query()
            ->where('subject_user_id', $staff->id)
            ->where('action', 'account.role_changed')
            ->firstOrFail();
        $this->assertSame(['director'], $roleEvent->old_values['roles']);
        $this->assertSame(['record_officer'], $roleEvent->new_values['roles']);
    }

    public function test_system_admin_cannot_change_own_access_or_use_education_data_routes(): void
    {
        $this->seed(EmsAccessControlSeeder::class);
        $admin = $this->createSystemAdmin();
        $teacherRole = Role::query()->where('name', 'teacher')->firstOrFail();
        $admin->roles()->attach($teacherRole);
        $this->actingAs($admin, 'sanctum');

        $this->getJson('/api/admin/accounts')->assertOk();
        $this->putJson('/api/admin/accounts/'.$admin->id.'/access', ['role' => 'system_admin'])->assertForbidden();
        $this->getJson('/api/students')->assertForbidden();
        $this->getJson('/api/attendance/sessions')->assertForbidden();
        $this->getJson('/api/assessments')->assertForbidden();
        $this->getJson('/api/results/me')->assertForbidden();
    }

    public function test_system_admin_cannot_create_or_manage_teacher_accounts(): void
    {
        Mail::fake();
        $this->seed(EmsAccessControlSeeder::class);
        $admin = $this->createSystemAdmin();
        $school = School::factory()->create();
        $teacher = User::factory()->create(['email' => 'existing.teacher@example.test']);
        $this->assignRole($teacher, 'teacher', 'Teacher');
        $teacher->schools()->attach($school, ['position' => 'Teacher', 'status' => 'active']);
        Teacher::factory()->for($teacher, 'user')->for($school)->create();
        $student = User::factory()->create(['email' => 'existing.student.account@example.test']);
        $this->assignRole($student, 'student', 'Student');
        $parent = User::factory()->create(['email' => 'existing.parent.account@example.test']);
        $this->assignRole($parent, 'parent', 'Parent');
        $this->actingAs($admin, 'sanctum');

        $this->getJson('/api/admin/accounts/options')
            ->assertOk()
            ->assertJsonMissing(['name' => 'teacher']);
        $this->postJson('/api/admin/accounts', [
            'name' => 'Admin-created Teacher',
            'email' => 'admin.teacher@example.test',
            'role' => 'teacher',
            'first_name' => 'Admin',
            'last_name' => 'Teacher',
            'employee_number' => 'ADMIN-TEACHER-001',
            'school_id' => $school->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->assertDatabaseMissing('users', ['email' => 'admin.teacher@example.test']);
        foreach (['student', 'parent'] as $roleName) {
            $this->postJson('/api/admin/accounts', [
                'name' => 'Admin-created '.$roleName,
                'email' => 'admin.'.$roleName.'@example.test',
                'role' => $roleName,
            ])->assertUnprocessable()->assertJsonValidationErrors('role');
            $this->assertDatabaseMissing('users', ['email' => 'admin.'.$roleName.'@example.test']);
        }
        $this->getJson('/api/admin/accounts')
            ->assertOk()
            ->assertJsonMissing(['id' => $teacher->id]);
        $this->putJson('/api/admin/accounts/'.$teacher->id.'/access', ['role' => 'director', 'school_id' => $school->id])
            ->assertNotFound();
        $this->putJson('/api/admin/accounts/'.$teacher->id.'/status', ['is_active' => false])->assertNotFound();
        $this->deleteJson('/api/admin/accounts/'.$teacher->id)->assertNotFound();
        foreach ([$student, $parent] as $restrictedAccount) {
            $this->putJson('/api/admin/accounts/'.$restrictedAccount->id.'/access', ['role' => 'director', 'school_id' => $school->id])
                ->assertNotFound();
            $this->putJson('/api/admin/accounts/'.$restrictedAccount->id.'/status', ['is_active' => false])->assertNotFound();
            $this->deleteJson('/api/admin/accounts/'.$restrictedAccount->id)->assertNotFound();
        }
        $this->postJson('/api/teachers', [
            'name' => 'Admin-route Teacher',
            'email' => 'admin.route.teacher@example.test',
            'first_name' => 'Admin',
            'last_name' => 'Route',
            'employee_number' => 'ADMIN-ROUTE-001',
        ])->assertForbidden();
        $this->getJson('/api/teachers')->assertForbidden();

        $this->postJson('/api/admin/accounts', [
            'name' => 'School Director',
            'email' => 'school.director@example.test',
            'role' => 'director',
            'school_id' => $school->id,
        ])->assertCreated();
        $director = User::query()->where('email', 'school.director@example.test')->firstOrFail();

        $this->putJson('/api/admin/accounts/'.$director->id.'/access', [
            'role' => 'teacher',
            'school_id' => $school->id,
            'first_name' => 'Admin',
            'last_name' => 'Teacher',
            'employee_number' => 'ADMIN-TEACHER-002',
        ])->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->assertTrue($director->fresh()->hasRole('director'));
    }

    public function test_system_admin_accounts_index_filters_by_school_role_and_name_and_excludes_student_teacher_parent(): void
    {
        $this->seed(EmsAccessControlSeeder::class);
        $admin = $this->createSystemAdmin();
        $schoolA = School::factory()->create(['name' => 'Alpha High School']);
        $schoolB = School::factory()->create(['name' => 'Beta High School']);

        $directorA = User::factory()->create(['name' => 'Selam Director', 'email' => 'selam.director@example.test']);
        $this->assignRole($directorA, 'director', 'Director');
        $directorA->schools()->attach($schoolA, ['position' => 'Director', 'status' => 'active']);

        $officerA = User::factory()->create(['name' => 'Dawit Officer', 'email' => 'dawit.officer@example.test']);
        $this->assignRole($officerA, 'record_officer', 'Record Officer');
        $officerA->schools()->attach($schoolA, ['position' => 'Record Officer', 'status' => 'active']);

        $schoolEduOfficer = User::factory()->create(['name' => 'Sara School Officer', 'email' => 'sara.edu@example.test']);
        $this->assignRole($schoolEduOfficer, 'education_officer', 'Education Officer');
        EducationOfficer::query()->create([
            'user_id' => $schoolEduOfficer->id,
            'school_id' => $schoolA->id,
            'access_level' => 'school',
            'employee_number' => 'EO-FILTER-001',
        ]);

        $directorB = User::factory()->create(['name' => 'Mulu Director', 'email' => 'mulu.director@example.test']);
        $this->assignRole($directorB, 'director', 'Director');
        $directorB->schools()->attach($schoolB, ['position' => 'Director', 'status' => 'active']);

        $teacher = User::factory()->create(['name' => 'Selam Teacher', 'email' => 'selam.teacher@example.test']);
        $this->assignRole($teacher, 'teacher', 'Teacher');
        $teacher->schools()->attach($schoolA, ['position' => 'Teacher', 'status' => 'active']);

        $student = User::factory()->create(['name' => 'Selam Student', 'email' => 'selam.student@example.test']);
        $this->assignRole($student, 'student', 'Student');
        $student->schools()->attach($schoolA, ['position' => 'Student', 'status' => 'active']);

        $parent = User::factory()->create(['name' => 'Selam Parent', 'email' => 'selam.parent@example.test']);
        $this->assignRole($parent, 'parent', 'Parent');
        $parent->schools()->attach($schoolA, ['position' => 'Parent', 'status' => 'active']);

        $mixedRoleUser = User::factory()->create(['name' => 'Mixed Staff Teacher', 'email' => 'mixed.teacher@example.test']);
        $this->assignRole($mixedRoleUser, 'director', 'Director');
        $this->assignRole($mixedRoleUser, 'teacher', 'Teacher');
        $mixedRoleUser->schools()->attach($schoolA, ['position' => 'Director', 'status' => 'active']);

        $this->actingAs($admin, 'sanctum');

        $options = $this->getJson('/api/admin/accounts/options')->assertOk();
        $roleNames = collect($options->json('data.roles'))->pluck('name')->all();
        $createRoleNames = collect($options->json('data.create_roles'))->pluck('name')->all();
        $this->assertNotContains('teacher', $roleNames);
        $this->assertNotContains('student', $roleNames);
        $this->assertNotContains('parent', $roleNames);
        $this->assertNotContains('teacher', $createRoleNames);
        $this->assertNotContains('student', $createRoleNames);
        $this->assertNotContains('parent', $createRoleNames);

        // Restricted accounts and mixed teacher/director accounts are never listed or manageable
        $allIds = collect($this->getJson('/api/admin/accounts')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains($directorA->id, $allIds);
        $this->assertContains($officerA->id, $allIds);
        $this->assertContains($schoolEduOfficer->id, $allIds);
        $this->assertContains($directorB->id, $allIds);
        $this->assertNotContains($teacher->id, $allIds);
        $this->assertNotContains($student->id, $allIds);
        $this->assertNotContains($parent->id, $allIds);
        $this->assertNotContains($mixedRoleUser->id, $allIds);

        $this->putJson('/api/admin/accounts/'.$mixedRoleUser->id.'/access', ['role' => 'director', 'school_id' => $schoolA->id])->assertNotFound();
        $this->putJson('/api/admin/accounts/'.$mixedRoleUser->id.'/status', ['is_active' => false])->assertNotFound();
        $this->deleteJson('/api/admin/accounts/'.$mixedRoleUser->id)->assertNotFound();

        foreach (['teacher', 'student', 'parent'] as $restrictedRole) {
            $this->getJson('/api/admin/accounts?role='.$restrictedRole)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('role');
        }

        // School filter includes only active staff assigned to School A
        $schoolAIds = collect($this->getJson('/api/admin/accounts?school_id='.$schoolA->id)->assertOk()->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$directorA->id, $officerA->id, $schoolEduOfficer->id], $schoolAIds);

        // Role filter narrows across schools
        $directorIds = collect($this->getJson('/api/admin/accounts?role=director')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains($directorA->id, $directorIds);
        $this->assertContains($directorB->id, $directorIds);
        $this->assertNotContains($officerA->id, $directorIds);

        // Combined school + role + case-insensitive name search
        $combinedIds = collect(
            $this->getJson('/api/admin/accounts?school_id='.$schoolA->id.'&role=director&search=selam')
                ->assertOk()
                ->json('data'),
        )->pluck('id')->all();
        $this->assertSame([$directorA->id], $combinedIds);
    }

    public function test_system_admin_audit_log_enforces_authorization_immutability_filtering_and_readable_details(): void
    {
        $this->seed(EmsAccessControlSeeder::class);
        $admin = $this->createSystemAdmin();
        $schoolA = School::factory()->create(['name' => 'Menelik Secondary']);
        $schoolB = School::factory()->create(['name' => 'Entoto Secondary']);

        // Unauthenticated and non-admin roles cannot read audit logs
        $this->getJson('/api/admin/accounts/audit')->assertUnauthorized();
        foreach (['teacher', 'record_officer', 'director', 'student', 'parent', 'education_officer'] as $roleName) {
            $nonAdmin = User::factory()->create();
            $this->assignRole($nonAdmin, $roleName, ucfirst(str_replace('_', ' ', $roleName)));
            $this->actingAs($nonAdmin, 'sanctum')->getJson('/api/admin/accounts/audit')->assertForbidden();
        }

        // System Admin without accounts.manage permission is also denied
        $unpermittedAdmin = User::factory()->create();
        $adminRole = Role::query()->where('name', 'system_admin')->firstOrFail();
        $adminRole->permissions()->detach();
        $unpermittedAdmin->roles()->attach($adminRole);
        $this->actingAs($unpermittedAdmin, 'sanctum')->getJson('/api/admin/accounts/audit')->assertForbidden();

        // Re-seed role permissions for permitted System Admin
        $this->seed(EmsAccessControlSeeder::class);

        $director = User::factory()->create(['name' => 'Selam Director', 'email' => 'selam.audit@example.test']);
        $this->assignRole($director, 'director', 'Director');
        $recordOfficer = User::factory()->create(['name' => 'Dawit Recorder', 'email' => 'dawit.recorder@example.test']);
        $this->assignRole($recordOfficer, 'record_officer', 'Record Officer');
        $student = User::factory()->create(['name' => 'Abebe Student', 'email' => 'abebe.student@example.test']);
        $this->assignRole($student, 'student', 'Student');
        $teacher = User::factory()->create(['name' => 'Sara Teacher', 'email' => 'sara.teacher@example.test']);
        $this->assignRole($teacher, 'teacher', 'Teacher');

        $staffCreateEvent = AccountAuditEvent::query()->create([
            'actor_user_id' => $admin->id,
            'actor_label' => $admin->email,
            'subject_user_id' => $director->id,
            'subject_email' => $director->email,
            'action' => 'account.created',
            'new_values' => ['role' => 'director', 'scope' => ['school_ids' => [$schoolA->id], 'school_id' => $schoolA->id]],
        ]);
        $staffScopeEvent = AccountAuditEvent::query()->create([
            'actor_user_id' => $admin->id,
            'actor_label' => $admin->email,
            'subject_user_id' => $director->id,
            'subject_email' => $director->email,
            'action' => 'account.scope_changed',
            'old_values' => ['school_ids' => [$schoolA->id]],
            'new_values' => ['school_ids' => [$schoolB->id]],
        ]);
        $studentCreateEvent = AccountAuditEvent::query()->create([
            'actor_user_id' => $recordOfficer->id,
            'actor_label' => $recordOfficer->email,
            'subject_user_id' => $student->id,
            'subject_email' => $student->email,
            'action' => 'account.created',
            'new_values' => ['role' => 'student', 'school_id' => $schoolA->id, 'student_id' => 99],
        ]);
        $teacherCreateEvent = AccountAuditEvent::query()->create([
            'actor_user_id' => $recordOfficer->id,
            'actor_label' => $recordOfficer->email,
            'subject_user_id' => $teacher->id,
            'subject_email' => $teacher->email,
            'action' => 'account.created',
            'new_values' => ['role' => 'teacher', 'scope' => ['school_ids' => [$schoolA->id], 'school_id' => $schoolA->id]],
        ]);

        $this->actingAs($admin, 'sanctum');

        // Immutable ledger: no create/edit/delete audit routes exist
        $this->postJson('/api/admin/accounts/audit', [])->assertMethodNotAllowed();
        $this->putJson('/api/admin/accounts/audit', [])->assertMethodNotAllowed();
        $this->deleteJson('/api/admin/accounts/audit')->assertMethodNotAllowed();
        $this->putJson('/api/admin/accounts/audit/'.$staffCreateEvent->id, [])->assertNotFound();
        $this->deleteJson('/api/admin/accounts/audit/'.$staffCreateEvent->id)->assertNotFound();

        // Default staff & admin view excludes Student/Teacher/Parent historical clutter while preserving DB rows
        $defaultRes = $this->getJson('/api/admin/accounts/audit')->assertOk();
        $defaultIds = collect($defaultRes->json('data'))->pluck('id')->all();
        $this->assertContains($staffCreateEvent->id, $defaultIds);
        $this->assertContains($staffScopeEvent->id, $defaultIds);
        $this->assertNotContains($studentCreateEvent->id, $defaultIds);
        $this->assertNotContains($teacherCreateEvent->id, $defaultIds);

        // Readable server-formatted details resolve school & role names cleanly
        $scopePayload = collect($defaultRes->json('data'))->firstWhere('id', $staffScopeEvent->id);
        $this->assertSame('Access scope changed', $scopePayload['action_label']);
        $this->assertSame('Selam Director', $scopePayload['subject_name']);
        $this->assertStringContainsString('Menelik Secondary', $scopePayload['summary']);
        $this->assertStringContainsString('Entoto Secondary', $scopePayload['summary']);

        // Historical Student/Teacher/Parent creation events remain intact and inspectable via filters
        $this->assertDatabaseHas('account_audit_events', ['id' => $studentCreateEvent->id]);
        $this->assertDatabaseHas('account_audit_events', ['id' => $teacherCreateEvent->id]);

        $schoolRecordsIds = collect(
            $this->getJson('/api/admin/accounts/audit?category=school_records')->assertOk()->json('data'),
        )->pluck('id')->all();
        $this->assertContains($studentCreateEvent->id, $schoolRecordsIds);
        $this->assertContains($teacherCreateEvent->id, $schoolRecordsIds);
        $this->assertNotContains($staffCreateEvent->id, $schoolRecordsIds);

        // Combined action + search + all category filters
        $filteredIds = collect(
            $this->getJson('/api/admin/accounts/audit?category=all&action=account.created&search=sara.teacher')
                ->assertOk()
                ->json('data'),
        )->pluck('id')->all();
        $this->assertSame([$teacherCreateEvent->id], $filteredIds);
    }

    public function test_system_admin_can_delete_staff_and_purge_linked_data(): void
    {
        $this->seed(EmsAccessControlSeeder::class);
        $admin = $this->createSystemAdmin();
        $staff = User::factory()->create(['email' => 'deletable.staff@example.test']);
        $this->assignRole($staff, 'record_officer', 'Record Officer');
        DB::table('password_reset_tokens')->insert([
            'email' => $staff->email,
            'token' => 'staff-reset-token',
            'created_at' => now(),
        ]);
        DB::table('account_audit_events')->insert([
            'actor_user_id' => $admin->id,
            'actor_label' => $admin->email,
            'subject_user_id' => $staff->id,
            'subject_email' => $staff->email,
            'action' => 'account.created',
            'created_at' => now(),
        ]);

        $this->actingAs($admin, 'sanctum')
            ->deleteJson('/api/admin/accounts/'.$admin->id)
            ->assertForbidden();

        $this->deleteJson('/api/admin/accounts/'.$staff->id)
            ->assertOk();

        $this->assertDatabaseMissing('users', ['id' => $staff->id]);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $staff->email]);
        $this->assertDatabaseMissing('account_audit_events', ['subject_email' => $staff->email]);
        $this->assertDatabaseHas('account_audit_events', [
            'actor_user_id' => $admin->id,
            'subject_user_id' => null,
            'subject_email' => '[permanently deleted]',
            'action' => 'account.purged',
        ]);
    }

    public function test_system_admin_deletion_purges_user_referenced_history(): void
    {
        $this->seed(EmsAccessControlSeeder::class);
        $admin = $this->createSystemAdmin();
        $staff = User::factory()->create(['email' => 'history.staff@example.test']);
        $this->assignRole($staff, 'director', 'Director');
        DB::table('account_audit_events')->insert([
            'actor_user_id' => $staff->id,
            'actor_label' => $staff->email,
            'subject_user_id' => $admin->id,
            'subject_email' => $admin->email,
            'action' => 'account.profile_updated',
            'created_at' => now(),
        ]);

        $this->actingAs($admin, 'sanctum')
            ->deleteJson('/api/admin/accounts/'.$staff->id)
            ->assertOk()
            ->assertJsonPath('message', 'Account and all linked data were permanently deleted.');

        $this->assertDatabaseMissing('users', ['id' => $staff->id]);
        $this->assertDatabaseMissing('account_audit_events', ['actor_user_id' => $staff->id]);
    }

    public function test_public_registration_and_non_admin_account_management_are_denied(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/auth/register', [
            'name' => 'Public User',
            'email' => 'public.user@example.test',
            'password' => 'User selected password 2026',
        ])->assertNotFound();

        $this->actingAs($user, 'sanctum')->getJson('/api/admin/accounts')->assertForbidden();
        $this->postJson('/api/admin/accounts', [
            'name' => 'Injected Director',
            'email' => 'injected.director@example.test',
            'role' => 'director',
        ])->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'injected.director@example.test']);
    }

    public function test_first_login_accounts_must_change_the_temporary_password_before_using_ems_routes(): void
    {
        $user = User::factory()->create([
            'password' => 'Temporary account password 2026',
            'must_change_password' => true,
        ]);
        $this->actingAs($user, 'sanctum');

        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.must_change_password', true);
        $this->getJson('/api/students')->assertStatus(423)->assertJsonPath('code', 'password_change_required');
        $this->putJson('/api/auth/password', [
            'current_password' => 'Temporary account password 2026',
            'password' => 'User selected password 2026',
            'password_confirmation' => 'User selected password 2026',
        ])->assertOk();

        $this->assertFalse($user->fresh()->must_change_password);
        $this->getJson('/api/students')->assertForbidden();
    }

    public function test_initial_password_is_emailed_to_staff_and_never_exposed_to_system_admin(): void
    {
        Mail::fake();
        $this->seed(EmsAccessControlSeeder::class);
        $admin = $this->createSystemAdmin();
        $school = School::factory()->create();

        $created = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/accounts', [
            'name' => 'Pending Officer',
            'email' => 'pending.officer@example.test',
            'role' => 'record_officer',
            'school_id' => $school->id,
        ])->assertCreated()->assertJsonMissingPath('data.temporary_password');

        $staff = User::query()->where('email', 'pending.officer@example.test')->firstOrFail();
        $this->assertNull(DB::table('users')->where('id', $staff->id)->value('temporary_password'));
        $temporaryPassword = null;
        Mail::assertSent(InitialAccountPassword::class, function (InitialAccountPassword $mail) use (&$temporaryPassword): bool {
            $temporaryPassword = $mail->temporaryPassword;

            return $mail->hasTo('pending.officer@example.test')
                && $mail->fullName === 'Pending Officer'
                && $mail->emailAddress === 'pending.officer@example.test'
                && $mail->roleName === 'Record Officer';
        });
        $this->assertNotEmpty($temporaryPassword);
        $this->assertTrue(Hash::check($temporaryPassword, $staff->password));

        $listed = $this->actingAs($admin, 'sanctum')->getJson('/api/admin/accounts')->assertOk();
        $listedStaff = collect($listed->json('data'))->firstWhere('id', $staff->id);
        $this->assertArrayNotHasKey('temporary_password', $listedStaff);

        $this->actingAs($staff, 'sanctum')->putJson('/api/auth/password', [
            'current_password' => $temporaryPassword,
            'password' => 'Teacher selected password 2026',
            'password_confirmation' => 'Teacher selected password 2026',
        ])->assertOk();

        $staff->refresh();
        $this->assertFalse($staff->must_change_password);
        $this->assertNull($staff->temporary_password);
        $this->assertNull(DB::table('users')->where('id', $staff->id)->value('temporary_password'));

        $listed = $this->actingAs($admin, 'sanctum')->getJson('/api/admin/accounts')->assertOk();
        $listedStaff = collect($listed->json('data'))->firstWhere('id', $staff->id);
        $this->assertArrayNotHasKey('temporary_password', $listedStaff);
    }

    public function test_director_record_officer_and_education_officer_receive_role_specific_credential_emails(): void
    {
        Mail::fake();
        $this->seed(EmsAccessControlSeeder::class);
        $admin = $this->createSystemAdmin();
        $school = School::factory()->create();
        $accounts = [
            [
                'name' => 'Dara Director',
                'email' => 'dara.director@example.test',
                'role' => 'director',
                'school_id' => $school->id,
                'label' => 'Director',
            ],
            [
                'name' => 'Rita Officer',
                'email' => 'rita.officer@example.test',
                'role' => 'record_officer',
                'school_id' => $school->id,
                'label' => 'Record Officer',
            ],
            [
                'name' => 'Eden Education',
                'email' => 'eden.education@example.test',
                'role' => 'education_officer',
                'access_level' => 'regional',
                'region_id' => $school->region_id,
                'employee_number' => 'EO-EMAIL-001',
                'label' => 'Education Officer',
            ],
        ];

        foreach ($accounts as $account) {
            $payload = $account;
            unset($payload['label']);
            $this->actingAs($admin, 'sanctum')
                ->postJson('/api/admin/accounts', $payload)
                ->assertCreated();

            Mail::assertSent(InitialAccountPassword::class, fn (InitialAccountPassword $mail): bool => $mail->hasTo($account['email'])
                && $mail->fullName === $account['name']
                && $mail->emailAddress === $account['email']
                && $mail->roleName === $account['label']);
        }

        Mail::assertSent(InitialAccountPassword::class, 3);
    }

    public function test_system_admin_can_deactivate_and_reactivate_staff_accounts_with_audit_and_safety_guards(): void
    {
        $this->seed(EmsAccessControlSeeder::class);
        $admin = $this->createSystemAdmin();
        $school = School::factory()->create();

        $staff = User::factory()->create(['is_active' => true]);
        $this->assignRole($staff, 'record_officer', 'Record Officer');
        $staff->schools()->attach($school, ['position' => 'Record Officer', 'status' => 'active']);

        $this->actingAs($admin, 'sanctum')->putJson('/api/admin/accounts/'.$admin->id.'/status', [
            'is_active' => false,
        ])->assertForbidden();

        $this->actingAs($admin, 'sanctum')->putJson('/api/admin/accounts/'.$staff->id.'/status', [
            'is_active' => false,
        ])->assertOk()->assertJsonPath('data.is_active', false);

        $this->assertFalse($staff->fresh()->is_active);
        $this->assertDatabaseHas('account_audit_events', [
            'actor_user_id' => $admin->id,
            'subject_user_id' => $staff->id,
            'action' => 'account.deactivated',
        ]);

        $this->actingAs($staff->fresh(), 'sanctum')->getJson('/api/students')->assertForbidden()
            ->assertJsonPath('code', 'account_inactive');

        $this->actingAs($admin, 'sanctum')->putJson('/api/admin/accounts/'.$staff->id.'/status', [
            'is_active' => true,
        ])->assertOk()->assertJsonPath('data.is_active', true);
        $this->assertDatabaseHas('account_audit_events', [
            'actor_user_id' => $admin->id,
            'subject_user_id' => $staff->id,
            'action' => 'account.activated',
        ]);

        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/accounts', [
            'name' => 'Unauthorized Peer Admin',
            'email' => 'peer.admin@example.test',
            'role' => 'system_admin',
        ])->assertUnprocessable()->assertJsonValidationErrors('role');
    }

    private function assignRole(User $user, string $roleName, string $label): void
    {
        $role = Role::query()->firstOrCreate(['name' => $roleName], ['label' => $label]);
        $user->roles()->syncWithoutDetaching([$role->id]);
    }

    private function createSystemAdmin(): User
    {
        $user = User::factory()->create();
        $role = Role::query()->where('name', 'system_admin')->firstOrFail();
        $user->roles()->attach($role);

        return $user;
    }
}
