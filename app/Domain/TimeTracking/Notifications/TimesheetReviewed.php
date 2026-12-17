<?php

namespace App\Domain\TimeTracking\Notifications;

use App\Domain\TimeTracking\Models\Timesheet;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells someone their manager sent a week back, with the manager's note.
 */
class TimesheetReviewed extends Notification
{
    use Queueable;

    public function __construct(public Timesheet $timesheet, public User $reviewer) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = [
            'reviewer' => $this->reviewer->name,
            'week' => $this->timesheet->week_start->toDateString(),
        ];

        return (new MailMessage)
            ->subject(__('time.mail.rejected.subject', $params))
            ->line(__('time.mail.rejected.body', $params))
            ->line((string) $this->timesheet->review_note)
            ->action(__('time.mail.open'), url($this->timesheet->company->slug.'/time-tracker?week='.$params['week']));
    }
}
