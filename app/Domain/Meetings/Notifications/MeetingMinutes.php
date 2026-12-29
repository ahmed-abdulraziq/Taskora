<?php

namespace App\Domain\Meetings\Notifications;

use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Support\MeetingMail;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The minutes, decisions and action items, sent to attendees when the
 * organizer closes them (T-311).
 */
class MeetingMinutes extends Notification
{
    use Queueable;

    public function __construct(public Meeting $meeting, public bool $member) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = app(MeetingMail::class);
        $params = $mail->params($this->meeting);
        $this->meeting->loadMissing('actionItems.assignee');

        $message = (new MailMessage)
            ->subject(__('meetings.mail.minutes.subject', $params))
            ->line(__('meetings.mail.minutes.body', $params));

        if ($this->meeting->minutes) {
            $message->line('**'.__('meetings.minutes').'**')->line($this->meeting->minutes);
        }

        if ($this->meeting->decisions) {
            $message->line('**'.__('meetings.decisions').'**')->line($this->meeting->decisions);
        }

        if ($this->meeting->actionItems->isNotEmpty()) {
            $message->line('**'.__('meetings.action_items').'**');

            foreach ($this->meeting->actionItems as $item) {
                $message->line('- '.$item->title.($item->assignee ? ' ('.$item->assignee->name.')' : '').($item->due_on ? ' · '.$item->due_on->toDateString() : ''));
            }
        }

        return $this->member ? $message->action(__('meetings.mail.open'), $mail->meetingUrl($this->meeting)) : $message;
    }
}
