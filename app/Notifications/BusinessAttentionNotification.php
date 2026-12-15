<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class BusinessAttentionNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly int $businessId,
        public readonly string $event,
        public readonly string $title,
        public readonly string $message,
        public readonly string $subjectType,
        public readonly int $subjectId,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'business_id' => $this->businessId,
            'event' => $this->event,
            'title' => $this->title,
            'message' => $this->message,
            'subject_type' => $this->subjectType,
            'subject_id' => $this->subjectId,
        ];
    }
}
