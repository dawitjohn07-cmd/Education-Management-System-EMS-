<?php

namespace App\Services\Assessments;

use App\Models\Assessment;
use App\Models\AssessmentResultBatch;
use App\Models\AssessmentWorkflowEvent;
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
