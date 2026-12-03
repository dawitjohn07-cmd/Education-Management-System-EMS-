<?php

namespace Tests\Feature\Auth;

use App\Mail\InitialAccountPassword;
use App\Models\AccountAuditEvent;
use App\Models\Role;
use App\Models\School;
use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\EmsAccessControlSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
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

    public function test_password_reset_link_response_does_not_reveal_whether_email_exists_and_valid_token_resets_password(): void
    {
        Notification::fake();
        $user = User::factory()->create([
            'email' => 'recovery@example.test',
            'must_change_password' => true,
            'temporary_password' => 'Temporary recovery password 2026',
        ]);

        $knownEmailResponse = $this->postJson('/api/auth/password/forgot', ['email' => $user->email])
            ->assertAccepted();
        $unknownEmailResponse = $this->postJson('/api/auth/password/forgot', ['email' => 'unknown@example.test'])
            ->assertAccepted();

        $this->assertSame($knownEmailResponse->json('message'), $unknownEmailResponse->json('message'));
        Notification::assertSentTo($user, ResetPassword::class);
        $notification = Notification::sent($user, ResetPassword::class)->first();
        $this->assertInstanceOf(ResetPassword::class, $notification);
        $mail = $notification->toMail($user);
        $this->assertSame('http://localhost:4200/reset-password', explode('?', $mail->actionUrl, 2)[0]);

        parse_str((string) parse_url($mail->actionUrl, PHP_URL_QUERY), $query);
        $this->assertSame($user->email, $query['email'] ?? null);
        $this->assertSame($notification->token, $query['token'] ?? null);

        $this->postJson('/api/auth/password/reset', [
            'email' => $user->email,
            'token' => $notification->token,
            'password' => 'Recovered password 2026',
            'password_confirmation' => 'Recovered password 2026',
        ])->assertOk()->assertJsonPath('message', 'Password reset successfully.');

        $this->assertTrue(Hash::check('Recovered password 2026', $user->fresh()->password));
        $this->assertFalse($user->fresh()->must_change_password);
        $this->assertNull($user->fresh()->temporary_password);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_password_reset_rejects_an_invalid_token_without_changing_the_password(): void
    {
        $user = User::factory()->create(['password' => 'Current password 123']);

        $this->postJson('/api/auth/password/reset', [
            'email' => $user->email,
            'token' => 'invalid-reset-token',
            'password' => 'Recovered password 2026',
            'password_confirmation' => 'Recovered password 2026',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertTrue(Hash::check('Current password 123', $user->fresh()->password));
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
