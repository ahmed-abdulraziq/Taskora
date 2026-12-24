<?php

namespace App\Domain\Meetings\Notifications;

use App\Domain\Collaboration\Notifications\WorkNotification;
use App\Domain\Collaboration\Support\NotificationPreferences;
use App\Domain\Collaboration\Support\PushChannel;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingAttendee;
use App\Domain\Meetings\Support\IcsCalendar;
use App\Domain\Meetings\Support\MeetingMail;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The invite (or the update of one) with a calendar file attached, and
 * buttons to answer straight from the email.
 */
class MeetingInvitation extends Notification
{
    use Queueable;

    /**
     * @param  list<Meeting>  $series  every meeting of a new series, when it repeats
     */
    public function __construct(
        public Meeting $meeting,
        public MeetingAttendee $attendee,
        public bool $updated = false,
        public array $series = [],
    ) {}

    /**
     * By email always, with the calendar file. A new invitation also goes
     * to the bell of a member who wants it (T-403), not to the organizer's.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $inApp = ! $this->updated
            && $notifiable instanceof User
            && $notifiable->id !== $this->meeting->organizer_id
            && app(NotificationPreferences::class)->inApp($notifiable, NotificationPreferences::MEETING);

        return match (true) {
            ! $inApp => ['mail'],
            PushChannel::enabled() => ['mail', 'database', PushChannel::class],
            default => ['mail', 'database'],
        };
    }

    /**
     * @return array{type: string, data: array<string, mixed>}
     */
    public function toPush(object $notifiable): array
    {
        return ['type' => $this->databaseType($notifiable), 'data' => $this->toDatabase($notifiable)];
    }

    public function databaseType(object $notifiable): string
    {
        return WorkNotification::TYPES[NotificationPreferences::MEETING];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'company_id' => $this->meeting->company_id,
            'meeting_id' => $this->meeting->id,
            'title' => $this->meeting->title,
            'starts_at' => $this->meeting->starts_at->toIso8601String(),
            'repeats' => count($this->series) > 1,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = app(MeetingMail::class);
        $params = $mail->params($this->meeting);
        $key = $this->updated ? 'updated' : 'invited';

        $message = (new MailMessage)
            ->subject(__("meetings.mail.{$key}.subject", $params))
            ->line(__("meetings.mail.{$key}.body", $params))
            ->line(__('meetings.mail.when', $params));

        if ($params['where'] !== '') {
            $message->line(__('meetings.mail.where', $params));
        }

        if (count($this->series) > 1) {
            $last = $this->series[count($this->series) - 1];
            $message->line(__('meetings.mail.series', ['count' => count($this->series), 'until' => $mail->localDate($last)]));
        }

        if ($this->meeting->description) {
            $message->line($this->meeting->description);
        }

        $message
            ->line(__('meetings.mail.answer'))
            ->line('['.__('meetings.responses.accepted').']('.$mail->rsvpUrl($this->attendee, 'accepted', $this->series !== []).') · '
                .'['.__('meetings.responses.tentative').']('.$mail->rsvpUrl($this->attendee, 'tentative', $this->series !== []).') · '
                .'['.__('meetings.responses.declined').']('.$mail->rsvpUrl($this->attendee, 'declined', $this->series !== []).')');

        if ($this->attendee->user_id) {
            $message->action(__('meetings.mail.open'), $mail->meetingUrl($this->meeting));
        } elseif ($this->meeting->join_url) {
            $message->action(__('meetings.join'), $this->meeting->join_url);
        }

        return $message->attachData(
            app(IcsCalendar::class)->invite($this->series ?: $this->meeting),
            'invite.ics',
            ['mime' => 'text/calendar; charset=UTF-8; method=REQUEST'],
        );
    }
}
