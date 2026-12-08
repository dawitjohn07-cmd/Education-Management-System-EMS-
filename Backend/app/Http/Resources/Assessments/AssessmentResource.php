<?php

namespace App\Http\Resources\Assessments;

use App\Models\AssessmentMark;
use App\Models\AssessmentWorkflowEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AssessmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'school_id' => $this->school_id,
            'academic_year_id' => $this->academic_year_id,
            'academic_year' => $this->whenLoaded('academicYear', fn (): string => $this->academicYear->name),
            'term' => $this->whenLoaded('term', fn (): ?array => $this->term === null ? null : [
                'id' => $this->term->id,
                'name' => $this->term->name,
                'sequence' => $this->term->sequence,
            ]),
            'school_class_id' => $this->school_class_id,
            'school_class' => $this->whenLoaded('schoolClass', fn (): array => [
                'id' => $this->schoolClass->id,
                'name' => $this->schoolClass->name,
                'grade' => $this->schoolClass->gradeLevel->name,
            ]),
            'section_id' => $this->section_id,
            'section' => $this->whenLoaded('section', fn (): array => [
                'id' => $this->section->id,
                'name' => $this->section->name,
            ]),
            'subject_id' => $this->subject_id,
            'subject' => $this->whenLoaded('subject', fn (): array => [
                'id' => $this->subject->id,
                'name' => $this->subject->name,
                'code' => $this->subject->code,
            ]),
            'teacher_id' => $this->teacher_id,
            'teacher' => $this->whenLoaded('teacher', fn (): array => [
                'id' => $this->teacher->id,
                'first_name' => $this->teacher->first_name,
                'last_name' => $this->teacher->last_name,
            ]),
            'created_by' => $this->created_by,
            'title' => $this->title,
            'type' => $this->type,
            'description' => $this->description,
            'instructions' => $this->instructions,
            'maximum_marks' => $this->maximum_marks,
            'assessment_date' => $this->assessment_date?->toDateString(),
            'submission_deadline' => $this->submission_deadline?->toIso8601String(),
            'status' => $this->status,
            'progress' => $this->when(
                is_array($this->getAttribute('grading_progress')),
                fn (): array => $this->getAttribute('grading_progress'),
            ),
            'result_batch' => $this->whenLoaded('resultBatch', fn (): ?array => $this->resultBatch === null ? null : [
                'id' => $this->resultBatch->id,
                'status' => $this->resultBatch->status,
                'revision' => $this->resultBatch->revision,
                'submitted_at' => $this->resultBatch->submitted_at?->toIso8601String(),
                'reviewed_at' => $this->resultBatch->reviewed_at?->toIso8601String(),
                'review_note' => $this->resultBatch->review_note,
                'published_at' => $this->resultBatch->published_at?->toIso8601String(),
            ]),
            'marks' => $this->whenLoaded('marks', fn (): array => $this->marks
                ->map(fn (AssessmentMark $mark): array => [
                    'id' => $mark->id,
                    'student_enrollment_id' => $mark->student_enrollment_id,
                    'student' => [
                        'id' => $mark->studentEnrollment->student->id,
                        'registration_number' => $mark->studentEnrollment->student->registration_number,
                        'first_name' => $mark->studentEnrollment->student->first_name,
                        'middle_name' => $mark->studentEnrollment->student->middle_name,
                        'last_name' => $mark->studentEnrollment->student->last_name,
                    ],
                    'marks_obtained' => $mark->is_absent ? null : $mark->marks_obtained,
                    'is_absent' => (bool) $mark->is_absent,
                    'percentage' => ($mark->is_absent || $mark->marks_obtained === null || (float) $this->maximum_marks <= 0)
                        ? null
                        : round(((float) $mark->marks_obtained / (float) $this->maximum_marks) * 100, 2, PHP_ROUND_HALF_UP),
                    'feedback' => $mark->feedback,
                    'changes' => $mark->relationLoaded('changes') ? $mark->changes->map(fn ($change): array => [
                        'id' => $change->id,
                        'previous_marks' => $change->previous_marks,
                        'new_marks' => $change->new_marks,
                        'reason' => $change->reason,
                        'changed_by' => $change->changedBy->name,
                        'created_at' => $change->created_at?->toIso8601String(),
                    ])->all() : [],
                    'corrections' => $mark->relationLoaded('corrections') ? $mark->corrections->map(fn ($correction): array => [
                        'id' => $correction->id,
                        'previous_marks' => $correction->previous_marks,
                        'requested_marks' => $correction->requested_marks,
                        'reason' => $correction->reason,
                        'status' => $correction->status,
                        'review_note' => $correction->review_note,
                        'reviewed_at' => $correction->reviewed_at?->toIso8601String(),
                        'created_at' => $correction->created_at?->toIso8601String(),
                    ])->all() : [],
                ])->all()),
            'workflow_history' => $this->whenLoaded('workflowEvents', fn (): array => $this->workflowEvents
                ->map(fn (AssessmentWorkflowEvent $event): array => [
                    'id' => $event->id,
                    'event' => $event->event,
                    'from_status' => $event->from_status,
                    'to_status' => $event->to_status,
                    'note' => $event->note,
                    'metadata' => $event->metadata,
                    'actor' => $event->actor->name,
                    'occurred_at' => $event->occurred_at?->toIso8601String(),
                ])->all()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
