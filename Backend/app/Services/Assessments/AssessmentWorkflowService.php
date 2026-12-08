<?php

namespace App\Services\Assessments;

use App\Models\Assessment;
use App\Models\AssessmentMark;
use App\Models\AssessmentResultBatch;
use App\Models\AssessmentWorkflowEvent;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Notifications\AssessmentWorkflowNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

class AssessmentWorkflowService
{
    /** @param array<string, mixed> $metadata */
    public function recordEvent(
        Assessment $assessment,
        ?AssessmentResultBatch $batch,
        User $actor,
        string $event,
        ?string $fromStatus,
        ?string $toStatus,
        ?string $note = null,
        array $metadata = [],
    ): AssessmentWorkflowEvent {
        return $assessment->workflowEvents()->create([
            'assessment_result_batch_id' => $batch?->id,
            'actor_id' => $actor->id,
            'event' => $event,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'note' => $note,
            'metadata' => $metadata === [] ? null : $metadata,
            'occurred_at' => now(),
        ]);
    }

    public function notifyApprovers(Assessment $assessment, string $event, string $message): void
    {
        $recipients = User::query()
            ->whereHas('roles', function (Builder $query): void {
                $query->where('name', 'director')
                    ->whereHas('permissions', fn (Builder $permissionQuery) => $permissionQuery
                        ->where('name', 'results.approve'));
            })
            ->whereHas('schools', function (Builder $query) use ($assessment): void {
                $query->where('schools.id', $assessment->school_id)
                    ->where('school_user.status', 'active');
            })
            ->get();

        $this->notify($recipients, $assessment, $event, $message);
    }

    public function notifyTeacher(Assessment $assessment, string $event, string $message): void
    {
        $teacher = $assessment->teacher()->with('user')->first();

        if ($teacher?->user !== null) {
            $this->notify(collect([$teacher->user]), $assessment, $event, $message);
        }
    }

    public function notifyPublishedStudentsAndParents(Assessment $assessment): void
    {
        $assessment->loadMissing('marks.studentEnrollment.student.user', 'marks.studentEnrollment.student.parents.user');
        $recipients = collect();

        foreach ($assessment->marks as $mark) {
            $student = $mark->studentEnrollment->student;

            if ($student->user !== null) {
                $recipients->push($student->user);
            }

            foreach ($student->parents as $parent) {
                if ($parent->user !== null) {
                    $recipients->push($parent->user);
                }
            }
        }

        $this->notify(
            $recipients->unique('id')->values(),
            $assessment,
            'results_published',
            'Results have been published for '.$assessment->title.'.',
        );
    }

    /** @param Assessment|Collection<int, Assessment> $assessments */
    public function attachProgress(Assessment|Collection $assessments): void
    {
        $items = $assessments instanceof Assessment ? collect([$assessments]) : $assessments;

        if ($items->isEmpty()) {
            return;
        }

        $sectionIds = $items->pluck('section_id')->unique()->values();
        $academicYearIds = $items->pluck('academic_year_id')->unique()->values();
        $assessmentIds = $items->pluck('id')->unique()->values();

        $activeEnrollments = StudentEnrollment::query()
            ->select([
                'student_enrollments.id',
                'student_enrollments.academic_year_id',
                'student_enrollments.school_class_id',
                'student_enrollments.section_id',
                'students.school_id',
            ])
            ->join('students', 'students.id', '=', 'student_enrollments.student_id')
            ->whereNull('students.deleted_at')
            ->where('student_enrollments.status', 'active')
            ->whereIn('student_enrollments.section_id', $sectionIds)
            ->whereIn('student_enrollments.academic_year_id', $academicYearIds)
            ->get();

        $enrollmentsByScope = [];
        foreach ($activeEnrollments as $enrollment) {
            $scopeKey = implode(':', [
                (int) $enrollment->school_id,
                (int) $enrollment->academic_year_id,
                (int) $enrollment->school_class_id,
                (int) $enrollment->section_id,
            ]);
            $enrollmentsByScope[$scopeKey][(int) $enrollment->id] = true;
        }

        $marksByAssessment = AssessmentMark::query()
            ->whereIn('assessment_id', $assessmentIds)
            ->get(['assessment_id', 'student_enrollment_id', 'is_absent', 'marks_obtained'])
            ->groupBy('assessment_id');

        foreach ($items as $assessment) {
            $scopeKey = implode(':', [
                (int) $assessment->school_id,
                (int) $assessment->academic_year_id,
                (int) $assessment->school_class_id,
                (int) $assessment->section_id,
            ]);
            $eligibleIds = $enrollmentsByScope[$scopeKey] ?? [];
            $total = count($eligibleIds);
            $entered = 0;
            $absent = 0;

            if ($total > 0) {
                $assessmentMarks = $marksByAssessment->get($assessment->id, collect());
                foreach ($assessmentMarks as $mark) {
                    if (! isset($eligibleIds[(int) $mark->student_enrollment_id])) {
                        continue;
                    }

                    if ($mark->is_absent) {
                        $absent++;
                    } elseif ($mark->marks_obtained !== null) {
                        $entered++;
                    }
                }
            }

            $graded = $entered + $absent;
            $assessment->setAttribute('grading_progress', [
                'entered' => $entered,
                'absent' => $absent,
                'missing' => max(0, $total - $graded),
                'graded' => $graded,
                'total' => $total,
            ]);
        }
    }

    /** @param Collection<int, User> $recipients */
    private function notify(Collection $recipients, Assessment $assessment, string $event, string $message): void
    {
        if ($recipients->isEmpty()) {
            return;
        }

        Notification::send(
            $recipients,
            new AssessmentWorkflowNotification($event, (int) $assessment->id, $assessment->title, $message),
        );
    }
}
