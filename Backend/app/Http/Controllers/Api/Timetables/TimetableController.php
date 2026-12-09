<?php

namespace App\Http\Controllers\Api\Timetables;

use App\Http\Controllers\Controller;
use App\Http\Resources\Timetables\TimetableResource;
use App\Models\ClassSubject;
use App\Models\School;
use App\Models\Section;
use App\Models\StudentEnrollment;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\Timetable;
use App\Models\User;
use App\Services\Academics\AcademicOptionsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TimetableController extends Controller
{
    public function options(Request $request, AcademicOptionsService $optionsService): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        if ($user->hasRole('record_officer')) {
            $schoolId = $this->recordOfficerSchoolId($user);
            if ($request->filled('school_id') && $request->integer('school_id') !== $schoolId) {
                abort(404);
            }
            abort_unless($user->hasPermissionTo('timetables.manage') || $user->hasPermissionTo('academics.manage'), 403);
            $school = School::query()->findOrFail($schoolId);

            return response()->json(['data' => $optionsService->forSchool($school)]);
        }

        if ($user->hasRole('director')) {
            abort_unless($user->hasPermissionTo('timetables.review') || $user->hasPermissionTo('academics.manage'), 403);
            $validated = $request->validate([
                'school_id' => ['required', 'integer', 'exists:schools,id'],
            ]);
            $schoolId = (int) $validated['school_id'];
            abort_unless($user->schools()->where('schools.id', $schoolId)->wherePivot('status', 'active')->exists(), 404);
            $school = School::query()->findOrFail($schoolId);

            return response()->json(['data' => $optionsService->forSchool($school)]);
        }

        abort(403);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $isRecordOfficer = $user->hasRole('record_officer');
        $filters = $request->validate([
            'school_id' => $isRecordOfficer
                ? ['nullable', 'integer', 'exists:schools,id']
                : ['sometimes', 'integer', 'exists:schools,id'],
            'academic_year_id' => ['sometimes', 'integer', 'exists:academic_years,id'],
            'section_id' => ['sometimes', 'integer', 'exists:sections,id'],
            'weekday' => ['sometimes', 'integer', 'between:1,7'],
            'student_id' => ['sometimes', 'integer'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $recordOfficerSchoolId = null;
        if ($isRecordOfficer) {
            $recordOfficerSchoolId = $this->recordOfficerSchoolId($user);
            if (isset($filters['school_id']) && (int) $filters['school_id'] !== $recordOfficerSchoolId) {
                abort(404);
            }
        }

        // Parents may narrow the planner to one linked child; unlinked children are never revealed.
        $selectedChildSections = null;
        if (isset($filters['student_id'])) {
            abort_unless(
                $user->hasRole('parent')
                && $user->parentProfile !== null
                && $user->parentProfile->students()->whereKey($filters['student_id'])->exists(),
                404,
            );
            $selectedChildSections = StudentEnrollment::query()
                ->where('student_id', $filters['student_id'])
                ->where('status', 'active')
                ->select('section_id');
        }

        $schedules = $this->visibleTo($user)
            ->when(
                $recordOfficerSchoolId !== null,
                fn (Builder $query) => $query->where('school_id', $recordOfficerSchoolId),
                fn (Builder $query) => $query->when(isset($filters['school_id']), fn (Builder $filterQuery) => $filterQuery->where('school_id', $filters['school_id'])),
            )
            ->when($selectedChildSections !== null, fn (Builder $query) => $query->whereIn('section_id', $selectedChildSections))
            ->when(isset($filters['academic_year_id']), fn (Builder $query) => $query->where('academic_year_id', $filters['academic_year_id']))
            ->when(isset($filters['section_id']), fn (Builder $query) => $query->where('section_id', $filters['section_id']))
            ->when(isset($filters['weekday']), fn (Builder $query) => $query->where('weekday', $filters['weekday']))
            ->with(['academicYear', 'term', 'section.schoolClass.gradeLevel', 'classSubject.subject', 'teacherAssignment.teacher'])
            ->orderBy('weekday')->orderBy('period_number')->orderBy('starts_at')->orderBy('id')->paginate($filters['per_page'] ?? 50);

        return TimetableResource::collection($schedules);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $schoolId = $this->resolveManageSchoolId($request, $user);
        $validated = $this->validateSchedule($request, $schoolId);
        $this->authorizeManage($user, $schoolId);

        $timetable = DB::transaction(function () use ($validated, $user): Timetable {
            $this->lockScheduleScope($validated);
            $this->assertReferencesMatch($validated);
            $this->assertNoConflicts($validated);

            return Timetable::query()->create([
                ...$validated,
                'created_by' => $user->id,
                'status' => 'draft',
            ]);
        });

        return (new TimetableResource($timetable->load($this->resourceRelations())))->response()->setStatusCode(201);
    }

    public function update(Request $request, Timetable $timetable): TimetableResource
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $this->authorizeManage($user, (int) $timetable->school_id);
        abort_unless(in_array($timetable->status, ['draft', 'rejected'], true), 409);
        $schoolId = $this->resolveManageSchoolId($request, $user);
        $validated = $this->validateSchedule($request, $schoolId);
        $this->authorizeManage($user, $schoolId);

        $timetable = DB::transaction(function () use ($validated, $timetable): Timetable {
            $this->lockScheduleScope($validated);
            $timetable = Timetable::query()->whereKey($timetable->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($timetable->status, ['draft', 'rejected'], true), 409);
            $this->assertReferencesMatch($validated);
            $this->assertNoConflicts($validated, (int) $timetable->id);
            $timetable->fill($validated)->forceFill([
                'status' => 'draft',
                'submitted_by' => null,
                'submitted_at' => null,
                'reviewed_by' => null,
                'reviewed_at' => null,
                'review_note' => null,
            ])->save();

            return $timetable->fresh()->load($this->resourceRelations());
        });

        return new TimetableResource($timetable);
    }

    public function submit(Request $request, Timetable $timetable): TimetableResource
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $this->authorizeManage($user, (int) $timetable->school_id);
        abort_unless(in_array($timetable->status, ['draft', 'rejected'], true), 409);
        $timetable = DB::transaction(function () use ($timetable, $user): Timetable {
            $this->lockScheduleScope($this->scheduleDataFromEntry($timetable));
            $locked = Timetable::query()->whereKey($timetable->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($locked->status, ['draft', 'rejected'], true), 409);
            $this->assertNoConflicts($this->scheduleDataFromEntry($locked), (int) $locked->id);
            $locked->forceFill([
                'status' => 'pending',
                'submitted_by' => $user->id,
                'submitted_at' => now(),
                'reviewed_by' => null,
                'reviewed_at' => null,
                'review_note' => null,
            ])->save();

            return $locked;
        });

        return new TimetableResource($timetable->fresh()->load($this->resourceRelations()));
    }

    public function review(Request $request, Timetable $timetable): TimetableResource
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $this->authorizeReview($user, (int) $timetable->school_id);
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'review_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $timetable = DB::transaction(function () use ($timetable, $validated, $user): Timetable {
            if ($validated['decision'] === 'approved') {
                $this->lockScheduleScope($this->scheduleDataFromEntry($timetable));
            }
            $locked = Timetable::query()->whereKey($timetable->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'pending', 409);
            if ($validated['decision'] === 'approved') {
                $this->assertNoConflicts($this->scheduleDataFromEntry($locked), (int) $locked->id);
            }
            $locked->forceFill([
                'status' => $validated['decision'],
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'review_note' => $validated['review_note'] ?? null,
            ])->save();

            return $locked;
        });

        return new TimetableResource($timetable->fresh()->load($this->resourceRelations()));
    }

    private function visibleTo(User $user): Builder
    {
        $query = Timetable::query();
        $staffStatuses = ['draft', 'pending', 'approved', 'rejected'];

        $canViewAsRecordOfficer = $user->hasRole('record_officer')
            && ($user->hasPermissionTo('timetables.manage') || $user->hasPermissionTo('academics.manage'));
        $canViewAsDirector = $user->hasRole('director')
            && ($user->hasPermissionTo('timetables.review') || $user->hasPermissionTo('academics.manage'));

        if ($canViewAsRecordOfficer || $canViewAsDirector) {
            $schoolIds = $user->schools()->wherePivot('status', 'active')->select('schools.id');

            return $query->whereIn('school_id', $schoolIds)->whereIn('status', $staffStatuses);
        }

        if ($user->hasRole('teacher')) {
            $teacher = $user->teacherProfile;
            if ($teacher === null || $teacher->status !== 'active' || ! $user->hasPermissionTo('timetables.view')) {
                return $query->whereRaw('1 = 0');
            }

            return $query->where('status', 'approved')
                ->where('school_id', $teacher->school_id)
                ->whereHas('teacherAssignment', fn (Builder $assignment) => $assignment->where('teacher_id', $teacher->id))
                ->whereHas('school', fn (Builder $school) => $school->whereIn('schools.id', $user->schools()->wherePivot('status', 'active')->select('schools.id')));
        }

        if ($user->hasRole('student') && $user->studentProfile !== null) {
            $enrollments = $user->studentProfile->enrollments()->where('status', 'active')->select('section_id');

            return $query->where('status', 'approved')->whereIn('section_id', $enrollments);
        }

        if ($user->hasRole('parent') && $user->parentProfile !== null) {
            $enrollments = StudentEnrollment::query()
                ->whereIn('student_id', $user->parentProfile->students()->select('students.id'))
                ->where('status', 'active')->select('section_id');

            return $query->where('status', 'approved')->whereIn('section_id', $enrollments);
        }

        if ($user->hasRole('education_officer') && $user->hasPermissionTo('reports.view_region')) {
            $officer = $user->educationOfficerProfile;
            if ($officer?->access_level === 'global') {
                return $query->where('status', 'approved');
            }
            if ($officer?->access_level === 'regional' && $officer->region_id !== null) {
                return $query->where('status', 'approved')->whereIn('school_id', School::query()->where('region_id', $officer->region_id)->select('id'));
            }
            if ($officer?->access_level === 'school' && $officer->school_id !== null) {
                return $query->where('status', 'approved')->where('school_id', $officer->school_id);
            }
        }

        return $query->whereRaw('1 = 0');
    }

    private function resolveManageSchoolId(Request $request, User $user): int
    {
        abort_unless($user->hasRole('record_officer') && $user->hasPermissionTo('timetables.manage'), 403);
        $assignedSchoolId = $this->recordOfficerSchoolId($user);
        if ($request->filled('school_id') && $request->integer('school_id') !== $assignedSchoolId) {
            abort(404);
        }

        return $assignedSchoolId;
    }

    private function recordOfficerSchoolId(User $user): int
    {
        abort_unless($user->hasRole('record_officer'), 403);
        $schoolIds = $user->schools()->wherePivot('status', 'active')->pluck('schools.id');
        abort_unless($schoolIds->count() === 1, 403, 'Your account must have exactly one active school assignment.');

        return (int) $schoolIds->first();
    }

    /** @return array<string, mixed> */
    private function validateSchedule(Request $request, int $schoolId): array
    {
        $validated = $request->validate([
            'academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')->where('school_id', $schoolId)],
            'term_id' => ['nullable', 'integer', 'exists:terms,id'],
            'section_id' => ['required', 'integer', 'exists:sections,id'],
            'class_subject_id' => ['required', 'integer', 'exists:class_subjects,id'],
            'teacher_assignment_id' => ['required', 'integer', 'exists:teacher_assignments,id'],
            'weekday' => ['required', 'integer', 'between:1,6'],
            'period_number' => ['required', 'integer', 'min:1', 'max:20'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
        ]);

        return [
            ...$validated,
            'school_id' => $schoolId,
        ];
    }

    /** @param array<string, mixed> $data */
    private function assertReferencesMatch(array $data): void
    {
        $section = Section::query()->with('schoolClass.gradeLevel')->findOrFail($data['section_id']);
        $termMatchesYear = empty($data['term_id']) || DB::table('terms')->where('id', $data['term_id'])->where('academic_year_id', $data['academic_year_id'])->exists();
        if (
            (int) $section->schoolClass->academic_year_id !== (int) $data['academic_year_id']
            || (int) $section->schoolClass->gradeLevel->school_id !== (int) $data['school_id']
        ) {
            throw ValidationException::withMessages(['section_id' => 'The selected class and section does not belong to this school and academic year.']);
        }
        if (! $termMatchesYear) {
            throw ValidationException::withMessages(['term_id' => 'The selected term does not belong to the chosen academic year.']);
        }

        $classSubject = ClassSubject::query()->with('subject')->whereKey($data['class_subject_id'])->where('section_id', $section->id)->first();
        if ($classSubject === null || (int) $classSubject->subject->school_id !== (int) $data['school_id']) {
            throw ValidationException::withMessages(['class_subject_id' => 'The selected subject is not assigned to the selected class and section.']);
        }

        $assignment = TeacherAssignment::query()->with('teacher')->whereKey($data['teacher_assignment_id'])->first();
        if (
            $assignment === null
            || (int) $assignment->class_subject_id !== (int) $classSubject->id
            || (int) $assignment->teacher->school_id !== (int) $data['school_id']
            || $assignment->teacher->status !== 'active'
        ) {
            throw ValidationException::withMessages(['teacher_assignment_id' => 'The selected teacher is not authorized to teach this subject in the selected class and section.']);
        }
    }

    /** @param array<string, mixed> $data */
    private function assertNoConflicts(array $data, ?int $exceptId = null): void
    {
        $startTime = $this->normalizeDbTime((string) $data['starts_at']);
        $endTime = $this->normalizeDbTime((string) $data['ends_at']);

        // Reserving statuses are draft, pending, and approved; rejected entries never reserve a slot.
        // Conflicts require actual overlapping time intervals (never blocking unrelated times on the same period number).
        $sectionConflict = Timetable::query()
            ->with(['classSubject.subject', 'section.schoolClass.gradeLevel', 'teacherAssignment.teacher'])
            ->where('school_id', $data['school_id'])
            ->where('academic_year_id', $data['academic_year_id'])
            ->where('section_id', $data['section_id'])
            ->where('weekday', $data['weekday'])
            ->when(! empty($data['term_id']), fn (Builder $builder) => $builder->where(
                fn (Builder $termQuery) => $termQuery->whereNull('term_id')->orWhere('term_id', $data['term_id']),
            ))
            ->whereIn('status', ['draft', 'pending', 'approved'])
            ->where('starts_at', '<', $endTime)
            ->where('ends_at', '>', $startTime)
            ->when($exceptId !== null, fn (Builder $builder) => $builder->where('id', '!=', $exceptId))
            ->first();

        if ($sectionConflict instanceof Timetable) {
            $sectionLabel = $this->conflictClassSectionLabel($sectionConflict) ?: 'the selected section';
            $subjectName = $sectionConflict->classSubject?->subject?->name ?? 'another subject';
            $conflictTeacher = trim(($sectionConflict->teacherAssignment?->teacher?->first_name ?? '').' '.($sectionConflict->teacherAssignment?->teacher?->last_name ?? ''));
            $teacherContext = $conflictTeacher !== '' ? " with {$conflictTeacher}" : '';
            $start = substr((string) $sectionConflict->starts_at, 0, 5);
            $end = substr((string) $sectionConflict->ends_at, 0, 5);
            $dayName = $this->weekdayName((int) $data['weekday']);

            throw ValidationException::withMessages([
                'starts_at' => ["Cannot save: {$sectionLabel} already has {$subjectName}{$teacherContext} scheduled on {$dayName} ({$start}–{$end})."],
            ]);
        }

        $assignment = TeacherAssignment::query()->with('teacher')->whereKey($data['teacher_assignment_id'])->lockForUpdate()->firstOrFail();
        $teacherConflict = Timetable::query()
            ->with(['classSubject.subject', 'section.schoolClass.gradeLevel'])
            ->where('school_id', $data['school_id'])
            ->where('academic_year_id', $data['academic_year_id'])
            ->where('weekday', $data['weekday'])
            ->when(! empty($data['term_id']), fn (Builder $builder) => $builder->where(
                fn (Builder $termQuery) => $termQuery->whereNull('term_id')->orWhere('term_id', $data['term_id']),
            ))
            ->whereIn('status', ['draft', 'pending', 'approved'])
            ->where('starts_at', '<', $endTime)
            ->where('ends_at', '>', $startTime)
            ->when($exceptId !== null, fn (Builder $builder) => $builder->where('id', '!=', $exceptId))
            ->whereHas('teacherAssignment', fn (Builder $builder) => $builder->where('teacher_id', $assignment->teacher_id))
            ->first();

        if ($teacherConflict instanceof Timetable) {
            $teacherName = trim(($assignment->teacher?->first_name ?? '').' '.($assignment->teacher?->last_name ?? '')) ?: 'This teacher';
            $subjectName = $teacherConflict->classSubject?->subject?->name ?? 'another subject';
            $classSection = $this->conflictClassSectionLabel($teacherConflict);
            $start = substr((string) $teacherConflict->starts_at, 0, 5);
            $end = substr((string) $teacherConflict->ends_at, 0, 5);
            $dayName = $this->weekdayName((int) $data['weekday']);
            $classContext = $classSection !== '' ? " ({$classSection})" : '';
            $message = "Cannot save: {$teacherName} is already scheduled to teach {$subjectName}{$classContext} on {$dayName} ({$start}–{$end}).";

            throw ValidationException::withMessages([
                'teacher_assignment_id' => [$message],
                'starts_at' => [$message],
            ]);
        }
    }

    private function normalizeDbTime(string $time): string
    {
        return strlen($time) === 5 ? "{$time}:00" : $time;
    }

    private function conflictClassSectionLabel(Timetable $entry): string
    {
        $grade = $entry->section?->schoolClass?->gradeLevel?->name;
        $schoolClass = $entry->section?->schoolClass?->name;
        $section = $entry->section?->name;

        return implode(' · ', array_filter([
            $grade,
            $schoolClass,
            $section !== null && $section !== '' ? "Section {$section}" : null,
        ]));
    }

    /** @return array<string, mixed> */
    private function scheduleDataFromEntry(Timetable $entry): array
    {
        return [
            'school_id' => (int) $entry->school_id,
            'academic_year_id' => (int) $entry->academic_year_id,
            'term_id' => $entry->term_id !== null ? (int) $entry->term_id : null,
            'section_id' => (int) $entry->section_id,
            'class_subject_id' => (int) $entry->class_subject_id,
            'teacher_assignment_id' => (int) $entry->teacher_assignment_id,
            'weekday' => (int) $entry->weekday,
            'period_number' => (int) $entry->period_number,
            'starts_at' => substr((string) $entry->starts_at, 0, 5),
            'ends_at' => substr((string) $entry->ends_at, 0, 5),
        ];
    }

    private function weekdayName(int $weekday): string
    {
        return match ($weekday) {
            1 => 'Monday',
            2 => 'Tuesday',
            3 => 'Wednesday',
            4 => 'Thursday',
            5 => 'Friday',
            6 => 'Saturday',
            default => 'Day '.$weekday,
        };
    }

    private function authorizeManage(User $user, int $schoolId): void
    {
        abort_unless($user->hasRole('record_officer') && $user->hasPermissionTo('timetables.manage'), 403);
        abort_unless($user->schools()->where('schools.id', $schoolId)->wherePivot('status', 'active')->exists(), 404);
    }

    /** @param array<string, mixed> $data */
    private function lockScheduleScope(array $data): void
    {
        $assignment = TeacherAssignment::query()->findOrFail($data['teacher_assignment_id']);
        Teacher::query()->whereKey($assignment->teacher_id)->lockForUpdate()->firstOrFail();
        Section::query()->whereKey($data['section_id'])->lockForUpdate()->firstOrFail();

        if (DB::connection()->getDriverName() === 'pgsql') {
            $teacherKey = sprintf(
                'ems:timetable:teacher:%d:%d:%d:%d',
                (int) $data['school_id'],
                (int) $assignment->teacher_id,
                (int) $data['academic_year_id'],
                (int) $data['weekday'],
            );
            $sectionKey = sprintf(
                'ems:timetable:section:%d:%d:%d:%d',
                (int) $data['school_id'],
                (int) $data['section_id'],
                (int) $data['academic_year_id'],
                (int) $data['weekday'],
            );
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?)), pg_advisory_xact_lock(hashtext(?))', [$teacherKey, $sectionKey]);
        }
    }

    private function authorizeReview(User $user, int $schoolId): void
    {
        abort_unless($user->hasRole('director') && $user->hasPermissionTo('timetables.review'), 403);
        abort_unless($user->schools()->where('schools.id', $schoolId)->wherePivot('status', 'active')->exists(), 404);
    }

    /** @return array<int, string> */
    private function resourceRelations(): array
    {
        return ['academicYear', 'term', 'section.schoolClass.gradeLevel', 'classSubject.subject', 'teacherAssignment.teacher'];
    }
}
