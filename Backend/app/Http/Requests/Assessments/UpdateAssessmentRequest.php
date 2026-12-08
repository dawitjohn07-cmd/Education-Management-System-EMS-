<?php

namespace App\Http\Requests\Assessments;

use App\Http\Controllers\Api\Assessments\AssessmentController;
use App\Models\Assessment;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateAssessmentRequest extends FormRequest
{
    public function authorize(): bool|Response
    {
        $user = $this->user();
        $assessment = $this->route('assessment');

        if (! $user instanceof User || ! $assessment instanceof Assessment) {
            return false;
        }

        return Gate::forUser($user)->inspect('update', $assessment);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'term_id' => ['sometimes', 'nullable', 'integer', 'exists:terms,id'],
            'title' => ['sometimes', 'required', 'string', 'max:180'],
            'type' => ['sometimes', 'required', 'string', 'max:80'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'instructions' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'attachment' => ['sometimes', 'nullable', 'file', 'mimes:'.AssessmentController::ATTACHMENT_ALLOWED_MIMES, 'max:'.AssessmentController::ATTACHMENT_MAX_KB],
            'remove_attachment' => ['sometimes', 'boolean'],
            'maximum_marks' => ['sometimes', 'required', 'numeric', 'gt:0', 'max:1000000'],
            'assessment_date' => ['sometimes', 'nullable', 'date'],
            'submission_deadline' => [
                'sometimes',
                'nullable',
                'date',
                Rule::when($this->filled('assessment_date'), ['after_or_equal:assessment_date']),
            ],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $assessment = $this->route('assessment');

            if (! $assessment instanceof Assessment || $validator->errors()->hasAny(['term_id', 'maximum_marks'])) {
                return;
            }

            if ($this->has('term_id') && $this->integer('term_id') > 0) {
                $termMatchesYear = $assessment->academicYear->terms()
                    ->whereKey($this->integer('term_id'))
                    ->exists();

                if (! $termMatchesYear) {
                    $validator->errors()->add('term_id', 'The selected term must belong to the assessment academic year.');
                }
            }

            $maximumMarks = (float) $this->input('maximum_marks', $assessment->maximum_marks);
            $hasMarksAboveNewMaximum = $assessment->marks()
                ->where('marks_obtained', '>', $maximumMarks)
                ->exists();

            if ($hasMarksAboveNewMaximum) {
                $validator->errors()->add('maximum_marks', 'The maximum cannot be lower than marks already entered.');
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'attachment.mimes' => 'The attachment must be a PDF, DOC, DOCX, TXT, JPG, or PNG file.',
            'attachment.max' => 'The attachment must not be larger than 10 MB.',
        ];
    }
}
