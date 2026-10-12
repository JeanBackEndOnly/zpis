<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * One attendance alert (missed time-in, missed time-out or early logout),
 * stored in the "notifications" table for one recipient.
 */
class AttendanceInconsistency extends Notification
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(private array $payload)
    {
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return $this->payload;
    }
}