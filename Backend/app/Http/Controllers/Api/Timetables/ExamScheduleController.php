<?php

namespace App\Http\Controllers\Api\Timetables;

use App\Http\Controllers\Controller;
use App\Http\Resources\Timetables\ExamScheduleResource;
use App\Models\ExamSchedule;
use App\Models\School;
use App\Models\Section;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ExamScheduleController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $filters = $request->validate([
            'school_id' => ['sometimes', 'integer', 'exists:schools,id'],
            'academic_year_id' => ['sometimes', 'integer', 'exists:academic_years,id'],
            'section_id' => ['sometimes', 'integer', 'exists:sections,id'],
            'term_id' => ['sometimes', 'nullable', 'integer', 'exists:terms,id'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $schedules = $this->visibleTo($user)
            ->when(isset($filters['school_id']), fn (Builder $query) => $query->where('school_id', $filters['school_id']))
            ->when(isset($filters['academic_year_id']), fn (Builder $query) => $query->where('academic_year_id', $filters['academic_year_id']))
            ->when(isset($filters['section_id']), fn (Builder $query) => $query->where('section_id', $filters['section_id']))
            ->when(isset($filters['term_id']), fn (Builder $query) => $query->where('term_id', $filters['term_id']))
            ->with($this->resourceRelations())
            ->orderBy('exam_date')
            ->orderBy('starts_at')
            ->paginate($filters['per_page'] ?? 50);

        return ExamScheduleResource::collection($schedules);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $validated = $this->validateExamSchedule($request);
        $this->authorizeManage($user, (int) $validated['school_id']);

        $schedule = DB::transaction(function () use ($validated, $user): ExamSchedule {
            $this->assertReferencesMatch($validated);
            $this->assertNoConflicts($validated);

            return ExamSchedule::query()->create([
                ...$validated,
                'created_by' => $user->id,
                'status' => 'draft',
            ]);
        });

        return (new ExamScheduleResource($schedule->load($this->resourceRelations())))->response()->setStatusCode(201);
    }

    public function show(Request $request, ExamSchedule $examSchedule): ExamScheduleResource
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless($this->visibleTo($user)->whereKey($examSchedule->id)->exists(), 404);

        return new ExamScheduleResource($examSchedule->load($this->resourceRelations()));
    }

    public function update(Request $request, ExamSchedule $examSchedule): ExamScheduleResource
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $this->authorizeManage($user, (int) $examSchedule->school_id);
        abort_unless(in_array($examSchedule->status, ['draft', 'rejected'], true), 409);

        $validated = $this->validateExamSchedule($request);
        $this->authorizeManage($user, (int) $validated['school_id']);

        $examSchedule = DB::transaction(function () use ($validated, $examSchedule): ExamSchedule {
            $locked = ExamSchedule::query()->whereKey($examSchedule->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($locked->status, ['draft', 'rejected'], true), 409);
            $this->assertReferencesMatch($validated);
            $this->assertNoConflicts($validated, (int) $locked->id);
            $locked->fill($validated)->forceFill([
                'status' => 'draft',
                'submitted_by' => null,
                'submitted_at' => null,
                'reviewed_by' => null,
                'reviewed_at' => null,
                'review_note' => null,
            ])->save();

            return $locked->fresh()->load($this->resourceRelations());
        });

        return new ExamScheduleResource($examSchedule);
    }

    public function submit(Request $request, ExamSchedule $examSchedule): ExamScheduleResource
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $this->authorizeManage($user, (int) $examSchedule->school_id);
        abort_unless(in_array($examSchedule->status, ['draft', 'rejected'], true), 409);

        $examSchedule = DB::transaction(function () use ($examSchedule, $user): ExamSchedule {
            $locked = ExamSchedule::query()->whereKey($examSchedule->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($locked->status, ['draft', 'rejected'], true), 409);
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

        return new ExamScheduleResource($examSchedule->fresh()->load($this->resourceRelations()));
    }

    public function review(Request $request, ExamSchedule $examSchedule): ExamScheduleResource
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $this->authorizeReview($user, (int) $examSchedule->school_id);

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'review_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $examSchedule = DB::transaction(function () use ($examSchedule, $validated, $user): ExamSchedule {
            $locked = ExamSchedule::query()->whereKey($examSchedule->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'pending', 409);
            $locked->forceFill([
                'status' => $validated['decision'],
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'review_note' => $validated['review_note'] ?? null,
            ])->save();

            return $locked;
        });

        return new ExamScheduleResource($examSchedule->fresh()->load($this->resourceRelations()));
    }

    public function destroy(Request $request, ExamSchedule $examSchedule): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $this->authorizeManage($user, (int) $examSchedule->school_id);
        abort_unless($examSchedule->status === 'draft', 409);

        DB::transaction(function () use ($examSchedule): void {
            $locked = ExamSchedule::query()->whereKey($examSchedule->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'draft', 409);
            $locked->delete();
        });

        return response()->json(['message' => 'Exam schedule deleted.']);
    }

    // ─── Visibility ───────────────────────────────────────────────────────────

    private function visibleTo(User $user): Builder
    {
        $query = ExamSchedule::query();
        $allStatuses = ['draft', 'pending', 'approved', 'rejected'];

        if (($user->hasRole('record_officer') || $user->hasRole('director')) && $user->hasPermissionTo('academics.manage')) {
            $schoolIds = $user->schools()->wherePivot('status', 'active')->select('schools.id');

            return $query->whereIn('school_id', $schoolIds)->whereIn('status', $allStatuses);
        }

        if ($user->hasRole('teacher')) {
            $teacher = $user->teacherProfile;
            if ($teacher === null || $teacher->status !== 'active' || ! $user->hasPermissionTo('timetables.view')) {
                return $query->whereRaw('1 = 0');
            }

            return $query->where('status', 'approved')
                ->where('teacher_id', $teacher->id)
                ->whereIn('school_id', $user->schools()->wherePivot('status', 'active')->select('schools.id'));
        }

        if ($user->hasRole('student') && $user->studentProfile !== null) {
            $sectionIds = $user->studentProfile->enrollments()->where('status', 'active')->select('section_id');

            return $query->where('status', 'approved')->whereIn('section_id', $sectionIds);
        }

        if ($user->hasRole('parent') && $user->parentProfile !== null) {
            $sectionIds = StudentEnrollment::query()
                ->whereIn('student_id', $user->parentProfile->students()->select('students.id'))
                ->where('status', 'active')
                ->select('section_id');

            return $query->where('status', 'approved')->whereIn('section_id', $sectionIds);
        }

        if ($user->hasRole('education_officer') && $user->hasPermissionTo('reports.view_region')) {
            $officer = $user->educationOfficerProfile;
            if ($officer?->access_level === 'global') {
                return $query->where('status', 'approved');
            }
            if ($officer?->access_level === 'regional' && $officer->region_id !== null) {
                return $query->where('status', 'approved')
                    ->whereIn('school_id', School::query()->where('region_id', $officer->region_id)->select('id'));
            }
            if ($officer?->access_level === 'school' && $officer->school_id !== null) {
                return $query->where('status', 'approved')->where('school_id', $officer->school_id);
            }
        }

        return $query->whereRaw('1 = 0');
    }

    // ─── Validation helpers ───────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function validateExamSchedule(Request $request): array
    {
        return $request->validate([
            'school_id' => ['required', 'integer', 'exists:schools,id'],
            'academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')->where('school_id', $request->integer('school_id'))],
            'term_id' => ['nullable', 'integer', 'exists:terms,id'],
            'school_class_id' => ['required', 'integer', 'exists:school_classes,id'],
            'section_id' => ['required', 'integer', 'exists:sections,id'],
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'teacher_id' => ['required', 'integer', 'exists:teachers,id'],
            'title' => ['required', 'string', 'max:255'],
            'exam_date' => ['required', 'date'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'room' => ['nullable', 'string', 'max:100'],
        ]);
    }

    /** @param array<string, mixed> $data */
    private function assertReferencesMatch(array $data): void
    {
        $section = Section::query()->with(['schoolClass.gradeLevel', 'schoolClass.academicYear'])->find($data['section_id']);
        $teacher = Teacher::query()->find($data['teacher_id']);
        $subject = Subject::query()->find($data['subject_id']);
        $teacherIsAssigned = $section !== null && TeacherAssignment::query()
            ->where('teacher_id', $data['teacher_id'])
            ->whereHas('classSubject', fn (Builder $query) => $query
                ->where('section_id', $section->id)
                ->where('subject_id', $data['subject_id']))
            ->exists();
        $termMatchesYear = empty($data['term_id']) || DB::table('terms')
            ->where('id', $data['term_id'])
            ->where('academic_year_id', $data['academic_year_id'])
            ->exists();

        $valid = $section !== null
            && $teacher !== null
            && $subject !== null
            && (int) $section->school_class_id === (int) $data['school_class_id']
            && (int) $section->schoolClass?->academic_year_id === (int) $data['academic_year_id']
            && (int) $section->schoolClass?->academicYear?->school_id === (int) $data['school_id']
            && (int) $section->schoolClass?->gradeLevel?->school_id === (int) $data['school_id']
            && (int) $subject->school_id === (int) $data['school_id']
            && (int) $teacher->school_id === (int) $data['school_id']
            && $teacher->status === 'active'
            && $teacherIsAssigned
            && $termMatchesYear;

        if (! $valid) {
            throw ValidationException::withMessages([
                'section_id' => 'The school, year, class, section, subject, teacher, and term must all belong together.',
            ]);
        }
    }

    /** @param array<string, mixed> $data */
    private function assertNoConflicts(array $data, ?int $exceptId = null): void
    {
        $sectionConflict = ExamSchedule::query()
            ->where('section_id', $data['section_id'])
            ->where('exam_date', $data['exam_date'])
            ->where('status', '!=', 'rejected')
            ->where('starts_at', '<', $data['ends_at'])
            ->where('ends_at', '>', $data['starts_at'])
            ->when($exceptId !== null, fn (Builder $builder) => $builder->where('id', '!=', $exceptId))
            ->exists();

        $teacherConflict = ExamSchedule::query()
            ->where('teacher_id', $data['teacher_id'])
            ->where('exam_date', $data['exam_date'])
            ->where('status', '!=', 'rejected')
            ->where('starts_at', '<', $data['ends_at'])
            ->where('ends_at', '>', $data['starts_at'])
            ->when($exceptId !== null, fn (Builder $builder) => $builder->where('id', '!=', $exceptId))
            ->exists();

        if ($sectionConflict || $teacherConflict) {
            throw ValidationException::withMessages([
                'starts_at' => 'This exam slot conflicts with another exam for the same section or teacher on the same date.',
            ]);
        }
    }

    // ─── Authorization ────────────────────────────────────────────────────────

    private function authorizeManage(User $user, int $schoolId): void
    {
        abort_unless($user->hasRole('record_officer') && $user->hasPermissionTo('academics.manage'), 403);
        abort_unless($user->schools()->where('schools.id', $schoolId)->wherePivot('status', 'active')->exists(), 404);
    }

    private function authorizeReview(User $user, int $schoolId): void
    {
        abort_unless($user->hasRole('director') && $user->hasPermissionTo('timetables.review'), 403);
        abort_unless($user->schools()->where('schools.id', $schoolId)->wherePivot('status', 'active')->exists(), 404);
    }

    // ─── Resource relations ───────────────────────────────────────────────────

    /** @return array<int, string> */
    private function resourceRelations(): array
    {
        return ['academicYear', 'term', 'schoolClass.gradeLevel', 'section', 'subject', 'teacher'];
    }
}
