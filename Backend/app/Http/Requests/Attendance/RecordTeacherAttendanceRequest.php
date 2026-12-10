<?php

namespace App\Http\Requests\Attendance;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordTeacherAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'teacher_id' => [
                'required',
                'integer',
                'exists:teachers,id',
                Rule::unique('teacher_attendance_records', 'teacher_id')
                    ->where('attendance_date', $this->input('attendance_date')),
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
            'status' => ['required', Rule::in(['present', 'absent', 'late', 'excused'])],
            'check_in_at' => ['nullable', 'required_with:check_out_at', 'date'],
            'check_out_at' => [
                'nullable',
                'date',
                'after:check_in_at',
            ],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
