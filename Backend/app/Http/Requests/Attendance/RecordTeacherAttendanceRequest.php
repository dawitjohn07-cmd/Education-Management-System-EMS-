<?php

namespace App\Http\Requests\Attendance;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordTeacherAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user instanceof User || ! $user->hasRole('record_officer')) {
            return false;
        }

        return true;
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
            'attendance_date' => ['required', 'date', 'before_or_equal:today'],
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
