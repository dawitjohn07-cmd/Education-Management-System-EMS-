<?php

namespace App\Http\Resources\Assignments;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AssignmentSubmissionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $dueAt = $this->resource->relationLoaded('assignment')
            ? $this->assignment?->due_at
            : null;
        $isLate = ($this->submitted_at !== null && $dueAt !== null)
            ? $this->submitted_at->gt($dueAt)
            : ($this->status === 'late');

        return [
            'id' => $this->id,
            'student_enrollment_id' => $this->student_enrollment_id,
            'student' => [
                'id' => $this->studentEnrollment->student->id,
                'registration_number' => $this->studentEnrollment->student->registration_number,
                'name' => trim($this->studentEnrollment->student->first_name.' '.$this->studentEnrollment->student->last_name),
            ],
            'answer' => $this->answer,
            'attachment' => $this->attachment_storage_path === null ? null : [
                'original_name' => $this->attachment_original_name,
                'mime_type' => $this->attachment_mime_type,
                'size_bytes' => $this->attachment_size_bytes === null ? null : (int) $this->attachment_size_bytes,
            ],
            'status' => $this->status,
            'is_late' => $isLate,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'score' => $this->score,
            'feedback' => $this->feedback,
            'graded_at' => $this->graded_at?->toIso8601String(),
        ];
    }
}
