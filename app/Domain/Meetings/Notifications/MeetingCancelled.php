<?php

namespace App\Domain\Meetings\Notifications;

use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Support\IcsCalendar;
use App\Domain\Meetings\Support\MeetingMail;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells attendees a meeting was cancelled; the attached file removes it
 * from their calendar.
 */
class MeetingCancelled extends Notification
{
    use Queueable;

    public function __construct(public Meeting $meeting) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = app(MeetingMail::class)->params($this->meeting);

        return (new MailMessage)
            ->subject(__('meetings.mail.cancelled.subject', $params))
            ->line(__('meetings.mail.cancelled.body', $params))
            ->line(__('meetings.mail.when', $params))
            ->attachData(
                app(IcsCalendar::class)->invite($this->meeting, cancel: true),
                'cancel.ics',
                ['mime' => 'text/calendar; charset=UTF-8; method=CANCEL'],
            );
    }
}
