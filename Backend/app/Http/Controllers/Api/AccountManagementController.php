<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AccountAuditEvent;
use App\Models\EducationOfficer;
use App\Models\Role;
use App\Models\School;
use App\Models\Teacher;
use App\Models\User;
use App\Services\InitialAccountPasswordDelivery;
use App\Services\UserDeletionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AccountManagementController extends Controller
{
    public function options(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request->user());

        return response()->json(['data' => [
            'roles' => Role::query()->whereIn('name', $this->manageableRoles())->orderBy('name')->get(['name', 'label']),
            'create_roles' => Role::query()->whereIn('name', $this->assignableRoles())->orderBy('name')->get(['name', 'label']),
            'schools' => School::query()->orderBy('name')->get(['id', 'name', 'region_id']),
            'regions' => DB::table('regions')->orderBy('name')->get(['id', 'name']),
            'allow_peer_system_admin_creation' => (bool) config('services.ems.allow_peer_system_admin_creation', false),
        ]]);
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request->user());
        $staffRoles = $this->manageableRoles();
        $users = User::query()
            ->whereHas('roles', fn (Builder $query) => $query->whereIn('name', $staffRoles))
            ->with(['roles:id,name,label', 'schools' => fn ($query) => $query->wherePivot('status', 'active')])
            ->orderBy('name')
            ->get()
            ->map(fn (User $user): array => [
                'id' => (int) $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_active' => (bool) $user->is_active,
                'roles' => $user->roles->pluck('name')->values(),
                'schools' => $user->schools->map(fn (School $school): array => [
                    'id' => (int) $school->id,
                    'name' => $school->name,
                ])->values(),
                'must_change_password' => (bool) $user->must_change_password,
                'scope' => $this->scopeSnapshot($user),
                'profile' => $this->profilePayload($user),
            ]);

        return response()->json(['data' => $users]);
    }

    public function audit(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request->user());
        $events = AccountAuditEvent::query()
            ->with(['actor:id,name', 'subject:id,name'])
            ->latest('created_at')
            ->limit(100)
            ->get();

        return response()->json(['data' => $events]);
    }

    public function store(Request $request, InitialAccountPasswordDelivery $passwordDelivery): JsonResponse
    {
        $actor = $this->authorizeAdmin($request->user());
        $validated = $this->validateAccountAccess($request, creating: true);
        $temporaryPassword = Str::password(32);

        $user = DB::transaction(function () use ($validated, $temporaryPassword, $actor, $passwordDelivery): User {
            $user = User::query()->create([
                'name' => $validated['name'],
                'email' => mb_strtolower($validated['email']),
                'password' => $temporaryPassword,
                'temporary_password' => null,
                'is_active' => true,
                'must_change_password' => true,
            ]);
            $scope = $this->applyRoleAndScope($user, $validated);

            $this->recordAudit($actor, $user, 'account.created', null, [
                'role' => $validated['role'],
                'scope' => $scope,
            ]);

            $passwordDelivery->send($user, $temporaryPassword);

            return $user;
        });

        return response()->json([
            'data' => $this->accountPayload($user),
            'message' => 'Account created. The initial password was emailed directly to the account holder.',
        ], 201);
    }

    public function updateAccess(Request $request, User $user): JsonResponse
    {
        $actor = $this->authorizeAdmin($request->user());
        abort_if($actor->is($user), 403, 'You cannot change your own role or access scope.');
        abort_unless($user->roles()->whereIn('name', $this->manageableRoles())->exists(), 404);

        $oldRoleNames = $user->roles()->orderBy('name')->pluck('name')->all();
        $oldScope = $this->scopeSnapshot($user);
        $wasSystemAdmin = in_array('system_admin', $oldRoleNames, true);
        if ($wasSystemAdmin && $user->roles()->where('name', 'system_admin')->count() === 1) {
            $adminCount = Role::query()->where('name', 'system_admin')->firstOrFail()->users()->count();
            if ($adminCount <= 1) {
                throw ValidationException::withMessages(['role' => ['The last System Admin cannot be reassigned.']]);
            }
        }

        $validated = $this->validateAccountAccess($request, creating: false);
        DB::transaction(function () use ($actor, $user, $validated, $oldRoleNames, $oldScope): void {
            $newScope = $this->applyRoleAndScope($user, $validated);
            $newRoleNames = [$validated['role']];

            if ($oldRoleNames !== $newRoleNames) {
                $this->recordAudit($actor, $user, 'account.role_changed', ['roles' => $oldRoleNames], ['roles' => $newRoleNames]);
            }

            if ($oldScope !== $newScope) {
                $this->recordAudit($actor, $user, 'account.scope_changed', $oldScope, $newScope);
            }
        });

        return response()->json(['data' => $this->accountPayload($user->fresh()), 'message' => 'Account access updated.']);
    }

    public function updateStatus(Request $request, User $user): JsonResponse
    {
        $actor = $this->authorizeAdmin($request->user());
        abort_if($actor->is($user), 403, 'You cannot change your own account status.');
        abort_unless($user->roles()->whereIn('name', $this->manageableRoles())->exists(), 404);

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);
        $isActive = (bool) $validated['is_active'];
        $previous = (bool) $user->is_active;

        if (! $isActive && $user->hasRole('system_admin')) {
            $activeAdminCount = Role::query()
                ->where('name', 'system_admin')
                ->firstOrFail()
                ->users()
                ->where('users.is_active', true)
                ->count();
            if ($activeAdminCount <= 1) {
                throw ValidationException::withMessages(['is_active' => ['The last active System Admin cannot be deactivated.']]);
            }
        }

        if ($previous !== $isActive) {
            DB::transaction(function () use ($actor, $user, $previous, $isActive): void {
                $user->forceFill([
                    'is_active' => $isActive,
                    'remember_token' => $isActive ? $user->remember_token : Str::random(60),
                ])->save();
                $this->recordAudit(
                    $actor,
                    $user,
                    $isActive ? 'account.activated' : 'account.deactivated',
                    ['is_active' => $previous],
                    ['is_active' => $isActive],
                );
            });
        }

        return response()->json([
            'data' => $this->accountPayload($user->fresh()),
            'message' => $isActive ? 'Account activated.' : 'Account deactivated.',
        ]);
    }

    public function destroy(Request $request, User $user, UserDeletionService $deletion): JsonResponse
    {
        $actor = $this->authorizeAdmin($request->user());
        abort_if($actor->is($user), 403, 'You cannot delete your own account.');
        abort_unless(
            $user->roles()->count() === 1 && $user->roles()->whereIn('name', $this->manageableRoles())->exists(),
            404,
        );

        DB::transaction(function () use ($user, $actor, $deletion): void {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($lockedUser->hasRole('system_admin')) {
                $adminRole = Role::query()->where('name', 'system_admin')->lockForUpdate()->firstOrFail();
                $adminCount = $adminRole->users()->count();
                $activeAdminCount = $adminRole->users()->where('users.is_active', true)->count();
                if ($adminCount <= 1 || ($lockedUser->is_active && $activeAdminCount <= 1)) {
                    throw ValidationException::withMessages([
                        'account' => ['The last System Admin cannot be deleted.'],
                    ]);
                }
            }

            $deletion->delete($actor, $lockedUser);
        });

        return response()->json(['message' => 'Account deleted. Historical records are preserved; accounts referenced by history cannot be deleted.']);
    }

    /** @return array<string, mixed> */
    private function validateAccountAccess(Request $request, bool $creating): array
    {
        $role = (string) $request->input('role');
        $requiresSchool = in_array($role, ['teacher', 'record_officer', 'director'], true);
        $requiresEmployeeNumber = in_array($role, ['teacher', 'education_officer'], true);
        $employeeNumberRule = Rule::unique(
            $role === 'teacher' ? 'teachers' : 'education_officers',
            'employee_number',
        );
        $target = $request->route('user');
        if ($target instanceof User) {
            $profileId = $role === 'teacher' ? $target->teacherProfile?->id : $target->educationOfficerProfile?->id;
            if ($profileId !== null) {
                $employeeNumberRule->ignore($profileId);
            }
        }
        if ($role === 'teacher' && $request->filled('school_id')) {
            $employeeNumberRule->where('school_id', $request->integer('school_id'));
        }

        if ($role === 'system_admin' && ($request->filled('school_id') || $request->filled('region_id') || $request->filled('access_level'))) {
            throw ValidationException::withMessages(['role' => ['System Admin accounts cannot be assigned school or regional data scope.']]);
        }

        return $request->validate([
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'email' => [$creating ? 'required' : 'sometimes', 'email', 'max:255', Rule::unique('users', 'email')->ignore($request->route('user')?->id)],
            'role' => ['required', Rule::in($this->allowedRolesForTarget($target instanceof User ? $target : null))],
            'first_name' => [Rule::requiredIf($role === 'teacher'), 'nullable', 'string', 'max:120'],
            'last_name' => [Rule::requiredIf($role === 'teacher'), 'nullable', 'string', 'max:120'],
            'school_id' => [Rule::requiredIf($requiresSchool || ($role === 'education_officer' && $request->input('access_level') === 'school')), 'nullable', 'integer', 'exists:schools,id'],
            'region_id' => [Rule::requiredIf($role === 'education_officer' && $request->input('access_level') === 'regional'), 'nullable', 'integer', 'exists:regions,id'],
            'access_level' => [Rule::requiredIf($role === 'education_officer'), 'nullable', Rule::in(['global', 'regional', 'school'])],
            'employee_number' => [Rule::requiredIf($requiresEmployeeNumber), 'nullable', 'string', 'max:80', $employeeNumberRule],
        ]);
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function applyRoleAndScope(User $user, array $data): array
    {
        $role = Role::query()->where('name', $data['role'])->firstOrFail();
        $user->roles()->sync([$role->id]);
        $user->schools()->newPivotStatement()->where('user_id', $user->id)->update(['status' => 'inactive', 'updated_at' => now()]);

        $schoolId = null;
        if (in_array($data['role'], ['teacher', 'record_officer', 'director'], true)) {
            $schoolId = (int) $data['school_id'];
        } elseif ($data['role'] === 'education_officer' && ($data['access_level'] ?? null) === 'school') {
            $schoolId = (int) $data['school_id'];
        }

        if ($schoolId !== null) {
            School::query()->findOrFail($schoolId);
            $membership = DB::table('school_user')->where('school_id', $schoolId)->where('user_id', $user->id);
            if ($membership->exists()) {
                $membership->update(['position' => $role->label, 'status' => 'active', 'updated_at' => now()]);
            } else {
                DB::table('school_user')->insert([
                    'school_id' => $schoolId,
                    'user_id' => $user->id,
                    'position' => $role->label,
                    'status' => 'active',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        if ($data['role'] === 'teacher') {
            Teacher::query()->updateOrCreate(['user_id' => $user->id], [
                'school_id' => $schoolId,
                'employee_number' => $data['employee_number'],
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'status' => 'active',
            ]);
        }

        if ($data['role'] === 'education_officer') {
            EducationOfficer::query()->updateOrCreate(['user_id' => $user->id], [
                'region_id' => $data['access_level'] === 'regional' ? $data['region_id'] : null,
                'school_id' => $data['access_level'] === 'school' ? $schoolId : null,
                'access_level' => $data['access_level'],
                'employee_number' => $data['employee_number'],
            ]);
        }

        return $this->scopeSnapshot($user->fresh());
    }

    /** @return array<string, mixed> */
    private function scopeSnapshot(User $user): array
    {
        $role = $user->roles()->orderBy('name')->value('name');
        $schoolIds = $user->schools()->wherePivot('status', 'active')->orderBy('schools.id')->pluck('schools.id')->map(fn ($id): int => (int) $id)->all();
        $teacher = $role === 'teacher' ? $user->teacherProfile : null;
        $officer = $role === 'education_officer' ? $user->educationOfficerProfile : null;

        return [
            'school_ids' => $schoolIds,
            'education_access_level' => $officer?->access_level,
            'region_id' => $officer?->region_id,
            'school_id' => $officer?->school_id ?? $teacher?->school_id ?? ($schoolIds[0] ?? null),
        ];
    }

    /** @return array<string, mixed> */
    private function accountPayload(User $user): array
    {
        return [
            'id' => (int) $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_active' => (bool) $user->is_active,
            'roles' => $user->roles()->orderBy('name')->pluck('name')->all(),
            'scope' => $this->scopeSnapshot($user),
            'profile' => $this->profilePayload($user),
            'must_change_password' => (bool) $user->must_change_password,
        ];
    }

    /** @return array{first_name: ?string, last_name: ?string, employee_number: ?string} */
    private function profilePayload(User $user): array
    {
        $role = $user->roles()->orderBy('name')->value('name');
        $teacher = $role === 'teacher' ? $user->teacherProfile : null;
        $officer = $role === 'education_officer' ? $user->educationOfficerProfile : null;

        return [
            'first_name' => $teacher?->first_name,
            'last_name' => $teacher?->last_name,
            'employee_number' => $teacher?->employee_number ?? $officer?->employee_number,
        ];
    }

    /** @param array<string, mixed>|null $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    private function recordAudit(User $actor, User $subject, string $action, ?array $oldValues, ?array $newValues): void
    {
        AccountAuditEvent::query()->create([
            'actor_user_id' => $actor->id,
            'actor_label' => $actor->email,
            'subject_user_id' => $subject->id,
            'subject_email' => $subject->email,
            'action' => $action,
            'old_values' => $oldValues,
            'new_values' => $newValues,
        ]);
    }

    private function authorizeAdmin(mixed $candidate): User
    {
        abort_unless($candidate instanceof User, 401);
        abort_unless($candidate->hasRole('system_admin') && $candidate->hasPermissionTo('accounts.manage'), 403);

        return $candidate;
    }

    /** @return list<string> */
    private function manageableRoles(): array
    {
        return ['system_admin', 'teacher', 'record_officer', 'director', 'education_officer'];
    }

    /** @return list<string> */
    private function assignableRoles(): array
    {
        $roles = ['teacher', 'record_officer', 'director', 'education_officer'];
        if ((bool) config('services.ems.allow_peer_system_admin_creation', false)) {
            array_unshift($roles, 'system_admin');
        }

        return $roles;
    }

    /** @return list<string> */
    private function allowedRolesForTarget(?User $target): array
    {
        $roles = $this->assignableRoles();
        if ($target?->hasRole('teacher') && ! in_array('teacher', $roles, true)) {
            $roles[] = 'teacher';
        }
        if ($target !== null && $target->hasRole('system_admin') && ! in_array('system_admin', $roles, true)) {
            array_unshift($roles, 'system_admin');
        }

        return $roles;
    }
}
