<?php

namespace App\Http\Controllers\Api\Teachers;

use App\Http\Controllers\Controller;
use App\Models\AccountAuditEvent;
use App\Models\Role;
use App\Models\Teacher;
use App\Models\User;
use App\Services\InitialAccountPasswordDelivery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TeacherAccountController extends Controller
{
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

            $passwordDelivery->send($user, $temporaryPassword);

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
                'must_change_password' => true,
            ],
            'message' => 'Teacher account created. The initial password was emailed directly to the teacher.',
        ], 201);
    }
}
