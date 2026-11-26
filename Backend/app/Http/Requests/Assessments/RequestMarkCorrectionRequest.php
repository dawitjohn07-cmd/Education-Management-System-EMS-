<?php

namespace App\Http\Requests\Assessments;

use App\Models\Assessment;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RequestMarkCorrectionRequest extends FormRequest
{
    public function authorize(): bool|Response
    {
        $user = $this->user();
        $assessment = $this->route('assessment');

        if (! $user instanceof User || ! $assessment instanceof Assessment) {
            return false;
        }

        return Gate::forUser($user)->inspect('requestCorrection', $assessment);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $assessment = $this->route('assessment');
        $maximumMarks = $assessment instanceof Assessment ? $assessment->maximum_marks : 0;

        return [
            'assessment_mark_id' => [
                'required',
                'integer',
                Rule::exists('assessment_marks', 'id')->where('assessment_id', $assessment?->id ?? 0),
            ],
            'requested_marks' => ['required', 'numeric', 'min:0', 'max:'.$maximumMarks],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('assessment_mark_id')) {
                return;
            }

            $mark = \App\Models\AssessmentMark::query()->find($this->integer('assessment_mark_id'));

            if ($mark !== null && $mark->corrections()->where('status', 'pending')->exists()) {
                $validator->errors()->add('assessment_mark_id', 'A correction request is already pending for this mark.');
            }
        }];
    }
}
