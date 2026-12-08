<?php

namespace App\Http\Requests\Assessments;

use App\Http\Controllers\Api\Assessments\AssessmentController;
use App\Models\Assessment;
use App\Models\Section;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CreateAssessmentRequest extends FormRequest
{
    public function authorize(): bool|Response
    {
        $user = $this->user();

        if (! $user instanceof User || ! $user->hasRole('teacher') || ! $user->hasPermissionTo('assessments.manage')) {
            return false;
        }

        $section = Section::query()->find($this->integer('section_id'));
        $subject = Subject::query()->find($this->integer('subject_id'));

        if ($section === null || $subject === null) {
            return true;
        }

        return Gate::forUser($user)->inspect('create', [Assessment::class, $section, $subject]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'section_id' => ['required', 'integer', 'exists:sections,id'],
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'term_id' => ['nullable', 'integer', 'exists:terms,id'],
            'title' => ['required', 'string', 'max:180'],
            'type' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:10000'],
            'instructions' => ['nullable', 'string', 'max:10000'],
            'attachment' => ['nullable', 'file', 'mimes:'.AssessmentController::ATTACHMENT_ALLOWED_MIMES, 'max:'.AssessmentController::ATTACHMENT_MAX_KB],
            'maximum_marks' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'assessment_date' => ['nullable', 'date'],
            'submission_deadline' => [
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
            if ($validator->errors()->hasAny(['section_id', 'term_id'])) {
                return;
            }

            $section = Section::query()->with('schoolClass.academicYear')->find($this->integer('section_id'));
            $termId = $this->integer('term_id');

            if ($section === null || $termId === 0) {
                return;
            }

            $termMatchesYear = (int) $section->schoolClass->academic_year_id === (int) $section->schoolClass->academicYear->id
                && $section->schoolClass->academicYear->terms()->whereKey($termId)->exists();

            if (! $termMatchesYear) {
                $validator->errors()->add('term_id', 'The selected term must belong to the section academic year.');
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
