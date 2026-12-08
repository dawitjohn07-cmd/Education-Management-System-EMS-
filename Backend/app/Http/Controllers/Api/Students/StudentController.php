<?php

namespace App\Http\Controllers\Api\Students;

use App\Http\Controllers\Controller;
use App\Http\Resources\Students\StudentResource;
use App\Models\AcademicYear;
use App\Models\AccountAuditEvent;
use App\Models\Role;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentParent;
use App\Models\User;
use App\Services\InitialAccountPasswordDelivery;
use App\Services\UserDeletionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StudentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('viewAny', Student::class);
        abort_unless(
            ($user->hasRole('teacher') || $user->hasRole('record_officer') || $user->hasRole('director'))
            && $user->hasPermissionTo('students.view'),
            403,
        );

        $filters = $request->validate([
            'school_id' => $user->hasRole('record_officer')
                ? ['prohibited']
                : ['sometimes', 'integer', 'exists:schools,id'],
            'academic_year_id' => ['sometimes', 'integer', 'exists:academic_years,id'],
            'section_id' => ['sometimes', 'integer', 'exists:sections,id'],
            'status' => ['sometimes', Rule::in(['active', 'inactive', 'graduated', 'transferred'])],
            'search' => ['sometimes', 'string', 'max:120'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $isTeacherOnly = $user->hasRole('teacher')
            && ! $user->hasRole('record_officer')
            && ! $user->hasRole('director');
        $teacherSchoolId = null;

        if ($isTeacherOnly) {
            $teacher = $user->teacherProfile;
            $hasActiveMembership = $teacher !== null && $user->schools()
                ->where('schools.id', $teacher->school_id)
                ->wherePivot('status', 'active')
                ->exists();
            abort_unless($teacher !== null && $teacher->status === 'active' && $hasActiveMembership, 403);
            $teacherSchoolId = (int) $teacher->school_id;

            if (isset($filters['school_id']) && (int) $filters['school_id'] !== $teacherSchoolId) {
                abort(404);
            }
        } elseif (! $user->hasRole('record_officer') && isset($filters['school_id'])) {
            $directorInSchool = $user->schools()
                ->where('schools.id', (int) $filters['school_id'])
                ->wherePivot('status', 'active')
                ->exists();
            abort_unless($directorInSchool, 404);
        }

        $section = null;
        if (isset($filters['section_id'])) {
            $section = Section::query()
                ->with(['schoolClass.gradeLevel', 'schoolClass.academicYear'])
                ->findOrFail((int) $filters['section_id']);
            $sectionSchoolId = (int) $section->schoolClass->gradeLevel->school_id;
            abort_unless($sectionSchoolId === (int) $section->schoolClass->academicYear->school_id, 404);

            if ($isTeacherOnly) {
                abort_unless($sectionSchoolId === $teacherSchoolId, 404);
                $isAssignedToSection = DB::table('teacher_assignments')
                    ->join('class_subjects', 'class_subjects.id', '=', 'teacher_assignments.class_subject_id')
                    ->where('teacher_assignments.teacher_id', $user->teacherProfile->id)
                    ->where('class_subjects.section_id', $section->id)
                    ->exists();
                abort_unless($isAssignedToSection, 404);
            } elseif ($user->hasRole('record_officer')) {
                abort_unless($sectionSchoolId === $this->recordOfficerSchoolId($user), 404);
            } elseif ($user->hasRole('director')) {
                $directorInSchool = $user->schools()
                    ->where('schools.id', $sectionSchoolId)
                    ->wherePivot('status', 'active')
                    ->exists();
                abort_unless($directorInSchool, 404);
            }
        }

        $searchTerm = isset($filters['search']) ? trim($filters['search']) : '';

        $students = Student::query()
            ->visibleTo($user)
            ->when(
                $user->hasRole('record_officer'),
                fn (Builder $query) => $query->where('students.school_id', $this->recordOfficerSchoolId($user)),
                fn (Builder $query) => $isTeacherOnly
                    ? $query->where('students.school_id', $teacherSchoolId)
                    : $query->when(isset($filters['school_id']), fn (Builder $filterQuery) => $filterQuery->where('students.school_id', $filters['school_id'])),
            )
            ->when(isset($filters['status']), fn (Builder $query) => $query->where('students.status', $filters['status']))
            ->when(
                $section !== null,
                fn (Builder $query) => $query
                    ->where('students.school_id', (int) $section->schoolClass->gradeLevel->school_id)
                    ->whereHas('enrollments', function (Builder $enrollmentQuery) use ($section, $filters): void {
                        $enrollmentQuery
                            ->where('status', 'active')
                            ->where('section_id', $section->id)
                            ->where('school_class_id', $section->school_class_id)
                            ->where('academic_year_id', $section->schoolClass->academic_year_id)
                            ->when(isset($filters['academic_year_id']), fn (Builder $q) => $q->where('academic_year_id', $filters['academic_year_id']));
                    }),
                fn (Builder $query) => $query->when(
                    isset($filters['academic_year_id']),
                    fn (Builder $yearQuery) => $yearQuery->whereHas('enrollments', function (Builder $enrollmentQuery) use ($filters): void {
                        $enrollmentQuery
                            ->where('status', 'active')
                            ->where('academic_year_id', $filters['academic_year_id']);
                    }),
                ),
            )
            ->when($searchTerm !== '', fn (Builder $query) => $query->where(function (Builder $searchQuery) use ($searchTerm): void {
                $term = '%'.$searchTerm.'%';
                $searchQuery->where('registration_number', 'ilike', $term)
                    ->orWhere('first_name', 'ilike', $term)
                    ->orWhere('middle_name', 'ilike', $term)
                    ->orWhere('last_name', 'ilike', $term);
            }))
            ->with(['enrollments' => fn (HasMany $query) => $query
                ->where('status', 'active')
                ->when($section !== null, fn (Builder $enrollmentQuery) => $enrollmentQuery
                    ->where('section_id', $section->id)
                    ->where('school_class_id', $section->school_class_id)
                    ->where('academic_year_id', $section->schoolClass->academic_year_id))
                ->when(
                    $section === null && isset($filters['academic_year_id']),
                    fn (Builder $enrollmentQuery) => $enrollmentQuery->where('academic_year_id', $filters['academic_year_id']),
                )
                ->orderByDesc('academic_year_id')
                ->orderByDesc('id')
                ->with(['academicYear', 'schoolClass.gradeLevel', 'section'])])
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('students.id')
            ->paginate($filters['per_page'] ?? 25);

        return StudentResource::collection($students);
    }

    public function exportRoster(Request $request, School $school): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('exportRoster', [Student::class, (int) $school->id]);

        $filters = $request->validate([
            'academic_year_id' => [
                'required', 'integer',
                Rule::exists('academic_years', 'id')->where(fn ($query) => $query
                    ->where('school_id', $school->id)
                    ->where('is_current', true)
                    ->where('status', 'active')),
            ],
            'section_id' => ['nullable', 'integer', 'exists:sections,id'],
        ]);

        if (isset($filters['section_id'])) {
            $sectionIsInSchoolYear = DB::table('sections')
                ->join('school_classes', 'school_classes.id', '=', 'sections.school_class_id')
                ->join('grade_levels', 'grade_levels.id', '=', 'school_classes.grade_level_id')
                ->where('sections.id', $filters['section_id'])
                ->where('school_classes.academic_year_id', $filters['academic_year_id'])
                ->where('grade_levels.school_id', $school->id)
                ->exists();
            abort_unless($sectionIsInSchoolYear, 404);
        }

        $rows = DB::table('student_enrollments as enrollments')
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->join('academic_years', 'academic_years.id', '=', 'enrollments.academic_year_id')
            ->join('school_classes', 'school_classes.id', '=', 'enrollments.school_class_id')
            ->join('sections', 'sections.id', '=', 'enrollments.section_id')
            ->join('grade_levels', 'grade_levels.id', '=', 'school_classes.grade_level_id')
            ->where('enrollments.academic_year_id', $filters['academic_year_id'])
            ->where('enrollments.status', 'active')
            ->where('students.status', 'active')
            ->where('students.school_id', $school->id)
            ->where('academic_years.school_id', $school->id)
            ->where('academic_years.is_current', true)
            ->where('academic_years.status', 'active')
            ->whereColumn('school_classes.academic_year_id', 'academic_years.id')
            ->whereColumn('sections.school_class_id', 'school_classes.id')
            ->whereColumn('grade_levels.school_id', 'academic_years.school_id')
            ->when(isset($filters['section_id']), fn ($query) => $query->where('sections.id', $filters['section_id']))
            ->select([
                'students.registration_number', 'students.first_name', 'students.middle_name', 'students.last_name',
                'grade_levels.sequence as grade_number', 'sections.name as section_name',
                'academic_years.name as academic_year_name',
            ])
            ->orderBy('grade_levels.sequence')
            ->orderBy('school_classes.name')
            ->orderBy('sections.name')
            ->orderBy('students.last_name')
            ->orderBy('students.first_name')
            ->get();

        return response()->streamDownload(function () use ($rows): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Registration number', 'First name', 'Middle name', 'Last name', 'Class', 'Academic year']);
            foreach ($rows as $row) {
                fputcsv($output, array_map($this->safeCsvCell(...), [
                    $row->registration_number,
                    $row->first_name,
                    $row->middle_name ?? '',
                    $row->last_name,
                    'Class '.$row->grade_number.'/'.$row->section_name,
                    $row->academic_year_name,
                ]));
            }
            fclose($output);
        }, 'ems-school-student-roster.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function parentRegistrationOptions(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless($user->hasRole('record_officer') && $user->hasPermissionTo('students.manage'), 403);

        $schoolId = $this->recordOfficerSchoolId($user);
        $students = Student::query()
            ->where('school_id', $schoolId)
            ->where('status', 'active')
            ->whereDoesntHave('parents')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('registration_number')
            ->get(['id', 'registration_number', 'first_name', 'middle_name', 'last_name'])
            ->map(fn (Student $student): array => [
                'id' => (int) $student->id,
                'registration_number' => $student->registration_number,
                'first_name' => $student->first_name,
                'middle_name' => $student->middle_name,
                'last_name' => $student->last_name,
            ]);

        return response()->json(['data' => $students]);
    }

    public function schoolParents(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->hasRole('record_officer') && $actor->hasPermissionTo('students.manage'), 403);

        $schoolId = $this->recordOfficerSchoolId($actor);
        $parents = StudentParent::query()
            ->whereHas('user.roles', fn (Builder $query) => $query->where('name', 'parent'))
            ->whereDoesntHave('user.roles', fn (Builder $query) => $query->where('name', '!=', 'parent'))
            ->where(function (Builder $query) use ($schoolId): void {
                $query->whereHas('students', fn (Builder $students) => $students->where('students.school_id', $schoolId))
                    ->orWhereHas('user.schools', fn (Builder $schools) => $schools
                        ->where('schools.id', $schoolId)
                        ->where('school_user.status', 'active'));
            })
            ->whereDoesntHave('students', fn (Builder $query) => $query->where('students.school_id', '!=', $schoolId))
            ->whereDoesntHave('user.schools', fn (Builder $query) => $query
                ->where('school_user.status', 'active')
                ->where('schools.id', '!=', $schoolId))
            ->with([
                'user:id,name,email,is_active',
                'students' => fn (BelongsToMany $query) => $query->where('students.school_id', $schoolId)
                    ->orderBy('students.last_name')
                    ->orderBy('students.first_name'),
            ])
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get()
            ->map(fn (StudentParent $parent): array => $this->parentAccountPayload($parent));

        return response()->json(['data' => $parents]);
    }

    public function linkStudentToParent(Request $request, StudentParent $parent): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->hasRole('record_officer') && $actor->hasPermissionTo('students.manage'), 403);

        $schoolId = $this->recordOfficerSchoolId($actor);
        abort_unless($this->parentIsAssignedSchoolOnly($parent, $schoolId), 404);

        $validated = $request->validate([
            'student_id' => ['required', 'integer'],
            'relationship' => ['nullable', 'string', 'max:50'],
            'school_id' => ['prohibited'],
            'school_ids' => ['prohibited'],
            'role' => ['prohibited'],
            'roles' => ['prohibited'],
        ]);

        DB::transaction(function () use ($actor, $parent, $schoolId, $validated): void {
            $lockedParent = StudentParent::query()->lockForUpdate()->findOrFail($parent->id);
            abort_unless($this->parentIsAssignedSchoolOnly($lockedParent, $schoolId), 404);
            $parentUser = $lockedParent->user()->lockForUpdate()->firstOrFail();
            abort_unless($parentUser->is_active, 404);

            $student = Student::query()
                ->whereKey($validated['student_id'])
                ->where('school_id', $schoolId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();
            abort_unless($student instanceof Student, 404, 'The selected student is unavailable in your assigned school.');

            if (DB::table('parent_student')->where('student_id', $student->id)->exists()) {
                throw ValidationException::withMessages([
                    'student_id' => ['This student is already linked to a parent account. Refresh the eligible-student list and try again.'],
                ]);
            }

            $lockedParent->students()->attach($student->id, [
                'relationship' => $validated['relationship'] ?? null,
                'is_primary_contact' => true,
            ]);

            AccountAuditEvent::query()->create([
                'actor_user_id' => $actor->id,
                'actor_label' => $actor->email,
                'subject_user_id' => $parentUser->id,
                'subject_email' => $parentUser->email,
                'action' => 'parent.student_linked',
                'new_values' => [
                    'school_id' => $schoolId,
                    'student_id' => (int) $student->id,
                ],
            ]);
        });

        return response()->json([
            'data' => $this->parentAccountPayload($parent->fresh()->load([
                'user:id,name,email,is_active',
                'students' => fn (BelongsToMany $query) => $query->where('students.school_id', $schoolId)
                    ->orderBy('students.last_name')
                    ->orderBy('students.first_name'),
            ])),
            'message' => 'Student linked to the parent account.',
        ]);
    }

    public function schoolParentsAtSchool(School $school, Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->hasRole('record_officer') && $actor->hasPermissionTo('students.manage'), 403);
        abort_unless((int) $school->id === $this->recordOfficerSchoolId($actor), 404);

        return $this->schoolParents($request);
    }

    public function storeParentAccountAtSchool(
        School $school,
        Request $request,
        InitialAccountPasswordDelivery $passwordDelivery,
    ): JsonResponse {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->hasRole('record_officer') && $actor->hasPermissionTo('students.manage'), 403);
        abort_unless((int) $school->id === $this->recordOfficerSchoolId($actor), 404);

        return $this->storeParentAccount($request, $passwordDelivery);
    }

    public function updateSchoolParent(Request $request, StudentParent $parent): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->hasRole('record_officer') && $actor->hasPermissionTo('students.manage'), 403);

        $schoolId = $this->recordOfficerSchoolId($actor);
        abort_unless($this->parentIsAssignedSchoolOnly($parent, $schoolId), 404);
        $user = $parent->user()->firstOrFail();

        $email = $request->input('email');
        if (is_string($email)) {
            $request->merge(['email' => mb_strtolower(trim($email))]);
        }

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:120'],
            'last_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:40'],
            'role' => ['prohibited'],
            'roles' => ['prohibited'],
            'school_id' => ['prohibited'],
            'school_ids' => ['prohibited'],
            'region_id' => ['prohibited'],
            'access_level' => ['prohibited'],
            'student_id' => ['prohibited'],
            'student_ids' => ['prohibited'],
        ]);

        DB::transaction(function () use ($actor, $parent, $user, $validated): void {
            $oldValues = [
                'first_name' => $parent->first_name,
                'last_name' => $parent->last_name,
                'email' => $user->email,
                'phone' => $parent->phone,
            ];
            $parent->fill([
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'phone' => $validated['phone'] ?? null,
            ])->save();
            $user->forceFill([
                'name' => trim($validated['first_name'].' '.$validated['last_name']),
                'email' => $validated['email'],
            ])->save();

            AccountAuditEvent::query()->create([
                'actor_user_id' => $actor->id,
                'actor_label' => $actor->email,
                'subject_user_id' => $user->id,
                'subject_email' => $user->email,
                'action' => 'account.profile_updated',
                'old_values' => $oldValues,
                'new_values' => [
                    'first_name' => $parent->first_name,
                    'last_name' => $parent->last_name,
                    'email' => $user->email,
                    'phone' => $parent->phone,
                ],
            ]);
        });

        return response()->json([
            'data' => $this->parentAccountPayload($parent->fresh()->load([
                'user:id,name,email,is_active',
                'students' => fn (BelongsToMany $query) => $query->where('students.school_id', $schoolId),
            ])),
            'message' => 'Parent account details updated and recorded.',
        ]);
    }

    public function destroySchoolParent(
        Request $request,
        StudentParent $parent,
        UserDeletionService $deletion,
    ): JsonResponse {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->hasRole('record_officer') && $actor->hasPermissionTo('students.manage'), 403);

        $schoolId = $this->recordOfficerSchoolId($actor);
        abort_unless($this->parentIsAssignedSchoolOnly($parent, $schoolId), 404);
        $deletion->delete($actor, $parent->user()->firstOrFail());

        return response()->json(['message' => 'Parent account deleted. Students remain and are now available to link to another parent.']);
    }

    public function storeParentAccount(
        Request $request,
        InitialAccountPasswordDelivery $passwordDelivery,
    ): JsonResponse {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->hasRole('record_officer') && $actor->hasPermissionTo('students.manage'), 403);

        $schoolId = $this->recordOfficerSchoolId($actor);
        Gate::authorize('create', [Student::class, $schoolId]);

        $email = $request->input('email');
        if (is_string($email)) {
            $request->merge(['email' => mb_strtolower(trim($email))]);
        }

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:120'],
            'last_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:40'],
            'relationship' => ['nullable', 'string', 'max:50'],
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['required', 'integer', 'distinct'],
            'student_id' => ['prohibited'],
            'school_id' => ['prohibited'],
            'school_ids' => ['prohibited'],
            'school_scope' => ['prohibited'],
            'region_id' => ['prohibited'],
            'access_level' => ['prohibited'],
            'role' => ['prohibited'],
            'roles' => ['prohibited'],
        ]);

        $studentIds = collect($validated['student_ids'])->map(fn ($id): int => (int) $id)->unique()->sort()->values();
        $parent = DB::transaction(function () use ($actor, $passwordDelivery, $schoolId, $validated, $studentIds): StudentParent {
            $students = Student::query()
                ->whereIn('id', $studentIds)
                ->where('school_id', $schoolId)
                ->where('status', 'active')
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            if ($students->count() !== $studentIds->count()) {
                abort(404, 'One or more selected students are unavailable in your assigned school.');
            }

            $alreadyLinkedStudentIds = DB::table('parent_student')
                ->whereIn('student_id', $studentIds)
                ->pluck('student_id');
            if ($alreadyLinkedStudentIds->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'student_ids' => ['One or more selected students already have a parent account. Refresh the eligible-student list and try again.'],
                ]);
            }

            $temporaryPassword = Str::password(32);
            $parentUser = User::query()->create([
                'name' => trim($validated['first_name'].' '.$validated['last_name']),
                'email' => $validated['email'],
                'password' => $temporaryPassword,
                'temporary_password' => null,
                'is_active' => true,
                'must_change_password' => true,
            ]);
            $parentUser->roles()->attach(Role::query()->where('name', 'parent')->firstOrFail());

            $parent = StudentParent::query()->create([
                'user_id' => $parentUser->id,
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'phone' => $validated['phone'] ?? null,
            ]);
            $parentUser->schools()->attach($schoolId, [
                'position' => 'Parent',
                'status' => 'active',
            ]);
            foreach ($studentIds as $studentId) {
                $parent->students()->attach($studentId, [
                    'relationship' => $validated['relationship'] ?? null,
                    'is_primary_contact' => true,
                ]);
            }

            AccountAuditEvent::query()->create([
                'actor_user_id' => $actor->id,
                'actor_label' => $actor->email,
                'subject_user_id' => $parentUser->id,
                'subject_email' => $parentUser->email,
                'action' => 'account.created',
                'new_values' => [
                    'role' => 'parent',
                    'school_id' => $schoolId,
                    'student_ids' => $studentIds->all(),
                ],
            ]);
            $passwordDelivery->send($parentUser, 'parent', $temporaryPassword);

            return $parent;
        });

        return response()->json([
            'data' => [
                'id' => (int) $parent->id,
                'student_ids' => $studentIds->all(),
                'first_name' => $parent->first_name,
                'last_name' => $parent->last_name,
                'email' => $parent->user()->value('email'),
            ],
            'message' => 'Parent account registered and linked to the selected students. The initial password was emailed directly to the parent.',
        ], 201);
    }

    public function store(Request $request, InitialAccountPasswordDelivery $passwordDelivery): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $schoolId = $this->recordOfficerSchoolId($user);
        $validated = $request->validate([
            'school_id' => ['prohibited'],
            'role' => ['prohibited'],
            'roles' => ['prohibited'],
            'school_scope' => ['prohibited'],
            'school_ids' => ['prohibited'],
            'region_id' => ['prohibited'],
            'access_level' => ['prohibited'],
            'parent_id' => ['prohibited'],
            'parent_links' => ['prohibited'],
            'parent_accounts' => ['prohibited'],
            'parent_email' => ['prohibited'],
            'parent_first_name' => ['prohibited'],
            'parent_last_name' => ['prohibited'],
            'parent_phone' => ['prohibited'],
            'relationship' => ['prohibited'],
            'registration_number' => [
                'required', 'string', 'max:80',
                Rule::unique('students', 'registration_number')->where('school_id', $schoolId),
            ],
            'first_name' => ['required', 'string', 'max:120'],
            'middle_name' => ['nullable', 'string', 'max:120'],
            'last_name' => ['required', 'string', 'max:120'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', 'in:female,male,other'],
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'school_class_id' => ['required', 'integer', 'exists:school_classes,id'],
            'section_id' => ['required', 'integer', 'exists:sections,id'],
            'enrolled_on' => ['required', 'date'],
            'student_account_email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
        ]);
        Gate::authorize('create', [Student::class, $schoolId]);
        $this->assertEnrollmentMatchesSchool(
            $schoolId,
            (int) $validated['academic_year_id'],
            (int) $validated['school_class_id'],
            (int) $validated['section_id'],
        );

        $student = DB::transaction(function () use ($validated, $user, $schoolId, $passwordDelivery): Student {
            $studentUser = null;
            if (! empty($validated['student_account_email'])) {
                $temporaryPassword = Str::password(32);
                $studentUser = User::query()->create([
                    'name' => implode(' ', array_filter([
                        trim($validated['first_name']),
                        trim($validated['middle_name'] ?? ''),
                        trim($validated['last_name']),
                    ])),
                    'email' => mb_strtolower($validated['student_account_email']),
                    'password' => $temporaryPassword,
                    'temporary_password' => null,
                    'is_active' => true,
                    'must_change_password' => true,
                ]);
                $studentRole = Role::query()->where('name', 'student')->firstOrFail();
                $studentUser->roles()->attach($studentRole);
                $passwordDelivery->send($studentUser, 'student', $temporaryPassword);
            }

            $student = Student::query()->create([
                'user_id' => $studentUser?->id,
                'school_id' => $schoolId,
                'registration_number' => $validated['registration_number'],
                'first_name' => $validated['first_name'],
                'middle_name' => $validated['middle_name'] ?? null,
                'last_name' => $validated['last_name'],
                'date_of_birth' => $validated['date_of_birth'] ?? null,
                'gender' => $validated['gender'] ?? null,
                'status' => 'active',
            ]);
            $student->enrollments()->create([
                'academic_year_id' => $validated['academic_year_id'],
                'school_class_id' => $validated['school_class_id'],
                'section_id' => $validated['section_id'],
                'enrolled_on' => $validated['enrolled_on'],
                'status' => 'active',
            ]);

            if ($studentUser instanceof User) {
                AccountAuditEvent::query()->create([
                    'actor_user_id' => $user->id,
                    'actor_label' => $user->email,
                    'subject_user_id' => $studentUser->id,
                    'subject_email' => $studentUser->email,
                    'action' => 'account.created',
                    'new_values' => ['role' => 'student', 'school_id' => $schoolId, 'student_id' => (int) $student->id],
                ]);
            }

            return $student->load(['enrollments.academicYear', 'enrollments.schoolClass.gradeLevel', 'enrollments.section']);
        });

        return (new StudentResource($student))
            ->additional(['message' => 'Student registered and enrolled. If a student account was created, the initial password was emailed directly to the student.'])
            ->response()
            ->setStatusCode(201);
    }

    public function show(Student $student): StudentResource
    {
        Gate::authorize('view', $student);

        return new StudentResource($student->load([
            'enrollments.academicYear', 'enrollments.schoolClass.gradeLevel', 'enrollments.section',
        ]));
    }

    public function update(Request $request, Student $student): StudentResource
    {
        Gate::authorize('update', $student);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $validated = $request->validate([
            'first_name' => ['sometimes', 'required', 'string', 'max:120'],
            'middle_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'last_name' => ['sometimes', 'required', 'string', 'max:120'],
            'date_of_birth' => ['sometimes', 'nullable', 'date', 'before:today'],
            'gender' => ['sometimes', 'nullable', 'in:female,male,other'],
            'status' => ['sometimes', 'required', 'in:active,inactive,graduated,transferred'],
        ]);
        DB::transaction(function () use ($student, $actor, $validated): void {
            $oldValues = $student->only(array_keys($validated));
            $student->fill($validated)->save();
            AccountAuditEvent::query()->create([
                'actor_user_id' => $actor->id,
                'actor_label' => $actor->email,
                'subject_user_id' => $student->user_id,
                'subject_email' => $student->user()->value('email') ?? $student->registration_number,
                'action' => 'student.updated',
                'old_values' => $oldValues,
                'new_values' => $validated,
            ]);
        });

        return new StudentResource($student->fresh()->load([
            'enrollments.academicYear', 'enrollments.schoolClass.gradeLevel', 'enrollments.section',
        ]));
    }

    public function destroy(Request $request, Student $student, UserDeletionService $deletion): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        Gate::authorize('delete', $student);

        $deletion->deleteStudent($actor, $student);

        return response()->json([
            'message' => 'Student and all linked account data were permanently deleted.',
        ]);
    }

    public function enrollments(Student $student): JsonResponse
    {
        Gate::authorize('view', $student);

        return response()->json(['data' => $student->enrollments()
            ->with(['academicYear', 'schoolClass', 'section'])
            ->orderByDesc('academic_year_id')->get()]);
    }

    public function enroll(Request $request, Student $student): JsonResponse
    {
        Gate::authorize('update', $student);
        $validated = $request->validate([
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'school_class_id' => ['required', 'integer', 'exists:school_classes,id'],
            'section_id' => ['required', 'integer', 'exists:sections,id'],
            'enrolled_on' => ['required', 'date'],
        ]);
        $this->assertEnrollmentMatchesSchool(
            (int) $student->school_id,
            (int) $validated['academic_year_id'],
            (int) $validated['school_class_id'],
            (int) $validated['section_id'],
        );

        $enrollment = DB::transaction(function () use ($student, $validated): StudentEnrollment {
            $alreadyEnrolled = $student->enrollments()
                ->where('academic_year_id', $validated['academic_year_id'])
                ->exists();
            if ($alreadyEnrolled) {
                throw ValidationException::withMessages([
                    'academic_year_id' => 'This student already has an enrollment for the selected academic year.',
                ]);
            }

            return $student->enrollments()->create([
                'academic_year_id' => $validated['academic_year_id'],
                'school_class_id' => $validated['school_class_id'],
                'section_id' => $validated['section_id'],
                'enrolled_on' => $validated['enrolled_on'],
                'status' => 'active',
            ])->load(['academicYear', 'schoolClass', 'section']);
        });

        return response()->json(['data' => $enrollment], 201);
    }

    private function safeCsvCell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }

    private function recordOfficerSchoolId(User $user): int
    {
        abort_unless($user->hasRole('record_officer'), 403);
        $schoolIds = $user->schools()->wherePivot('status', 'active')->pluck('schools.id');
        abort_unless($schoolIds->count() === 1, 403, 'Your account must have exactly one active school assignment.');

        return (int) $schoolIds->first();
    }

    private function parentIsAssignedSchoolOnly(StudentParent $parent, int $schoolId): bool
    {
        $user = $parent->user()->first();
        $hasActiveSchoolMembership = $user instanceof User
            && $user->schools()->where('schools.id', $schoolId)->wherePivot('status', 'active')->exists();
        $hasActiveMembershipOutsideSchool = $user instanceof User
            && $user->schools()->where('schools.id', '!=', $schoolId)->wherePivot('status', 'active')->exists();
        $hasStudentInSchool = $parent->students()->where('students.school_id', $schoolId)->exists();
        $hasStudentsOutsideSchool = $parent->students()->where('students.school_id', '!=', $schoolId)->exists();

        return $user instanceof User
            && $user->hasRole('parent')
            && $user->roles()->count() === 1
            && ($hasActiveSchoolMembership || $hasStudentInSchool)
            && ! $hasStudentsOutsideSchool
            && ! $hasActiveMembershipOutsideSchool;
    }

    /** @return array<string, mixed> */
    private function parentAccountPayload(StudentParent $parent): array
    {
        return [
            'id' => (int) $parent->id,
            'user_id' => (int) $parent->user_id,
            'first_name' => $parent->first_name,
            'last_name' => $parent->last_name,
            'email' => $parent->user?->email,
            'phone' => $parent->phone,
            'is_active' => (bool) ($parent->user?->is_active ?? false),
            'students' => $parent->students->map(fn (Student $student): array => [
                'id' => (int) $student->id,
                'registration_number' => $student->registration_number,
                'first_name' => $student->first_name,
                'last_name' => $student->last_name,
            ])->values(),
        ];
    }

    private function assertEnrollmentMatchesSchool(int $schoolId, int $yearId, int $classId, int $sectionId): void
    {
        $schoolClass = SchoolClass::query()->with(['gradeLevel', 'academicYear'])->findOrFail($classId);
        $sectionMatchesClass = Section::query()->whereKey($sectionId)->where('school_class_id', $classId)->exists();
        $year = AcademicYear::query()->whereKey($yearId)->where('school_id', $schoolId)->exists();
        $classMatchesSchool = (int) $schoolClass->gradeLevel->school_id === $schoolId
            && (int) $schoolClass->academic_year_id === $yearId
            && (int) $schoolClass->academicYear->school_id === $schoolId;

        if ($sectionMatchesClass && $year && $classMatchesSchool) {
            return;
        }

        throw ValidationException::withMessages([
            'section_id' => 'The selected year, class, section, and school must belong together.',
        ]);
    }
}
