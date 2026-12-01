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
use Illuminate\Database\Eloquent\Builder;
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
            'search' => ['sometimes', 'string', 'max:120'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $students = Student::query()
            ->visibleTo($user)
            ->when(
                $user->hasRole('record_officer'),
                fn (Builder $query) => $query->where('students.school_id', $this->recordOfficerSchoolId($user)),
                fn (Builder $query) => $query->when(isset($filters['school_id']), fn (Builder $filterQuery) => $filterQuery->where('school_id', $filters['school_id'])),
            )
            ->when(
                isset($filters['academic_year_id']) || isset($filters['section_id']),
                fn (Builder $query) => $query->whereHas('enrollments', function (Builder $enrollmentQuery) use ($filters): void {
                    $enrollmentQuery->where('status', 'active')
                        ->when(isset($filters['academic_year_id']), fn (Builder $query) => $query->where('academic_year_id', $filters['academic_year_id']))
                        ->when(isset($filters['section_id']), fn (Builder $query) => $query->where('section_id', $filters['section_id']));
                }),
            )
            ->when(isset($filters['search']), fn (Builder $query) => $query->where(function (Builder $searchQuery) use ($filters): void {
                $term = '%'.$filters['search'].'%';
                $searchQuery->where('registration_number', 'ilike', $term)
                    ->orWhere('first_name', 'ilike', $term)
                    ->orWhere('last_name', 'ilike', $term);
            }))
            ->with(['enrollments' => fn (HasMany $query) => $query
                ->where('status', 'active')
                ->with(['academicYear', 'schoolClass', 'section'])])
            ->orderBy('last_name')
            ->orderBy('first_name')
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
                'grade_levels.name as grade_name', 'school_classes.name as class_name', 'sections.name as section_name',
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
            fputcsv($output, ['Registration number', 'First name', 'Middle name', 'Last name', 'Grade', 'Class', 'Section', 'Academic year']);
            foreach ($rows as $row) {
                fputcsv($output, array_map($this->safeCsvCell(...), [
                    $row->registration_number,
                    $row->first_name,
                    $row->middle_name ?? '',
                    $row->last_name,
                    $row->grade_name,
                    $row->class_name,
                    $row->section_name,
                    $row->academic_year_name,
                ]));
            }
            fclose($output);
        }, 'ems-school-student-roster.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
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
            'parent_links' => ['sometimes', 'array', 'max:4'],
            'parent_links.*.parent_id' => ['required', 'integer', 'distinct', 'exists:parents,id'],
            'parent_links.*.relationship' => ['nullable', 'string', 'max:50'],
            'parent_links.*.is_primary_contact' => ['sometimes', 'boolean'],
            'student_account_email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'parent_accounts' => ['sometimes', 'array', 'max:4'],
            'parent_accounts.*.email' => ['required', 'email', 'max:255', 'distinct', 'unique:users,email'],
            'parent_accounts.*.first_name' => ['required', 'string', 'max:120'],
            'parent_accounts.*.last_name' => ['required', 'string', 'max:120'],
            'parent_accounts.*.phone' => ['nullable', 'string', 'max:40'],
            'parent_accounts.*.relationship' => ['nullable', 'string', 'max:50'],
            'parent_accounts.*.is_primary_contact' => ['sometimes', 'boolean'],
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
                    'name' => trim($validated['first_name'].' '.($validated['middle_name'] ?? '').' '.$validated['last_name']),
                    'email' => mb_strtolower($validated['student_account_email']),
                    'password' => $temporaryPassword,
                    'temporary_password' => null,
                    'is_active' => true,
                    'must_change_password' => true,
                ]);
                $studentRole = Role::query()->where('name', 'student')->firstOrFail();
                $studentUser->roles()->attach($studentRole);
                $passwordDelivery->send($studentUser, $temporaryPassword);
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

            if (($validated['parent_links'] ?? []) !== []) {
                $parentLinks = collect($validated['parent_links'])
                    ->mapWithKeys(fn (array $link): array => [$link['parent_id'] => [
                        'relationship' => $link['relationship'] ?? null,
                        'is_primary_contact' => $link['is_primary_contact'] ?? false,
                    ]])
                    ->all();
                $student->parents()->sync($parentLinks);
            }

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

            foreach ($validated['parent_accounts'] ?? [] as $parentAccount) {
                $temporaryPassword = Str::password(32);
                $parentUser = User::query()->create([
                    'name' => trim($parentAccount['first_name'].' '.$parentAccount['last_name']),
                    'email' => mb_strtolower($parentAccount['email']),
                    'password' => $temporaryPassword,
                    'temporary_password' => null,
                    'is_active' => true,
                    'must_change_password' => true,
                ]);
                $parentRole = Role::query()->where('name', 'parent')->firstOrFail();
                $parentUser->roles()->attach($parentRole);
                $parent = StudentParent::query()->create([
                    'user_id' => $parentUser->id,
                    'first_name' => $parentAccount['first_name'],
                    'last_name' => $parentAccount['last_name'],
                    'phone' => $parentAccount['phone'] ?? null,
                ]);
                $student->parents()->attach($parent->id, [
                    'relationship' => $parentAccount['relationship'] ?? null,
                    'is_primary_contact' => $parentAccount['is_primary_contact'] ?? false,
                ]);
                $passwordDelivery->send($parentUser, $temporaryPassword);
                AccountAuditEvent::query()->create([
                    'actor_user_id' => $user->id,
                    'actor_label' => $user->email,
                    'subject_user_id' => $parentUser->id,
                    'subject_email' => $parentUser->email,
                    'action' => 'account.created',
                    'new_values' => ['role' => 'parent', 'school_id' => $schoolId, 'student_id' => (int) $student->id],
                ]);
            }

            return $student->load(['enrollments.academicYear', 'enrollments.schoolClass', 'enrollments.section']);
        });

        return (new StudentResource($student))
            ->additional(['message' => 'Student registered. If student or parent accounts were created, their initial passwords were emailed directly to those account holders.'])
            ->response()
            ->setStatusCode(201);
    }

    public function show(Student $student): StudentResource
    {
        Gate::authorize('view', $student);

        return new StudentResource($student->load([
            'enrollments.academicYear', 'enrollments.schoolClass', 'enrollments.section',
        ]));
    }

    public function update(Request $request, Student $student): StudentResource
    {
        Gate::authorize('update', $student);
        $validated = $request->validate([
            'first_name' => ['sometimes', 'required', 'string', 'max:120'],
            'middle_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'last_name' => ['sometimes', 'required', 'string', 'max:120'],
            'date_of_birth' => ['sometimes', 'nullable', 'date', 'before:today'],
            'gender' => ['sometimes', 'nullable', 'in:female,male,other'],
            'status' => ['sometimes', 'required', 'in:active,inactive,graduated,transferred'],
        ]);
        $student->fill($validated)->save();

        return new StudentResource($student->fresh()->load([
            'enrollments.academicYear', 'enrollments.schoolClass', 'enrollments.section',
        ]));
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
