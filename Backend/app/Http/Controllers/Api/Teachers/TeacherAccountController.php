<?php

namespace App\Http\Controllers\Api\Teachers;

use App\Http\Controllers\Controller;
use App\Models\AccountAuditEvent;
use App\Models\Role;
use App\Models\Teacher;
use App\Models\User;
use App\Services\InitialAccountPasswordDelivery;
use App\Services\UserDeletionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TeacherAccountController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->hasRole('record_officer') && $actor->hasPermissionTo('teachers.manage'), 403);

        $schoolId = $this->assignedSchoolId($actor);
        $teachers = Teacher::query()
            ->where('school_id', $schoolId)
            ->whereHas('user.roles', fn ($query) => $query->where('name', 'teacher'))
            ->whereDoesntHave('user.roles', fn ($query) => $query->where('name', '!=', 'teacher'))
            ->with('user:id,name,email,is_active,must_change_password')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get()
            ->map(fn (Teacher $teacher): array => [
                'id' => (int) $teacher->id,
                'user_id' => (int) $teacher->user_id,
                'name' => $teacher->user?->name ?? trim($teacher->first_name.' '.$teacher->last_name),
                'email' => $teacher->user?->email,
                'first_name' => $teacher->first_name,
                'last_name' => $teacher->last_name,
                'employee_number' => $teacher->employee_number,
                'phone' => $teacher->phone,
                'status' => $teacher->status,
                'is_active' => (bool) ($teacher->user?->is_active ?? false),
                'must_change_password' => (bool) ($teacher->user?->must_change_password ?? false),
            ]);

        return response()->json(['data' => $teachers]);
    }

    public function store(Request $request, InitialAccountPasswordDelivery $passwordDelivery): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->hasRole('record_officer') && $actor->hasPermissionTo('teachers.create'), 403);

        $schoolIds = $actor->schools()->wherePivot('status', 'active')->pluck('schools.id');
        abort_unless($schoolIds->count() === 1, 403, 'Your account must have exactly one active school assignment.');
        $schoolId = (int) $schoolIds->first();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'first_name' => ['required', 'string', 'max:120'],
            'last_name' => ['required', 'string', 'max:120'],
            'employee_number' => [
                'required',
                'string',
                'max:80',
                Rule::unique('teachers', 'employee_number')->where('school_id', $schoolId),
            ],
            'phone' => ['nullable', 'string', 'max:40'],
            'role' => ['prohibited'],
            'roles' => ['prohibited'],
            'school_id' => ['prohibited'],
            'school_ids' => ['prohibited'],
            'region_id' => ['prohibited'],
            'access_level' => ['prohibited'],
        ]);

        $temporaryPassword = Str::password(32);
        $teacherUser = DB::transaction(function () use ($actor, $passwordDelivery, $schoolId, $temporaryPassword, $validated): User {
            $user = User::query()->create([
                'name' => $validated['name'],
                'email' => mb_strtolower($validated['email']),
                'password' => $temporaryPassword,
                'temporary_password' => null,
                'is_active' => true,
                'must_change_password' => true,
            ]);
            $user->roles()->attach(Role::query()->where('name', 'teacher')->firstOrFail());
            Teacher::query()->create([
                'user_id' => $user->id,
                'school_id' => $schoolId,
                'employee_number' => $validated['employee_number'],
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'phone' => $validated['phone'] ?? null,
                'status' => 'active',
            ]);
            $user->schools()->attach($schoolId, ['position' => 'Teacher', 'status' => 'active']);
            AccountAuditEvent::query()->create([
                'actor_user_id' => $actor->id,
                'actor_label' => $actor->email,
                'subject_user_id' => $user->id,
                'subject_email' => $user->email,
                'action' => 'account.created',
                'new_values' => [
                    'role' => 'teacher',
                    'scope' => ['school_ids' => [$schoolId], 'school_id' => $schoolId],
                ],
            ]);

            $passwordDelivery->send($user, 'teacher', $temporaryPassword);

            return $user;
        });

        return response()->json([
            'data' => [
                'id' => (int) $teacherUser->id,
                'name' => $teacherUser->name,
                'email' => $teacherUser->email,
                'school_id' => $schoolId,
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'employee_number' => $validated['employee_number'],
                'phone' => $validated['phone'] ?? null,
                'must_change_password' => true,
            ],
            'message' => 'Teacher account created. The initial password was emailed directly to the teacher.',
        ], 201);
    }

    public function update(Request $request, Teacher $teacher): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->hasRole('record_officer') && $actor->hasPermissionTo('teachers.manage'), 403);

        $schoolId = $this->assignedSchoolId($actor);
        abort_unless((int) $teacher->school_id === $schoolId, 404);
        $user = $teacher->user()->firstOrFail();
        abort_unless($user->hasRole('teacher') && $user->roles()->count() === 1, 404);

        $email = $request->input('email');
        if (is_string($email)) {
            $request->merge(['email' => mb_strtolower(trim($email))]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'first_name' => ['required', 'string', 'max:120'],
            'last_name' => ['required', 'string', 'max:120'],
            'employee_number' => [
                'required',
                'string',
                'max:80',
                Rule::unique('teachers', 'employee_number')->where('school_id', $schoolId)->ignore($teacher->id),
            ],
            'phone' => ['nullable', 'string', 'max:40'],
            'role' => ['prohibited'],
            'roles' => ['prohibited'],
            'school_id' => ['prohibited'],
            'school_ids' => ['prohibited'],
            'region_id' => ['prohibited'],
            'access_level' => ['prohibited'],
            'is_active' => ['prohibited'],
            'status' => ['prohibited'],
        ]);

        DB::transaction(function () use ($actor, $teacher, $user, $validated): void {
            $oldValues = [
                'name' => $user->name,
                'email' => $user->email,
                'first_name' => $teacher->first_name,
                'last_name' => $teacher->last_name,
                'employee_number' => $teacher->employee_number,
                'phone' => $teacher->phone,
            ];
            $user->forceFill([
                'name' => $validated['name'],
                'email' => $validated['email'],
            ])->save();
            $teacher->fill([
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'employee_number' => $validated['employee_number'],
                'phone' => $validated['phone'] ?? null,
            ])->save();

            AccountAuditEvent::query()->create([
                'actor_user_id' => $actor->id,
                'actor_label' => $actor->email,
                'subject_user_id' => $user->id,
                'subject_email' => $user->email,
                'action' => 'account.profile_updated',
                'old_values' => $oldValues,
                'new_values' => $validated,
            ]);
        });

        return response()->json([
            'data' => [
                'id' => (int) $teacher->id,
                'user_id' => (int) $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'first_name' => $teacher->first_name,
                'last_name' => $teacher->last_name,
                'employee_number' => $teacher->employee_number,
                'phone' => $teacher->phone,
                'is_active' => (bool) $user->is_active,
            ],
            'message' => 'Teacher account details updated and recorded.',
        ]);
    }

    public function destroy(Request $request, Teacher $teacher, UserDeletionService $deletion): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->hasRole('record_officer') && $actor->hasPermissionTo('teachers.manage'), 403);

        $schoolId = $this->assignedSchoolId($actor);
        abort_unless((int) $teacher->school_id === $schoolId, 404);
        $user = $teacher->user()->firstOrFail();
        abort_unless($user->hasRole('teacher') && $user->roles()->count() === 1, 404);

        $deletion->delete($actor, $user);

        return response()->json(['message' => 'Teacher account and all linked data were permanently deleted.']);
    }

    private function assignedSchoolId(User $actor): int
    {
        $schoolIds = $actor->schools()->wherePivot('status', 'active')->pluck('schools.id');
        abort_unless($schoolIds->count() === 1, 403, 'Your account must have exactly one active school assignment.');

        return (int) $schoolIds->first();
    }
}
