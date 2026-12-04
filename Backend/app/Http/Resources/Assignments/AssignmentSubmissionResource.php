<?php

namespace App\Http\Resources\Assignments;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AssignmentSubmissionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'student_enrollment_id' => $this->student_enrollment_id,
            'student' => [
                'id' => $this->studentEnrollment->student->id,
                'registration_number' => $this->studentEnrollment->student->registration_number,
                'name' => trim($this->studentEnrollment->student->first_name.' '.$this->studentEnrollment->student->last_name),
            ],
            'answer' => $this->answer,
            'status' => $this->status,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'score' => $this->score,
            'feedback' => $this->feedback,
            'graded_at' => $this->graded_at?->toIso8601String(),
        ];
    }
}
