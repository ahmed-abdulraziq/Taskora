<?php

namespace App\Domain\TimeTracking\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent on the last work day of the week to people who haven't submitted
 * their timesheet yet.
 */
class TimesheetReminder extends Notification
{
    use Queueable;

    public function __construct(public string $companyName, public string $companySlug, public string $weekStart) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = ['company' => $this->companyName, 'week' => $this->weekStart];

        return (new MailMessage)
            ->subject(__('time.mail.reminder.subject', $params))
            ->line(__('time.mail.reminder.body', $params))
            ->action(__('time.mail.open'), url($this->companySlug.'/time-tracker?week='.$this->weekStart));
    }
}
