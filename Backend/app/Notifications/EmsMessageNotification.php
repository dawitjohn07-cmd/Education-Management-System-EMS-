<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class EmsMessageNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $event,
        public readonly string $title,
        public readonly string $message,
        public readonly ?int $relatedId = null,
        public readonly ?string $senderName = null,
        public readonly ?string $source = null,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{event: string, title: string, message: string, related_id: int|null, sender_name?: string, source?: string} */
    public function toArray(object $notifiable): array
    {
        $payload = [
            'event' => $this->event,
            'title' => $this->title,
            'message' => $this->message,
            'related_id' => $this->relatedId,
        ];
        if ($this->senderName !== null && $this->senderName !== '') {
            $payload['sender_name'] = $this->senderName;
        }
        if ($this->source !== null && $this->source !== '') {
            $payload['source'] = $this->source;
        }

        return $payload;
    }
}
