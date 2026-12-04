<?php

namespace App\Http\Controllers\Api\Attendance;

use App\Http\Controllers\Controller;
use App\Http\Resources\Attendance\StudentAttendanceRecordResource;
use App\Models\AttendanceRecord;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class StudentAttendanceController extends Controller
{
    public function index(Request $request, Student $student): AnonymousResourceCollection
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_if($user->hasRole('record_officer'), 403, 'Attendance records are not available to record officers.');
        Gate::authorize('view', $student);

        $filters = $request->validate([
            'from_date' => ['sometimes', 'required_with:to_date', 'date'],
            'to_date' => ['sometimes', 'date', 'after_or_equal:from_date'],
            'session_type' => ['sometimes', 'in:daily,periodic,homeroom'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $records = AttendanceRecord::query()
            ->whereHas(
                'studentEnrollment',
                fn (Builder $query) => $query->where('student_id', $student->id),
            )
            ->with('attendanceSession:id,attendance_date,session_type,period_number')
            ->when(
                isset($filters['from_date']),
                fn (Builder $query) => $query->whereHas(
                    'attendanceSession',
                    fn (Builder $sessionQuery) => $sessionQuery->whereDate(
                        'attendance_date',
                        '>=',
                        $filters['from_date'],
                    ),
                ),
            )
            ->when(
                isset($filters['to_date']),
                fn (Builder $query) => $query->whereHas(
                    'attendanceSession',
                    fn (Builder $sessionQuery) => $sessionQuery->whereDate(
                        'attendance_date',
                        '<=',
                        $filters['to_date'],
                    ),
                ),
            )
            ->when(
                isset($filters['session_type']),
                fn (Builder $query) => $query->whereHas(
                    'attendanceSession',
                    fn (Builder $sessionQuery) => $sessionQuery->where(
                        'session_type',
                        $filters['session_type'],
                    ),
                ),
            )
            ->whereHas(
                'attendanceSession',
                fn (Builder $query) => $query->whereIn('status', ['submitted', 'approved']),
            )
            ->latest('marked_at')
            ->paginate($filters['per_page'] ?? 25);

        return StudentAttendanceRecordResource::collection($records);
    }
}
