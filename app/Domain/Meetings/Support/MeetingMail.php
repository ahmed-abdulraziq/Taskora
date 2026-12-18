<?php

namespace App\Domain\Meetings\Support;

use App\Domain\Meetings\Enums\AttendeeResponse;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingAttendee;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Notifier;
use Illuminate\Support\Facades\URL;

/**
 * What meeting emails share: the meeting's time in the company's time
 * zone and the reader's language, answer links that work without
 * signing in, and sending to every attendee in their own language.
 */
class MeetingMail
{
    /**
     * @return array{title: string, organizer: string, when: string, where: string}
     */
    public function params(Meeting $meeting): array
    {
        $meeting->loadMissing(['organizer', 'company']);
        $timezone = $meeting->company->timezone ?: (string) config('app.timezone');
        $locale = app()->getLocale();
        /** @var CarbonImmutable $start */
        $start = $meeting->starts_at->setTimezone($timezone)->locale($locale);
        /** @var CarbonImmutable $end */
        $end = $meeting->ends_at->setTimezone($timezone)->locale($locale);

        return [
            'title' => $meeting->title,
            'organizer' => $meeting->organizer->name,
            'when' => $start->translatedFormat($locale === 'ar' ? 'l j F Y، H:i' : 'l j F Y, H:i').' - '.$end->format('H:i').' ('.$timezone.')',
            'where' => (string) ($meeting->location ?? $meeting->join_url ?? ''),
        ];
    }

    public function meetingUrl(Meeting $meeting): string
    {
        return url($meeting->company->slug.'/meetings/'.$meeting->id);
    }

    /**
     * A link that answers the invite in one click, for members and
     * outside guests alike. Signed, so it can't be made up.
     */
    public function rsvpUrl(MeetingAttendee $attendee, string $response, bool $series = false): string
    {
        return URL::signedRoute('meetings.rsvp.show', ['attendee' => $attendee->id, 'response' => $response, 'series' => (int) $series]);
    }

    /**
     * A meeting's day in the company's time zone, as Y-m-d.
     */
    public function localDate(Meeting $meeting): string
    {
        return $meeting->starts_at->setTimezone($meeting->company->timezone ?: (string) config('app.timezone'))->toDateString();
    }

    /**
     * Sends one notification per attendee, each in their language. People
     * who declined are skipped unless $everyone.
     *
     * @param  callable(MeetingAttendee): Notification  $make
     */
    public function toAttendees(Meeting $meeting, callable $make, bool $everyone = false, ?int $exceptUserId = null): void
    {
        $meeting->loadMissing(['attendees.user', 'company']);
        $fallback = $meeting->company->locale ?: app()->getLocale();

        foreach ($meeting->attendees as $attendee) {
            if (! $everyone && $attendee->response === AttendeeResponse::Declined) {
                continue;
            }

            if ($exceptUserId !== null && $attendee->user_id === $exceptUserId) {
                continue;
            }

            $notification = $make($attendee);

            if ($attendee->user) {
                $attendee->user->notify($notification->locale($attendee->user->locale ?? $fallback));
            } elseif ($attendee->email) {
                Notifier::route('mail', $attendee->email)->notify($notification->locale($fallback));
            }
        }
    }
}
