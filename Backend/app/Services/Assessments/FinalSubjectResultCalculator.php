<?php

namespace App\Services\Assessments;

use App\Models\Assessment;
use App\Models\AssessmentMark;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\ClassSubject;
use App\Models\FinalSubjectResult;
use App\Models\FinalSubjectResultEntry;
use App\Models\GradingScale;
use App\Models\GradingScaleItem;
use App\Models\Section;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\Term;
use Illuminate\Support\Collection;

class FinalSubjectResultCalculator
{
    /** @return array<string, mixed> */
    public function evaluate(Section $section, Subject $subject, Term $term): array
    {
        $section->loadMissing(['schoolClass.gradeLevel.school', 'schoolClass.academicYear']);
        $schoolClass = $section->schoolClass;
        $academicYear = $schoolClass->academicYear;
        $school = $schoolClass->gradeLevel->school;
        $schoolId = (int) $school->id;

        abort_unless(
            (int) $academicYear->school_id === $schoolId
            && (int) $subject->school_id === $schoolId
            && (int) $term->academic_year_id === (int) $academicYear->id,
            404,
        );

        $classSubject = ClassSubject::query()
            ->where('section_id', $section->id)
            ->where('subject_id', $subject->id)
            ->firstOrFail();

        $enrollments = StudentEnrollment::query()
            ->whereHas('student', fn ($query) => $query
                ->where('school_id', $schoolId)
                ->whereNull('deleted_at'))
            ->where('academic_year_id', $academicYear->id)
            ->where('school_class_id', $schoolClass->id)
            ->where('section_id', $section->id)
            ->where('status', 'active')
            ->with('student:id,school_id,registration_number,first_name,middle_name,last_name')
            ->get()
            ->sortBy(fn (StudentEnrollment $enrollment): string => mb_strtolower(
                $enrollment->student->last_name.' '.$enrollment->student->first_name,
            ))
            ->values();

        $enrollmentIds = $enrollments->pluck('id')->all();

        $assessments = Assessment::query()
            ->where('school_id', $schoolId)
            ->where('academic_year_id', $academicYear->id)
            ->where('term_id', $term->id)
            ->where('school_class_id', $schoolClass->id)
            ->where('section_id', $section->id)
            ->where('subject_id', $subject->id)
            ->whereNull('deleted_at')
            ->where('maximum_marks', '>', 0)
            ->with('resultBatch')
            ->orderBy('assessment_date')
            ->orderBy('id')
            ->get();

        $marksByAssessmentAndEnrollment = $enrollments->isEmpty() || $assessments->isEmpty()
            ? collect()
            : AssessmentMark::query()
                ->whereIn('assessment_id', $assessments->pluck('id'))
                ->whereIn('student_enrollment_id', $enrollmentIds)
                ->get()
                ->groupBy('assessment_id')
                ->map(fn (Collection $group): Collection => $group->keyBy('student_enrollment_id'));

        $assignments = Assignment::query()
            ->where('school_id', $schoolId)
            ->where('academic_year_id', $academicYear->id)
            ->where('term_id', $term->id)
            ->where('section_id', $section->id)
            ->where('class_subject_id', $classSubject->id)
            ->where('status', 'published')
            ->whereNotNull('maximum_score')
            ->where('maximum_score', '>', 0)
            ->orderBy('due_at')
            ->orderBy('id')
            ->get();

        $submissionsByAssignmentAndEnrollment = $enrollments->isEmpty() || $assignments->isEmpty()
            ? collect()
            : AssignmentSubmission::query()
                ->whereIn('assignment_id', $assignments->pluck('id'))
                ->whereIn('student_enrollment_id', $enrollmentIds)
                ->get()
                ->groupBy('assignment_id')
                ->map(fn (Collection $group): Collection => $group->keyBy('student_enrollment_id'));

        $scale = GradingScale::query()
            ->where('school_id', $schoolId)
            ->where('is_active', true)
            ->with('items')
            ->orderByDesc('id')
            ->first();

        $existingFinal = FinalSubjectResult::query()
            ->where('school_id', $schoolId)
            ->where('academic_year_id', $academicYear->id)
            ->where('term_id', $term->id)
            ->where('section_id', $section->id)
            ->where('subject_id', $subject->id)
            ->with(['events.actor:id,name', 'teacher:id,first_name,last_name'])
            ->first();

        $publishedEntries = collect();
        if ($existingFinal !== null && $existingFinal->published_revision > 0) {
            $publishedEntries = FinalSubjectResultEntry::query()
                ->where('final_subject_result_id', $existingFinal->id)
                ->where('revision', $existingFinal->published_revision)
                ->get()
                ->keyBy('student_enrollment_id');
        }

        $missingByAssessment = [];
        foreach ($assessments as $assessment) {
            $missingByAssessment[$assessment->id] = 0;
        }
        $incompleteByAssignment = [];
        foreach ($assignments as $assignment) {
            $incompleteByAssignment[$assignment->id] = 0;
        }

        $totalAssessmentEntered = 0;
        $totalAssessmentAbsent = 0;
        $totalAssessmentMissing = 0;
        $totalAssignmentGraded = 0;
        $totalAssignmentIncomplete = 0;
        $completeStudents = 0;
        $incompleteStudents = 0;
        $anyChangedSincePublished = false;

        $rows = [];

        foreach ($enrollments as $enrollment) {
            $student = $enrollment->student;
            $earnedHundredths = 0;
            $maximumHundredths = 0;
            $gradedAssessmentCount = 0;
            $absentAssessmentCount = 0;
            $missingAssessmentCount = 0;
            $gradedAssignmentCount = 0;
            $incompleteAssignmentCount = 0;

            $assessmentItems = [];
            foreach ($assessments as $assessment) {
                /** @var AssessmentMark|null $mark */
                $mark = $marksByAssessmentAndEnrollment->get($assessment->id)?->get($enrollment->id);
                $maxMark = $this->hundredths($assessment->maximum_marks);

                if ($mark === null || (! $mark->is_absent && $mark->marks_obtained === null)) {
                    $missingAssessmentCount++;
                    $totalAssessmentMissing++;
                    $missingByAssessment[$assessment->id]++;
                    $assessmentItems[] = [
                        'assessment_id' => (int) $assessment->id,
                        'title' => $assessment->title,
                        'type' => $assessment->type,
                        'maximum_marks' => $this->asDecimal($maxMark),
                        'marks_obtained' => null,
                        'is_absent' => false,
                        'missing' => true,
                    ];

                    continue;
                }

                if ($mark->is_absent) {
                    $absentAssessmentCount++;
                    $totalAssessmentAbsent++;
                    $assessmentItems[] = [
                        'assessment_id' => (int) $assessment->id,
                        'title' => $assessment->title,
                        'type' => $assessment->type,
                        'maximum_marks' => $this->asDecimal($maxMark),
                        'marks_obtained' => null,
                        'is_absent' => true,
                        'missing' => false,
                    ];

                    continue;
                }

                $earnedMark = $this->hundredths($mark->marks_obtained);
                $earnedHundredths += $earnedMark;
                $maximumHundredths += $maxMark;
                $gradedAssessmentCount++;
                $totalAssessmentEntered++;

                $assessmentItems[] = [
                    'assessment_id' => (int) $assessment->id,
                    'title' => $assessment->title,
                    'type' => $assessment->type,
                    'maximum_marks' => $this->asDecimal($maxMark),
                    'marks_obtained' => $this->asDecimal($earnedMark),
                    'is_absent' => false,
                    'missing' => false,
                ];
            }

            $assignmentItems = [];
            foreach ($assignments as $assignment) {
                /** @var AssignmentSubmission|null $submission */
                $submission = $submissionsByAssignmentAndEnrollment->get($assignment->id)?->get($enrollment->id);
                $maxScore = $this->hundredths($assignment->maximum_score);

                if ($submission === null) {
                    $incompleteAssignmentCount++;
                    $totalAssignmentIncomplete++;
                    $incompleteByAssignment[$assignment->id]++;
                    $assignmentItems[] = [
                        'assignment_id' => (int) $assignment->id,
                        'title' => $assignment->title,
                        'maximum_score' => $this->asDecimal($maxScore),
                        'score' => null,
                        'submission_status' => 'missing',
                        'incomplete' => 'missing_submission',
                    ];

                    continue;
                }

                if ($submission->status !== 'graded' || $submission->score === null) {
                    $incompleteAssignmentCount++;
                    $totalAssignmentIncomplete++;
                    $incompleteByAssignment[$assignment->id]++;
                    $assignmentItems[] = [
                        'assignment_id' => (int) $assignment->id,
                        'title' => $assignment->title,
                        'maximum_score' => $this->asDecimal($maxScore),
                        'score' => null,
                        'submission_status' => $submission->status,
                        'incomplete' => 'ungraded',
                    ];

                    continue;
                }

                $earnedScore = $this->hundredths($submission->score);
                $earnedHundredths += $earnedScore;
                $maximumHundredths += $maxScore;
                $gradedAssignmentCount++;
                $totalAssignmentGraded++;

                $assignmentItems[] = [
                    'assignment_id' => (int) $assignment->id,
                    'title' => $assignment->title,
                    'maximum_score' => $this->asDecimal($maxScore),
                    'score' => $this->asDecimal($earnedScore),
                    'submission_status' => 'graded',
                    'incomplete' => null,
                ];
            }

            $hasNoGradedMarks = $maximumHundredths <= 0;
            $earnedMarks = $hasNoGradedMarks ? null : $this->asDecimal($earnedHundredths);
            $maximumMarks = $hasNoGradedMarks ? null : $this->asDecimal($maximumHundredths);
            $percentage = $hasNoGradedMarks ? null : $this->cappedHalfUpPercentage($earnedHundredths, $maximumHundredths);
            $isIncomplete = $incompleteAssignmentCount > 0;
            $isProvisional = $isIncomplete && ! $hasNoGradedMarks;
            $gradeItem = $isIncomplete ? null : $this->gradeFor($scale, $percentage);
            $grade = $isIncomplete ? 'I' : $gradeItem?->grade;
            $gradePoint = $isIncomplete ? null : $gradeItem?->grade_point;
            $gradeLabel = $isIncomplete ? 'I — Incomplete' : $grade;
            $incompleteAssignments = collect($assignmentItems)
                ->filter(fn (array $item): bool => ($item['incomplete'] ?? null) !== null)
                ->map(fn (array $item): array => [
                    'assignment_id' => (int) $item['assignment_id'],
                    'title' => (string) $item['title'],
                    'submission_status' => (string) ($item['submission_status'] ?? 'missing'),
                    'incomplete' => (string) $item['incomplete'],
                ])
                ->values()
                ->all();
            $isStudentComplete = $missingAssessmentCount === 0 && ! $isIncomplete;

            if ($isStudentComplete) {
                $completeStudents++;
            } else {
                $incompleteStudents++;
            }

            /** @var FinalSubjectResultEntry|null $publishedEntry */
            $publishedEntry = $publishedEntries->get($enrollment->id);
            $changedSincePublished = false;
            if ($existingFinal !== null && $existingFinal->published_revision > 0) {
                $changedSincePublished = $this->entryDiffersFromLive($publishedEntry, [
                    'earned_marks' => $earnedMarks,
                    'maximum_marks' => $maximumMarks,
                    'percentage' => $percentage,
                    'grade' => $grade,
                    'has_no_graded_marks' => $hasNoGradedMarks,
                ]);
                if ($changedSincePublished) {
                    $anyChangedSincePublished = true;
                }
            }

            $rows[] = [
                'student_enrollment_id' => (int) $enrollment->id,
                'student' => [
                    'id' => (int) $student->id,
                    'registration_number' => $student->registration_number,
                    'first_name' => $student->first_name,
                    'middle_name' => $student->middle_name,
                    'last_name' => $student->last_name,
                ],
                'assessments' => $assessmentItems,
                'assignments' => $assignmentItems,
                'assessment_count' => $gradedAssessmentCount,
                'absent_assessment_count' => $absentAssessmentCount,
                'missing_assessment_count' => $missingAssessmentCount,
                'assignment_count' => $gradedAssignmentCount,
                'incomplete_assignment_count' => $incompleteAssignmentCount,
                'has_no_graded_marks' => $hasNoGradedMarks,
                'earned_marks' => $earnedMarks,
                'maximum_marks' => $maximumMarks,
                'percentage' => $percentage,
                'grade' => $grade,
                'grade_point' => $gradePoint,
                'grade_label' => $gradeLabel,
                'is_incomplete' => $isIncomplete,
                'is_provisional' => $isProvisional,
                'incomplete_assignments' => $incompleteAssignments,
                'is_complete' => $isStudentComplete,
                'published_snapshot' => $publishedEntry === null ? null : [
                    'revision' => (int) $publishedEntry->revision,
                    'earned_marks' => $publishedEntry->earned_marks,
                    'maximum_marks' => $publishedEntry->maximum_marks,
                    'percentage' => $publishedEntry->percentage === null ? null : (float) $publishedEntry->percentage,
                    'grade' => $publishedEntry->grade,
                    'has_no_graded_marks' => (bool) $publishedEntry->has_no_graded_marks,
                ],
                'changed_since_published' => $changedSincePublished,
            ];
        }

        if ($existingFinal !== null && $existingFinal->published_revision > 0 && $publishedEntries->count() !== $enrollments->count()) {
            $anyChangedSincePublished = true;
        }

        $blockers = [];
        if ($enrollments->isEmpty()) {
            $blockers[] = 'Cannot submit final results because the section has no active student enrollments.';
        } elseif ($assessments->isEmpty() && $assignments->isEmpty()) {
            $blockers[] = 'At least one assessment or published scored assignment is required before submitting final results.';
        }

        foreach ($assessments as $assessment) {
            $missing = $missingByAssessment[$assessment->id] ?? 0;
            if ($missing > 0) {
                $blockers[] = "Assessment \"{$assessment->title}\" has {$missing} missing student mark(s). Enter every mark or Absent before submitting final results.";
            }
        }

        // Incomplete or ungraded assignments assign I — Incomplete to affected students without blocking submission.
        $incompleteWarnings = [];
        foreach ($assignments as $assignment) {
            $incomplete = $incompleteByAssignment[$assignment->id] ?? 0;
            if ($incomplete > 0) {
                $incompleteWarnings[] = "Assignment \"{$assignment->title}\" has {$incomplete} incomplete or ungraded submission(s). Affected students are marked I — Incomplete and included in the Director review.";
            }
        }

        $assessmentSources = $assessments->map(fn (Assessment $assessment): array => [
            'id' => (int) $assessment->id,
            'title' => $assessment->title,
            'type' => $assessment->type,
            'maximum_marks' => $this->asDecimal($this->hundredths($assessment->maximum_marks)),
            'assessment_date' => $assessment->assessment_date?->toDateString(),
            'status' => $assessment->status,
            'batch_status' => $assessment->resultBatch?->status ?? 'draft',
            'missing_count' => $missingByAssessment[$assessment->id] ?? 0,
        ])->values()->all();

        $assignmentSources = $assignments->map(fn (Assignment $assignment): array => [
            'id' => (int) $assignment->id,
            'title' => $assignment->title,
            'maximum_score' => $this->asDecimal($this->hundredths($assignment->maximum_score)),
            'due_at' => $assignment->due_at?->toIso8601String(),
            'status' => $assignment->status,
            'incomplete_count' => $incompleteByAssignment[$assignment->id] ?? 0,
        ])->values()->all();

        $blocked = $blockers !== [];
        $isPublishedPreviously = $existingFinal !== null && $existingFinal->published_revision > 0;
        $status = $existingFinal?->status;
        $lockedForTeacher = in_array($status, ['submitted', 'approved'], true);
        $canSubmit = ! $blocked && ! $lockedForTeacher && (
            ! $isPublishedPreviously
            || $anyChangedSincePublished
            || $status === 'rejected'
        );

        return [
            'scope' => [
                'school_id' => $schoolId,
                'school_name' => $school->name,
                'academic_year_id' => (int) $academicYear->id,
                'academic_year' => $academicYear->name,
                'term_id' => (int) $term->id,
                'term' => $term->name,
                'school_class_id' => (int) $schoolClass->id,
                'school_class' => $schoolClass->name,
                'grade' => $schoolClass->gradeLevel->name,
                'section_id' => (int) $section->id,
                'section' => $section->name,
                'subject_id' => (int) $subject->id,
                'subject' => $subject->name,
                'subject_code' => $subject->code,
            ],
            'grading_scale' => $scale === null ? null : [
                'id' => (int) $scale->id,
                'name' => $scale->name,
            ],
            'final_result' => $existingFinal === null ? null : [
                'id' => (int) $existingFinal->id,
                'status' => $existingFinal->status,
                'current_revision' => (int) $existingFinal->current_revision,
                'published_revision' => (int) $existingFinal->published_revision,
                'correction_reason' => $existingFinal->correction_reason,
                'submitted_at' => $existingFinal->submitted_at?->toIso8601String(),
                'reviewed_at' => $existingFinal->reviewed_at?->toIso8601String(),
                'review_note' => $existingFinal->review_note,
                'published_at' => $existingFinal->published_at?->toIso8601String(),
                'workflow_history' => $existingFinal->events->map(fn ($event): array => [
                    'id' => (int) $event->id,
                    'revision' => (int) $event->revision,
                    'event' => $event->event,
                    'from_status' => $event->from_status,
                    'to_status' => $event->to_status,
                    'note' => $event->note,
                    'actor' => $event->actor?->name ?? 'System',
                    'occurred_at' => $event->occurred_at?->toIso8601String(),
                ])->values()->all(),
            ],
            'sources' => [
                'assessments' => $assessmentSources,
                'assignments' => $assignmentSources,
            ],
            'counts' => [
                'total_students' => $enrollments->count(),
                'assessment_entered' => $totalAssessmentEntered,
                'assessment_absent' => $totalAssessmentAbsent,
                'assessment_missing' => $totalAssessmentMissing,
                'assignment_graded' => $totalAssignmentGraded,
                'assignment_incomplete' => $totalAssignmentIncomplete,
                'complete_students' => $completeStudents,
                'incomplete_students' => $incompleteStudents,
                'blocked' => $blocked,
            ],
            'blockers' => $blockers,
            'incomplete_warnings' => $incompleteWarnings,
            'can_submit' => $canSubmit,
            'is_locked' => $lockedForTeacher,
            'requires_correction_reason' => $isPublishedPreviously,
            'has_source_changes' => $anyChangedSincePublished,
            'rows' => $rows,
        ];
    }

