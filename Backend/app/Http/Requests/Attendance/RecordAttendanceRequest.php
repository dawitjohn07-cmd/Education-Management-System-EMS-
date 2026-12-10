<?php

namespace App\Http\Requests\Attendance;

use App\Models\AttendanceSession;
use App\Models\Section;
use App\Models\StudentEnrollment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RecordAttendanceRequest extends FormRequest
{
    public function authorize(): bool|Response
    {
        $user = $this->user();

        if (! $user instanceof User) {
            return false;
        }

        $canRecordAttendance = $user->hasRole('teacher');

        if (! $canRecordAttendance) {
            return false;
        }

        $section = Section::query()->find($this->integer('section_id'));

        if ($section === null) {
            return true;
        }

        return Gate::forUser($user)->inspect('record', [AttendanceSession::class, $section]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $sectionId = $this->integer('section_id');
        $section = Section::query()->with('schoolClass')->find($sectionId);
        $academicYearId = $section?->schoolClass->academic_year_id ?? 0;
        $schoolClassId = $section?->schoolClass->id ?? 0;
        $sessionType = $this->string('session_type')->toString();
        $periodNumber = $sessionType === 'periodic' ? $this->integer('period_number') : 0;

        return [
            'section_id' => [
                'required',
                'integer',
                'exists:sections,id',
                Rule::unique('attendance_sessions', 'section_id')
                    ->where('attendance_date', $this->input('attendance_date'))
                    ->where('session_type', $sessionType)
                    ->where('period_number', $periodNumber),
            ],
            'attendance_date' => [
                'required',
                'date_format:Y-m-d',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value)) {
                        return;
                    }

                    $today = CarbonImmutable::now((string) config('app.timezone', 'Africa/Addis_Ababa'))->toDateString();

                    if ($value > $today) {
                        $fail('Attendance cannot be recorded for a future date.');
                    }
                },
            ],
            'session_type' => ['required', Rule::in(['daily', 'periodic', 'homeroom'])],
            'period_number' => [
                'nullable',
                'required_if:session_type,periodic',
                'prohibited_unless:session_type,periodic',
                'integer',
                'min:1',
            ],
            'records' => ['required', 'array', 'min:1'],
            'records.*.student_enrollment_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('student_enrollments', 'id')
                    ->where('section_id', $sectionId)
                    ->where('school_class_id', $schoolClassId)
                    ->where('academic_year_id', $academicYearId)
                    ->where('status', 'active'),
            ],
            'records.*.status' => ['required', Rule::in(['present', 'absent', 'late', 'excused'])],
            'records.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'section_id.unique' => 'An attendance session has already been recorded for this section, date, and session type.',
            'attendance_date.date_format' => 'Attendance date must be a valid calendar date (YYYY-MM-DD).',
            'attendance_date.before_or_equal' => 'Attendance cannot be recorded for a future date.',
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('section_id')) {
                return;
            }

            $section = Section::query()
                ->with('schoolClass.gradeLevel')
                ->find($this->integer('section_id'));

            if ($section === null) {
                return;
            }

            $records = $this->input('records', []);

            if (! is_array($records) || $records === []) {
                return;
            }

            foreach (array_keys($records) as $index) {
                if ($validator->errors()->has("records.{$index}.student_enrollment_id")) {
                    return;
                }
            }

            $enrollmentIds = collect($records)
                ->pluck('student_enrollment_id')
                ->filter(fn (mixed $id): bool => is_numeric($id))
                ->map(fn (mixed $id): int => (int) $id)
                ->unique()
                ->values();

            if ($enrollmentIds->isEmpty()) {
                return;
            }

            $validEnrollmentIds = StudentEnrollment::query()
                ->whereIn('id', $enrollmentIds)
                ->whereHas('student', function (Builder $studentQuery) use ($section): void {
                    $studentQuery->where('school_id', $section->schoolClass->gradeLevel->school_id);
                })
                ->pluck('id')
                ->all();

            foreach ($records as $index => $record) {
                if (! is_array($record) || ! isset($record['student_enrollment_id'])) {
                    continue;
                }

                if (! in_array((int) $record['student_enrollment_id'], $validEnrollmentIds, true)) {
                    $validator->errors()->add(
                        "records.{$index}.student_enrollment_id",
                        'The selected student enrollment does not belong to this school.',
                    );
                }
            }
        }];
    }
}
