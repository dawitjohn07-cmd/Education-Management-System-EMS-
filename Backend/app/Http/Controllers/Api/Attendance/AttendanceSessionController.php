<?php

namespace App\Http\Controllers\Api\Attendance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\RecordAttendanceRequest;
use App\Http\Requests\Attendance\ReviewAttendanceRequest;
use App\Http\Requests\Attendance\UpdateAttendanceRequest;
use App\Http\Resources\Attendance\AttendanceSessionResource;
use App\Models\AttendanceSession;
use App\Models\Section;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AttendanceSessionController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('viewAny', AttendanceSession::class);

        $filters = $request->validate([
            'section_id' => ['sometimes', 'integer', 'exists:sections,id'],
            'attendance_date' => ['sometimes', 'date'],
            'from_date' => ['sometimes', 'required_with:to_date', 'date'],
            'to_date' => ['sometimes', 'date', 'after_or_equal:from_date'],
            'session_type' => ['sometimes', 'in:daily,periodic,homeroom'],
            'status' => ['sometimes', 'in:draft,submitted,approved,rejected'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $sessions = AttendanceSession::query()
            ->visibleTo($user)
            ->with($this->resourceRelations())
            ->when(
                isset($filters['section_id']),
                fn (Builder $query) => $query->where('section_id', $filters['section_id']),
            )
            ->when(
                isset($filters['attendance_date']),
                fn (Builder $query) => $query->whereDate('attendance_date', $filters['attendance_date']),
            )
            ->when(
                isset($filters['from_date']),
                fn (Builder $query) => $query->whereDate(
                    'attendance_date',
                    '>=',
                    $filters['from_date'],
                ),
            )
            ->when(
                isset($filters['to_date']),
                fn (Builder $query) => $query->whereDate('attendance_date', '<=', $filters['to_date']),
            )
            ->when(
                isset($filters['session_type']),
                fn (Builder $query) => $query->where('session_type', $filters['session_type']),
            )
            ->when(
                isset($filters['status']),
                fn (Builder $query) => $query->where('status', $filters['status']),
            )
            ->latest('attendance_date')
            ->latest('id')
            ->paginate($filters['per_page'] ?? 25);

        return AttendanceSessionResource::collection($sessions);
    }

    public function store(RecordAttendanceRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $attendanceSession = DB::transaction(function () use ($validated, $user): AttendanceSession {
            $section = Section::query()
                ->with(['schoolClass.gradeLevel', 'schoolClass.academicYear'])
                ->whereKey($validated['section_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $periodNumber = $validated['session_type'] === 'periodic' ? (int) ($validated['period_number'] ?? 0) : 0;
            $alreadyExists = AttendanceSession::query()
                ->where('section_id', $section->id)
                ->whereDate('attendance_date', $validated['attendance_date'])
                ->where('session_type', $validated['session_type'])
                ->where('period_number', $periodNumber)
                ->exists();

            if ($alreadyExists) {
                throw ValidationException::withMessages([
                    'section_id' => ['An attendance session has already been recorded for this section, date, and session type.'],
                ]);
            }

            $attendanceSession = AttendanceSession::query()->create([
                'school_id' => $section->schoolClass->gradeLevel->school_id,
                'academic_year_id' => $section->schoolClass->academic_year_id,
                'section_id' => $section->id,
                'recorded_by' => $user->id,
                'attendance_date' => $validated['attendance_date'],
                'session_type' => $validated['session_type'],
                'period_number' => $periodNumber,
                'status' => 'draft',
            ]);

            $attendanceSession->records()->createMany(
                collect($validated['records'])
                    ->map(fn (array $record): array => [
                        'student_enrollment_id' => $record['student_enrollment_id'],
                        'recorded_by' => $user->id,
                        'status' => $record['status'],
                        'notes' => $record['notes'] ?? null,
                        'marked_at' => now(),
                    ])
                    ->all(),
            );

            return $attendanceSession->load($this->resourceRelations());
        });

        return (new AttendanceSessionResource($attendanceSession))
            ->response()
            ->setStatusCode(201);
    }

    public function show(AttendanceSession $attendanceSession): AttendanceSessionResource
    {
        Gate::authorize('view', $attendanceSession);

        return new AttendanceSessionResource(
            $attendanceSession->load($this->resourceRelations()),
        );
    }

    public function update(
        UpdateAttendanceRequest $request,
        AttendanceSession $attendanceSession,
    ): AttendanceSessionResource {
        $validated = $request->validated();
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $attendanceSession = DB::transaction(function () use (
            $attendanceSession,
            $validated,
            $user,
        ): AttendanceSession {
            $lockedSession = AttendanceSession::query()
                ->whereKey($attendanceSession->id)
                ->lockForUpdate()
                ->firstOrFail();

            Gate::authorize('update', $lockedSession);
            $lockedSession->records()->delete();
            $lockedSession->records()->createMany(
                collect($validated['records'])
                    ->map(fn (array $record): array => [
                        'student_enrollment_id' => $record['student_enrollment_id'],
                        'recorded_by' => $user->id,
                        'status' => $record['status'],
                        'notes' => $record['notes'] ?? null,
                        'marked_at' => now(),
                    ])
                    ->all(),
            );

            return $lockedSession->load($this->resourceRelations());
        });

        return new AttendanceSessionResource($attendanceSession);
    }

    public function submit(AttendanceSession $attendanceSession): AttendanceSessionResource
    {
        $attendanceSession = DB::transaction(function () use ($attendanceSession): AttendanceSession {
            $lockedSession = AttendanceSession::query()
                ->whereKey($attendanceSession->id)
                ->lockForUpdate()
                ->firstOrFail();

            Gate::authorize('submit', $lockedSession);
            $lockedSession->forceFill([
                'status' => 'submitted',
                'submitted_at' => now(),
            ])->save();

            return $lockedSession->load($this->resourceRelations());
        });

        return new AttendanceSessionResource($attendanceSession);
    }

    public function review(
        ReviewAttendanceRequest $request,
        AttendanceSession $attendanceSession,
    ): AttendanceSessionResource {
        $validated = $request->validated();
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $attendanceSession = DB::transaction(function () use (
            $attendanceSession,
            $validated,
            $user,
        ): AttendanceSession {
            $lockedSession = AttendanceSession::query()
                ->whereKey($attendanceSession->id)
                ->lockForUpdate()
                ->firstOrFail();

            Gate::authorize('review', $lockedSession);
            $lockedSession->forceFill([
                'status' => $validated['decision'],
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'review_note' => $validated['review_note'] ?? null,
            ])->save();

            return $lockedSession->load($this->resourceRelations());
        });

        return new AttendanceSessionResource($attendanceSession);
    }

    /** @return array<int, string> */
    private function resourceRelations(): array
    {
        return [
            'section.schoolClass.gradeLevel',
            'section.schoolClass.academicYear',
            'records.studentEnrollment.student',
        ];
    }
}
