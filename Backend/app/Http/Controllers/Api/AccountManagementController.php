<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AccountAuditEvent;
use App\Models\EducationOfficer;
use App\Models\Role;
use App\Models\School;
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
    /** @var list<string> */
    private const RESTRICTED_ROLES = ['student', 'teacher', 'parent'];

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
        $filters = $request->validate([
            'school_id' => ['sometimes', 'nullable', 'integer', 'exists:schools,id'],
            'role' => ['sometimes', 'nullable', Rule::in($staffRoles)],
            'search' => ['sometimes', 'nullable', 'string', 'max:120'],
        ]);

        $query = User::query()
            ->whereHas('roles', fn (Builder $query) => $query->whereIn('name', $staffRoles))
            ->whereDoesntHave('roles', fn (Builder $query) => $query->whereIn('name', self::RESTRICTED_ROLES))
            ->whereDoesntHave('teacherProfile')
            ->whereDoesntHave('studentProfile')
            ->whereDoesntHave('parentProfile')
            ->with([
                'roles:id,name,label',
                'schools' => fn ($query) => $query->wherePivot('status', 'active'),
                'educationOfficerProfile',
            ]);

        if (isset($filters['school_id'])) {
            $schoolId = (int) $filters['school_id'];
            $query->where(function (Builder $schoolScope) use ($schoolId): void {
                $schoolScope
                    ->whereHas('schools', fn (Builder $schoolQuery) => $schoolQuery
                        ->where('schools.id', $schoolId)
                        ->where('school_user.status', 'active'))
                    ->orWhereHas('educationOfficerProfile', fn (Builder $officerQuery) => $officerQuery
                        ->where('access_level', 'school')
                        ->where('school_id', $schoolId));
            });
        }

        if (isset($filters['role']) && $filters['role'] !== '') {
            $roleName = (string) $filters['role'];
            $query->whereHas('roles', fn (Builder $roleQuery) => $roleQuery->where('name', $roleName));
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $escaped = addcslashes(mb_strtolower($search), '\\%_');
            $query->whereRaw('LOWER(users.name) LIKE ?', ['%'.$escaped.'%']);
        }

        $users = $query
            ->orderBy('name')
            ->get()
            ->map(fn (User $user): array => $this->accountPayload($user))
            ->values();

        return response()->json(['data' => $users]);
    }

    public function audit(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request->user());
        $filters = $request->validate([
            'category' => ['sometimes', 'nullable', Rule::in(['staff', 'all', 'school_records'])],
            'action' => ['sometimes', 'nullable', 'string', 'max:80'],
            'search' => ['sometimes', 'nullable', 'string', 'max:120'],
            'date_from' => ['sometimes', 'nullable', 'date'],
            'date_to' => ['sometimes', 'nullable', 'date', 'after_or_equal:date_from'],
        ]);

        $category = (string) ($filters['category'] ?? 'staff');
        $query = AccountAuditEvent::query()
            ->with(['actor:id,name', 'actor.roles:id,name', 'subject:id,name', 'subject.roles:id,name'])
            ->when(isset($filters['action']) && $filters['action'] !== '', fn (Builder $q) => $q->where('action', $filters['action']))
            ->when(isset($filters['date_from']), fn (Builder $q) => $q->whereDate('created_at', '>=', $filters['date_from']))
            ->when(isset($filters['date_to']), fn (Builder $q) => $q->whereDate('created_at', '<=', $filters['date_to']));

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $escaped = '%'.addcslashes(mb_strtolower($search), '\\%_').'%';
            $query->where(function (Builder $searchQuery) use ($escaped): void {
                $searchQuery
                    ->whereRaw('LOWER(actor_label) LIKE ?', [$escaped])
                    ->orWhereRaw('LOWER(subject_email) LIKE ?', [$escaped])
                    ->orWhereHas('actor', fn (Builder $actorQuery) => $actorQuery->whereRaw('LOWER(name) LIKE ?', [$escaped]))
                    ->orWhereHas('subject', fn (Builder $subjectQuery) => $subjectQuery->whereRaw('LOWER(name) LIKE ?', [$escaped]));
            });
        }

        $schoolNames = School::query()->pluck('name', 'id')->all();
        $regionNames = DB::table('regions')->pluck('name', 'id')->all();

        $events = $query
            ->latest('created_at')
            ->latest('id')
            ->get()
            ->filter(function (AccountAuditEvent $event) use ($category): bool {
                $isRestricted = $this->isRestrictedAccountAuditEvent($event);

                return match ($category) {
                    'school_records' => $isRestricted,
                    'all' => true,
                    default => ! $isRestricted,
                };
            })
            ->take(200)
            ->map(fn (AccountAuditEvent $event): array => $this->auditPayload($event, $schoolNames, $regionNames))
            ->values();

        return response()->json([
            'data' => $events,
            'meta' => [
                'category' => $category,
                'actions' => $this->auditActionCatalog(),
            ],
        ]);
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

            if ($validated['role'] !== 'system_admin') {
                $passwordDelivery->send($user, (string) $validated['role'], $temporaryPassword);
            }

            return $user;
        });

        return response()->json([
            'data' => $this->accountPayload($user),
            'message' => 'Account created. The initial password was sent by email and must be changed on first sign-in.',
        ], 201);
    }

    public function updateAccess(Request $request, User $user): JsonResponse
    {
        $actor = $this->authorizeAdmin($request->user());
        abort_if($actor->is($user), 403, 'You cannot change your own role or access scope.');
        abort_unless($this->isManageableTarget($user), 404);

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
        abort_unless($this->isManageableTarget($user), 404);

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
        abort_unless($this->isManageableTarget($user), 404);

        if ($user->hasRole('system_admin')) {
            $adminCount = Role::query()->where('name', 'system_admin')->firstOrFail()->users()->count();
            if ($adminCount <= 1) {
                throw ValidationException::withMessages(['account' => ['The last System Admin cannot be deleted.']]);
            }
        }

        $deletion->delete($actor, $user);

        return response()->json(['message' => 'Account and all linked data were permanently deleted.']);
    }

    /** @return array<string, mixed> */
    private function validateAccountAccess(Request $request, bool $creating): array
    {
        $role = (string) $request->input('role');
        $requiresSchool = in_array($role, ['record_officer', 'director'], true);
        $requiresEmployeeNumber = $role === 'education_officer';
        $employeeNumberRule = Rule::unique('education_officers', 'employee_number');
        $target = $request->route('user');
        if ($target instanceof User) {
            $profileId = $target->educationOfficerProfile?->id;
            if ($profileId !== null) {
                $employeeNumberRule->ignore($profileId);
            }
        }

        if ($role === 'system_admin' && ($request->filled('school_id') || $request->filled('region_id') || $request->filled('access_level'))) {
            throw ValidationException::withMessages(['role' => ['System Admin accounts cannot be assigned school or regional data scope.']]);
        }

        return $request->validate([
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'email' => [$creating ? 'required' : 'sometimes', 'email', 'max:255', Rule::unique('users', 'email')->ignore($request->route('user')?->id)],
            'role' => ['required', Rule::in($this->allowedRolesForTarget($target instanceof User ? $target : null))],
            'first_name' => ['nullable', 'string', 'max:120'],
            'last_name' => ['nullable', 'string', 'max:120'],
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
        if (in_array($data['role'], ['record_officer', 'director'], true)) {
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

        if ($data['role'] === 'education_officer') {
            EducationOfficer::query()->updateOrCreate(['user_id' => $user->id], [
                'region_id' => $data['access_level'] === 'regional' ? $data['region_id'] : null,
                'school_id' => $data['access_level'] === 'school' ? $schoolId : null,
                'access_level' => $data['access_level'],
                'employee_number' => $data['employee_number'],
            ]);
        }

        return $this->scopeSnapshot($user->fresh(['roles', 'schools', 'educationOfficerProfile']));
    }

    /** @return array<string, mixed> */
    private function scopeSnapshot(User $user): array
    {
        $role = $user->roles->sortBy('name')->value('name');
        $schoolIds = $user->schools
            ->filter(fn (School $school): bool => ($school->pivot?->status ?? 'active') === 'active')
            ->sortBy('id')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
        $officer = $role === 'education_officer' ? $user->educationOfficerProfile : null;

        return [
            'school_ids' => $schoolIds,
            'education_access_level' => $officer?->access_level,
            'region_id' => $officer?->region_id,
            'school_id' => $officer?->school_id ?? ($schoolIds[0] ?? null),
        ];
    }

    /** @return array<string, mixed> */
    private function accountPayload(User $user): array
    {
        $user->loadMissing([
            'roles:id,name,label',
            'schools' => fn ($query) => $query->wherePivot('status', 'active'),
            'educationOfficerProfile',
        ]);

        return [
            'id' => (int) $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_active' => (bool) $user->is_active,
            'roles' => $user->roles->sortBy('name')->pluck('name')->values()->all(),
            'schools' => $user->schools->map(fn (School $school): array => [
                'id' => (int) $school->id,
                'name' => $school->name,
            ])->values()->all(),
            'must_change_password' => (bool) $user->must_change_password,
            'scope' => $this->scopeSnapshot($user),
            'profile' => $this->profilePayload($user),
        ];
    }

    /** @return array{first_name: ?string, last_name: ?string, employee_number: ?string} */
    private function profilePayload(User $user): array
    {
        $role = $user->roles->sortBy('name')->value('name');
        $officer = $role === 'education_officer' ? $user->educationOfficerProfile : null;

        return [
            'first_name' => null,
            'last_name' => null,
            'employee_number' => $officer?->employee_number,
        ];
    }

    private function isManageableTarget(User $user): bool
    {
        if ($user->roles()->whereIn('name', self::RESTRICTED_ROLES)->exists()) {
            return false;
        }
        if ($user->teacherProfile()->exists() || $user->studentProfile()->exists() || $user->parentProfile()->exists()) {
            return false;
        }

        return $user->roles()->whereIn('name', $this->manageableRoles())->exists();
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

    /** @return list<array{value: string, label: string}> */
    private function auditActionCatalog(): array
    {
        return [
            ['value' => 'account.created', 'label' => 'Account created'],
            ['value' => 'account.role_changed', 'label' => 'Role changed'],
            ['value' => 'account.scope_changed', 'label' => 'Access scope changed'],
            ['value' => 'account.activated', 'label' => 'Account activated'],
            ['value' => 'account.deactivated', 'label' => 'Account deactivated'],
            ['value' => 'account.profile_updated', 'label' => 'Profile updated'],
            ['value' => 'account.deleted', 'label' => 'Account deleted'],
            ['value' => 'account.purged', 'label' => 'Account permanently deleted'],
            ['value' => 'parent.student_linked', 'label' => 'Student linked to parent'],
            ['value' => 'student.updated', 'label' => 'Student updated'],
            ['value' => 'student.archived', 'label' => 'Student archived'],
            ['value' => 'student.purged', 'label' => 'Student permanently deleted'],
        ];
    }

    private function isRestrictedAccountAuditEvent(AccountAuditEvent $event): bool
    {
        if (str_starts_with($event->action, 'student.') || str_starts_with($event->action, 'parent.')) {
            return true;
        }

        $newValues = is_array($event->new_values) ? $event->new_values : [];
        if ($event->action === 'account.created' && in_array($newValues['role'] ?? null, self::RESTRICTED_ROLES, true)) {
            return true;
        }

        if (in_array($event->action, ['account.purged', 'account.deleted'], true)) {
            $roles = $newValues['roles'] ?? null;
            if (is_array($roles) && $roles !== [] && array_diff($roles, self::RESTRICTED_ROLES) === []) {
                return true;
            }
        }

        if ($event->action === 'account.profile_updated') {
            $subjectHasRestricted = $event->subject !== null
                && $event->subject->roles->pluck('name')->intersect(self::RESTRICTED_ROLES)->isNotEmpty();
            $actorIsRecordOfficer = $event->actor !== null
                && $event->actor->roles->pluck('name')->contains('record_officer');

            return $subjectHasRestricted || $actorIsRecordOfficer;
        }

        return false;
    }

    /**
     * @param  array<int|string, string>  $schoolNames
     * @param  array<int|string, string>  $regionNames
     * @return array<string, mixed>
     */
    private function auditPayload(AccountAuditEvent $event, array $schoolNames, array $regionNames): array
    {
        $isRestricted = $this->isRestrictedAccountAuditEvent($event);
        $actionLabel = collect($this->auditActionCatalog())->firstWhere('value', $event->action)['label']
            ?? Str::headline(str_replace('.', ' ', $event->action));
        $details = $this->auditDetailRows($event, $schoolNames, $regionNames);
        $summary = collect($details)->map(function (array $detail): string {
            if ($detail['before'] !== null && $detail['after'] !== null) {
                return "{$detail['label']}: {$detail['before']} → {$detail['after']}";
            }

            return "{$detail['label']}: ".($detail['after'] ?? $detail['before'] ?? 'Recorded');
        })->implode(' · ');

        return [
            'id' => (int) $event->id,
            'actor_user_id' => $event->actor_user_id !== null ? (int) $event->actor_user_id : null,
            'actor_label' => $event->actor_label,
            'actor_name' => $event->actor?->name ?? $event->actor_label,
            'subject_user_id' => $event->subject_user_id !== null ? (int) $event->subject_user_id : null,
            'subject_email' => $event->subject_email,
            'subject_name' => $event->subject?->name ?? $event->subject_email,
            'action' => $event->action,
            'action_label' => $actionLabel,
            'category' => $isRestricted ? 'school_records' : 'staff',
            'summary' => $summary !== '' ? $summary : $actionLabel,
            'details' => $details,
            'old_values' => $event->old_values,
            'new_values' => $event->new_values,
            'created_at' => $event->created_at?->toIso8601String(),
            'actor' => $event->actor ? ['id' => (int) $event->actor->id, 'name' => $event->actor->name] : null,
            'subject' => $event->subject ? ['id' => (int) $event->subject->id, 'name' => $event->subject->name] : null,
        ];
    }

    /**
     * @param  array<int|string, string>  $schoolNames
     * @param  array<int|string, string>  $regionNames
     * @return list<array{label: string, before: ?string, after: ?string}>
     */
    private function auditDetailRows(AccountAuditEvent $event, array $schoolNames, array $regionNames): array
    {
        $old = is_array($event->old_values) ? $event->old_values : [];
        $new = is_array($event->new_values) ? $event->new_values : [];
        $rows = [];

        if ($event->action === 'account.created') {
            if (is_string($new['role'] ?? null)) {
                $rows[] = ['label' => 'Role', 'before' => null, 'after' => $this->formatAuditRole($new['role'])];
            }
            $scope = is_array($new['scope'] ?? null) ? $new['scope'] : [];
            if ($scope !== []) {
                $rows[] = ['label' => 'Scope', 'before' => null, 'after' => $this->formatAuditScope($scope, $schoolNames, $regionNames)];
            } elseif (isset($new['school_id'])) {
                $rows[] = ['label' => 'School', 'before' => null, 'after' => $this->formatAuditSchool($new['school_id'], $schoolNames)];
            }
            if (is_array($new['student_ids'] ?? null) && $new['student_ids'] !== []) {
                $rows[] = ['label' => 'Linked students', 'before' => null, 'after' => count($new['student_ids']).' student(s)'];
            }

            return $rows;
        }

        if ($event->action === 'account.role_changed') {
            return [[
                'label' => 'Role',
                'before' => $this->formatAuditValue('roles', $old['roles'] ?? [], $schoolNames, $regionNames),
                'after' => $this->formatAuditValue('roles', $new['roles'] ?? [], $schoolNames, $regionNames),
            ]];
        }

        if ($event->action === 'account.scope_changed') {
            foreach ([
                'school_ids' => 'School access',
                'education_access_level' => 'Access level',
                'region_id' => 'Region',
                'school_id' => 'Assigned school',
            ] as $key => $label) {
                if ($key === 'school_id' && (array_key_exists('school_ids', $old) || array_key_exists('school_ids', $new))) {
                    continue;
                }
                $oldVal = $old[$key] ?? null;
                $newVal = $new[$key] ?? null;
                if ($oldVal !== $newVal) {
                    $rows[] = [
                        'label' => $label,
                        'before' => $this->formatAuditValue($key, $oldVal, $schoolNames, $regionNames),
                        'after' => $this->formatAuditValue($key, $newVal, $schoolNames, $regionNames),
                    ];
                }
            }

            return $rows;
        }

        if (in_array($event->action, ['account.activated', 'account.deactivated'], true)) {
            return [[
                'label' => 'Account status',
                'before' => ($old['is_active'] ?? null) === true ? 'Active' : 'Inactive',
                'after' => ($new['is_active'] ?? null) === true ? 'Active' : 'Inactive',
            ]];
        }

        $fieldLabels = [
            'name' => 'Name',
            'email' => 'Email',
            'first_name' => 'First name',
            'middle_name' => 'Middle name',
            'last_name' => 'Last name',
            'employee_number' => 'Employee number',
            'phone' => 'Phone',
            'date_of_birth' => 'Date of birth',
            'gender' => 'Gender',
            'status' => 'Status',
            'roles' => 'Roles removed',
            'school_id' => 'School',
            'student_id' => 'Student ID',
        ];
        foreach (array_unique([...array_keys($old), ...array_keys($new)]) as $key) {
            $oldVal = $old[$key] ?? null;
            $newVal = $new[$key] ?? null;
            if ($oldVal === $newVal) {
                continue;
            }
            $rows[] = [
                'label' => $fieldLabels[$key] ?? Str::headline((string) $key),
                'before' => array_key_exists($key, $old) ? $this->formatAuditValue((string) $key, $oldVal, $schoolNames, $regionNames) : null,
                'after' => array_key_exists($key, $new) ? $this->formatAuditValue((string) $key, $newVal, $schoolNames, $regionNames) : null,
            ];
        }

        return $rows;
    }

    /**
     * @param  array<int|string, string>  $schoolNames
     * @param  array<int|string, string>  $regionNames
     */
    private function formatAuditValue(string $key, mixed $value, array $schoolNames, array $regionNames): string
    {
        if ($value === null || $value === '') {
            return 'None';
        }
        if ($key === 'roles' && is_array($value)) {
            return $value === [] ? 'None' : implode(', ', array_map(fn ($r): string => $this->formatAuditRole((string) $r), $value));
        }
        if ($key === 'school_ids' && is_array($value)) {
            return $value === [] ? 'None' : implode(', ', array_map(fn ($id): string => $this->formatAuditSchool($id, $schoolNames), $value));
        }
        if ($key === 'school_id') {
            return $this->formatAuditSchool($value, $schoolNames);
        }
        if ($key === 'region_id') {
            return $regionNames[$value] ?? $regionNames[(int) $value] ?? 'Region '.$value;
        }
        if ($key === 'education_access_level') {
            return Str::headline((string) $value);
        }
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        return is_array($value) ? implode(', ', array_map(strval(...), $value)) : (string) $value;
    }

    private function formatAuditRole(string $role): string
    {
        return Str::headline(str_replace('_', ' ', $role));
    }

    /** @param array<int|string, string> $schoolNames */
    private function formatAuditSchool(mixed $id, array $schoolNames): string
    {
        return $schoolNames[$id] ?? $schoolNames[(int) $id] ?? 'School '.$id;
    }

    /**
     * @param  array<string, mixed>  $scope
     * @param  array<int|string, string>  $schoolNames
     * @param  array<int|string, string>  $regionNames
     */
    private function formatAuditScope(array $scope, array $schoolNames, array $regionNames): string
    {
        $level = $scope['education_access_level'] ?? null;
        if ($level === 'global') {
            return 'Global education access';
        }
        if ($level === 'regional') {
            return 'Regional — '.$this->formatAuditValue('region_id', $scope['region_id'] ?? null, $schoolNames, $regionNames);
        }
        if ($level === 'school') {
            return 'School — '.$this->formatAuditSchool($scope['school_id'] ?? null, $schoolNames);
        }
        $schoolIds = $scope['school_ids'] ?? null;
        if (is_array($schoolIds) && $schoolIds !== []) {
            return $this->formatAuditValue('school_ids', $schoolIds, $schoolNames, $regionNames);
        }
        if (($scope['school_id'] ?? null) !== null) {
            return $this->formatAuditSchool($scope['school_id'], $schoolNames);
        }

        return 'No school or regional scope';
    }

    /** @return list<string> */
    private function manageableRoles(): array
    {
        return ['system_admin', 'record_officer', 'director', 'education_officer'];
    }

    /** @return list<string> */
    private function assignableRoles(): array
    {
        $roles = ['record_officer', 'director', 'education_officer'];
        if ((bool) config('services.ems.allow_peer_system_admin_creation', false)) {
            array_unshift($roles, 'system_admin');
        }

        return $roles;
    }

    /** @return list<string> */
    private function allowedRolesForTarget(?User $target): array
    {
        $roles = $this->assignableRoles();
        if ($target !== null && $target->hasRole('system_admin') && ! in_array('system_admin', $roles, true)) {
            array_unshift($roles, 'system_admin');
        }

        return $roles;
    }
}
