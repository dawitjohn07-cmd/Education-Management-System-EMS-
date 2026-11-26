<?php

namespace App\Http\Requests\Attendance;

use App\Models\AttendanceSession;
use App\Models\StudentEnrollment;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateAttendanceRequest extends FormRequest
{
    public function authorize(): bool|Response
    {
        $user = $this->user();
        $attendanceSession = $this->route('attendanceSession');

        if (! $user instanceof User || ! $attendanceSession instanceof AttendanceSession) {
            return false;
        }

        return Gate::forUser($user)->inspect('update', $attendanceSession);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $attendanceSession = $this->route('attendanceSession');

        if (! $attendanceSession instanceof AttendanceSession) {
            return [];
        }

        return [
            'records' => ['required', 'array', 'min:1'],
            'records.*.student_enrollment_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('student_enrollments', 'id')
                    ->where('section_id', $attendanceSession->section_id)
                    ->where('school_class_id', $attendanceSession->section->school_class_id)
                    ->where('academic_year_id', $attendanceSession->academic_year_id)
                    ->where('status', 'active'),
            ],
            'records.*.status' => ['required', Rule::in(['present', 'absent', 'late', 'excused'])],
            'records.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $attendanceSession = $this->route('attendanceSession');
            $records = $this->input('records', []);

            if (! $attendanceSession instanceof AttendanceSession || ! is_array($records)) {
                return;
            }

            foreach (array_keys($records) as $index) {
                if ($validator->errors()->has("records.{$index}.student_enrollment_id")) {
                    return;
                }
            }

            $enrollmentIds = collect($records)
                ->pluck('student_enrollment_id')
                ->map(fn (mixed $id): int => (int) $id)
                ->unique()
                ->values();

            $validIds = StudentEnrollment::query()
                ->whereIn('id', $enrollmentIds)
                ->whereHas('student', function (Builder $query) use ($attendanceSession): void {
                    $query->where('school_id', $attendanceSession->school_id);
                })
                ->pluck('id')
                ->all();

            foreach ($records as $index => $record) {
                if (! is_array($record) || ! isset($record['student_enrollment_id'])) {
                    continue;
                }

                if (! in_array((int) $record['student_enrollment_id'], $validIds, true)) {
                    $validator->errors()->add(
                        "records.{$index}.student_enrollment_id",
                        'The selected student enrollment does not belong to this school.',
                    );
                }
            }
        }];
    }
}
