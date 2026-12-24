<?php

namespace App\Domain\Meetings\Notifications;

use App\Domain\Collaboration\Support\NotificationPreferences;
use App\Domain\Collaboration\Support\PushChannel;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Support\MeetingMail;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Fifteen minutes before a meeting (T-313).
 */
class MeetingReminder extends Notification
{
    use Queueable;

    public function __construct(public Meeting $meeting, public bool $member) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $push = PushChannel::enabled()
            && $notifiable instanceof User
            && app(NotificationPreferences::class)->inApp($notifiable, NotificationPreferences::MEETING);

        return $push ? ['mail', PushChannel::class] : ['mail'];
    }

    /**
     * @return array{type: string, data: array<string, mixed>}
     */
    public function toPush(object $notifiable): array
    {
        return ['type' => 'meeting.reminder', 'data' => [
            'company_id' => $this->meeting->company_id,
            'meeting_id' => $this->meeting->id,
            'title' => $this->meeting->title,
        ]];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = app(MeetingMail::class);
        $params = $mail->params($this->meeting);

        $message = (new MailMessage)
            ->subject(__('meetings.mail.reminder.subject', $params))
            ->line(__('meetings.mail.reminder.body', $params));

        if ($params['where'] !== '') {
            $message->line(__('meetings.mail.where', $params));
        }

        return $this->meeting->join_url
            ? $message->action(__('meetings.join'), $this->meeting->join_url)
            : ($this->member ? $message->action(__('meetings.mail.open'), $mail->meetingUrl($this->meeting)) : $message);
    }
}
