<?php

namespace App\Http\Resources\Assignments;

use App\Models\AssignmentSubmission;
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
            'due_at' => $this->due_at?->toIso8601String(),
            'maximum_score' => $this->maximum_score,
            'status' => $this->status,
            'published_at' => $this->published_at?->toIso8601String(),
            'submissions' => $this->whenLoaded('submissions', fn (): array => $this->submissions->map(
                fn (AssignmentSubmission $submission): array => [
                    'id' => $submission->id,
                    'student_enrollment_id' => $submission->student_enrollment_id,
                    'student' => [
                        'id' => $submission->studentEnrollment->student->id,
                        'registration_number' => $submission->studentEnrollment->student->registration_number,
                        'name' => trim($submission->studentEnrollment->student->first_name.' '.$submission->studentEnrollment->student->last_name),
                    ],
                    'answer' => $submission->answer,
                    'status' => $submission->status,
                    'submitted_at' => $submission->submitted_at?->toIso8601String(),
                    'score' => $submission->score,
                    'feedback' => $submission->feedback,
                    'graded_at' => $submission->graded_at?->toIso8601String(),
                ],
            )->all()),
        ];
    }
}
