<?php

namespace App\Http\Controllers\Api\Attendance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\RecordTeacherAttendanceRequest;
use App\Http\Resources\Attendance\TeacherAttendanceRecordResource;
use App\Models\Teacher;
use App\Models\TeacherAttendanceRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class TeacherAttendanceController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('viewAny', TeacherAttendanceRecord::class);

        $filters = $request->validate([
            'school_id' => ['sometimes', 'integer', 'exists:schools,id'],
            'teacher_id' => ['sometimes', 'integer', 'exists:teachers,id'],
            'attendance_date' => ['sometimes', 'date'],
            'from_date' => ['sometimes', 'required_with:to_date', 'date'],
            'to_date' => ['sometimes', 'date', 'after_or_equal:from_date'],
            'status' => ['sometimes', 'in:present,absent,late,excused'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $records = TeacherAttendanceRecord::query()
            ->visibleTo($user)
            ->with('teacher.user')
            ->when(
                isset($filters['school_id']),
                fn (Builder $query) => $query->where('school_id', $filters['school_id']),
            )
            ->when(
                isset($filters['teacher_id']),
                fn (Builder $query) => $query->where('teacher_id', $filters['teacher_id']),
            )
            ->when(
                isset($filters['attendance_date']),
                fn (Builder $query) => $query->whereDate('attendance_date', $filters['attendance_date']),
            )
            ->when(
                isset($filters['from_date']),
                fn (Builder $query) => $query->whereDate('attendance_date', '>=', $filters['from_date']),
            )
            ->when(
                isset($filters['to_date']),
                fn (Builder $query) => $query->whereDate('attendance_date', '<=', $filters['to_date']),
            )
            ->when(
                isset($filters['status']),
                fn (Builder $query) => $query->where('status', $filters['status']),
            )
            ->latest('attendance_date')
            ->latest('id')
            ->paginate($filters['per_page'] ?? 25);

        return TeacherAttendanceRecordResource::collection($records);
    }

    public function store(RecordTeacherAttendanceRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $teacher = Teacher::query()->findOrFail($validated['teacher_id']);
        Gate::authorize('create', [TeacherAttendanceRecord::class, $teacher]);

        $record = TeacherAttendanceRecord::query()->create([
            ...$validated,
            'school_id' => $teacher->school_id,
            'recorded_by' => $user->id,
        ]);

        return (new TeacherAttendanceRecordResource($record->load('teacher.user')))
            ->response()
            ->setStatusCode(201);
    }
}
