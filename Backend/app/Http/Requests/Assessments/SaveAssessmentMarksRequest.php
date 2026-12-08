<?php

namespace App\Http\Requests\Assessments;

use App\Models\Assessment;
use App\Models\StudentEnrollment;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveAssessmentMarksRequest extends FormRequest
{
    public function authorize(): bool|Response
    {
        $user = $this->user();
        $assessment = $this->route('assessment');

        if (! $user instanceof User || ! $assessment instanceof Assessment) {
            return false;
        }

        return Gate::forUser($user)->inspect('manageMarks', $assessment);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $assessment = $this->route('assessment');
        $assessment = $assessment instanceof Assessment ? $assessment : null;
        $maximumMarks = $assessment?->maximum_marks ?? 0;

        return [
            'marks' => ['required', 'array', 'min:1'],
            'marks.*.student_enrollment_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('student_enrollments', 'id')
                    ->where('academic_year_id', $assessment?->academic_year_id ?? 0)
                    ->where('school_class_id', $assessment?->school_class_id ?? 0)
                    ->where('section_id', $assessment?->section_id ?? 0)
                    ->where('status', 'active'),
            ],
            'marks.*.marks_obtained' => ['nullable', 'numeric', 'min:0', 'max:'.$maximumMarks],
            'marks.*.is_absent' => ['sometimes', 'boolean'],
            'marks.*.feedback' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $assessment = $this->route('assessment');

            if (! $assessment instanceof Assessment || $validator->errors()->has('marks')) {
                return;
            }

            $records = $this->input('marks', []);

            if (! is_array($records)) {
                return;
            }

            foreach ($records as $index => $record) {
                if (! is_array($record)) {
                    continue;
                }

                $isAbsent = filter_var($record['is_absent'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $rawMarks = $record['marks_obtained'] ?? null;
                $hasMarks = $rawMarks !== null && $rawMarks !== '';

                if (! $isAbsent && ! $hasMarks) {
                    $validator->errors()->add(
                        "marks.{$index}.marks_obtained",
                        'Enter a numeric score or mark the student as absent.',
                    );
                }
            }

            $validEnrollmentIds = StudentEnrollment::query()
                ->whereIn('id', collect($records)->pluck('student_enrollment_id')->filter())
                ->whereHas('student', function (Builder $query) use ($assessment): void {
                    $query->where('school_id', $assessment->school_id);
                })
                ->pluck('id')
                ->map(fn (mixed $id): int => (int) $id)
                ->all();

            foreach ($records as $index => $record) {
                if (! is_array($record) || ! isset($record['student_enrollment_id'])) {
                    continue;
                }

                if (! in_array((int) $record['student_enrollment_id'], $validEnrollmentIds, true)) {
                    $validator->errors()->add(
                        "marks.{$index}.student_enrollment_id",
                        'The selected student must be actively enrolled in this assessment school and section.',
                    );
                }
            }
        }];
    }
}
