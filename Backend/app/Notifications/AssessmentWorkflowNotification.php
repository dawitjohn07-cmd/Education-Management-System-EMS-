<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class AssessmentWorkflowNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $event,
        public readonly int $assessmentId,
        public readonly string $assessmentTitle,
        public readonly string $message,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{event: string, assessment_id: int, assessment_title: string, message: string} */
    public function toArray(object $notifiable): array
    {
        return [
            'event' => $this->event,
            'assessment_id' => $this->assessmentId,
            'assessment_title' => $this->assessmentTitle,
            'message' => $this->message,
        ];
    }
}
