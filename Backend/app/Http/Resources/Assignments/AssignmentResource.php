<?php

namespace App\Http\Resources\Assignments;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AssignmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'school_id' => $this->school_id,
            'academic_year_id' => $this->academic_year_id,
            'academic_year' => $this->whenLoaded('academicYear', fn () => $this->academicYear->name),
            'term_id' => $this->term_id,
            'term' => $this->whenLoaded('term', fn () => $this->term?->name),
            'section_id' => $this->section_id,
            'section' => $this->whenLoaded('section', fn () => $this->section->name),
            'school_class' => $this->whenLoaded('section', fn () => $this->section->schoolClass?->name),
            'grade' => $this->whenLoaded('section', fn () => $this->section->schoolClass?->gradeLevel?->name),
            'subject' => $this->whenLoaded('classSubject', fn () => $this->classSubject->subject?->name),
            'class_subject_id' => $this->class_subject_id,
            'teacher_assignment_id' => $this->teacher_assignment_id,
            'teacher' => $this->whenLoaded('teacherAssignment', fn () => trim(
                ($this->teacherAssignment->teacher?->first_name ?? '').' '.($this->teacherAssignment->teacher?->last_name ?? ''),
            )),
            'created_by' => $this->created_by,
            'title' => $this->title,
            'instructions' => $this->instructions,
            'attachment' => $this->attachment_storage_path === null ? null : [
                'original_name' => $this->attachment_original_name,
                'mime_type' => $this->attachment_mime_type,
                'size_bytes' => $this->attachment_size_bytes === null ? null : (int) $this->attachment_size_bytes,
            ],
            'due_at' => $this->due_at?->toIso8601String(),
            'maximum_score' => $this->maximum_score,
            'status' => $this->status,
            'published_at' => $this->published_at?->toIso8601String(),
            'linked_children' => $this->when(
                array_key_exists('linked_children', $this->resource->getAttributes()),
                fn () => $this->resource->getAttribute('linked_children'),
            ),
            'submissions' => $this->whenLoaded('submissions', fn (): array => AssignmentSubmissionResource::collection($this->submissions)->resolve($request)),
        ];
    }
}
