<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * One payroll alert for the notification bell (stored in the "notifications" table for one recipient).
 * Payload fields the bell shows: type, title, message, severity, alert_date, for_self.
 */
class PayrollEvent extends Notification
{
    /** @param array<string, mixed> $payload */
    public function __construct(private array $payload)
    {
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return $this->payload;
    }
}