<?php

namespace App\Http\Resources\Timetables;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExamScheduleResource extends JsonResource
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
            'school_class_id' => $this->school_class_id,
            'school_class' => $this->whenLoaded('schoolClass', fn () => $this->schoolClass?->name),
            'grade' => $this->whenLoaded('schoolClass', fn () => $this->schoolClass?->gradeLevel?->name),
            'section_id' => $this->section_id,
            'section' => $this->whenLoaded('section', fn () => $this->section?->name),
            'subject_id' => $this->subject_id,
            'subject' => $this->whenLoaded('subject', fn () => $this->subject?->name),
            'teacher_id' => $this->teacher_id,
            'teacher' => $this->whenLoaded('teacher', fn () => $this->teacher === null ? null : [
                'id' => $this->teacher->id,
                'name' => trim($this->teacher->first_name.' '.$this->teacher->last_name),
            ]),
            'title' => $this->title,
            'exam_date' => $this->exam_date?->toDateString(),
            'starts_at' => substr((string) $this->starts_at, 0, 5),
            'ends_at' => substr((string) $this->ends_at, 0, 5),
            'room' => $this->room,
            'status' => $this->status,
            'review_note' => $this->review_note,
        ];
    }
}
