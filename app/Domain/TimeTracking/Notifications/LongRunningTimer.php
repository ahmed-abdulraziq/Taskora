<?php

namespace App\Domain\TimeTracking\Notifications;

use App\Domain\TimeTracking\Models\TimeEntry;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A timer has been running for more than 12 hours: probably forgotten.
 */
class LongRunningTimer extends Notification
{
    use Queueable;

    public function __construct(public TimeEntry $entry, public string $companySlug, public string $taskRef) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = ['task' => $this->taskRef, 'hours' => (int) config('taskora.time.long_timer_hours', 12)];

        return (new MailMessage)
            ->subject(__('time.mail.long_timer.subject', $params))
            ->line(__('time.mail.long_timer.body', $params))
            ->action(__('time.mail.open'), url($this->companySlug.'/time-tracker'));
    }
}