    /** @param array<string, mixed> $live */
    public function entryDiffersFromLive(?FinalSubjectResultEntry $published, array $live): bool
    {
        if ($published === null) {
            return true;
        }

        if ((bool) $published->has_no_graded_marks !== (bool) $live['has_no_graded_marks']) {
            return true;
        }

        if ((string) ($published->earned_marks ?? '') !== (string) ($live['earned_marks'] ?? '')) {
            return true;
        }

        if ((string) ($published->maximum_marks ?? '') !== (string) ($live['maximum_marks'] ?? '')) {
            return true;
        }

        $publishedPercent = $published->percentage === null ? '' : number_format((float) $published->percentage, 2, '.', '');
        $livePercent = $live['percentage'] === null ? '' : number_format((float) $live['percentage'], 2, '.', '');

        if ($publishedPercent !== $livePercent) {
            return true;
        }

        return (string) ($published->grade ?? '') !== (string) ($live['grade'] ?? '');
    }

    public function cappedHalfUpPercentage(int $earnedHundredths, int $maximumHundredths): ?float
    {
        if ($maximumHundredths <= 0) {
            return null;
        }

        if ($earnedHundredths <= 0) {
            return 0.0;
        }

        if ($earnedHundredths >= $maximumHundredths) {
            return 100.0;
        }

        $basisPoints = intdiv($earnedHundredths * 20000 + $maximumHundredths, 2 * $maximumHundredths);

        return min(100.0, $basisPoints / 100);
    }

    private function gradeFor(?GradingScale $scale, ?float $percentage): ?GradingScaleItem
    {
        if ($scale === null || $percentage === null) {
            return null;
        }

        return $scale->items->first(fn (GradingScaleItem $item): bool => $percentage >= (float) $item->minimum_percent
            && $percentage <= (float) $item->maximum_percent);
    }

    private function hundredths(int|float|string $value): int
    {
        return (int) round((float) $value * 100);
    }

    private function asDecimal(int $hundredths): string
    {
        return number_format($hundredths / 100, 2, '.', '');
    }
}
