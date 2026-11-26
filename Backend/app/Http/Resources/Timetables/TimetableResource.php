<?php

namespace App\Http\Resources\Timetables;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TimetableResource extends JsonResource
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
            'class_subject_id' => $this->class_subject_id,
            'teacher_assignment_id' => $this->teacher_assignment_id,
            'section' => $this->whenLoaded('section', fn () => $this->section->name),
            'school_class' => $this->whenLoaded('section', fn () => $this->section->schoolClass?->name),
            'grade' => $this->whenLoaded('section', fn () => $this->section->schoolClass?->gradeLevel?->name),
            'subject' => $this->whenLoaded('classSubject', fn () => $this->classSubject->subject?->name),
            'teacher' => $this->whenLoaded('teacherAssignment', fn () => [
                'id' => $this->teacherAssignment->teacher?->id,
                'name' => trim(($this->teacherAssignment->teacher?->first_name ?? '').' '.($this->teacherAssignment->teacher?->last_name ?? '')),
            ]),
            'weekday' => $this->weekday,
            'period_number' => $this->period_number,
            'starts_at' => substr((string) $this->starts_at, 0, 5),
            'ends_at' => substr((string) $this->ends_at, 0, 5),
            'status' => $this->status,
            'review_note' => $this->review_note,
        ];
    }
}
