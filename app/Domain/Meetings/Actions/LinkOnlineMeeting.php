<?php

namespace App\Domain\Meetings\Actions;

use App\Domain\Meetings\Enums\MeetingProvider;
use App\Domain\Meetings\Enums\OnlineOrigin;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingAttendee;
use App\Domain\Meetings\Notifications\MeetingInvitation;
use App\Domain\Meetings\Providers\OnlineMeeting;
use App\Domain\Meetings\Providers\ProviderException;
use App\Domain\Meetings\Providers\Teams\TeamsProvider;
use App\Domain\Meetings\Support\MeetingConnections;
use App\Domain\Meetings\Support\MeetingMail;
use App\Domain\Meetings\Support\OnlineMeetings;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Links a meeting already made in Teams to a Taskora meeting (T-309):
 * for when the organizer account needs signing in again, or the meeting
 * was made in Teams first. Its attendance is read like any other, when
 * the organizer account can see it.
 */
class LinkOnlineMeeting
{
    public function __construct(
        private MeetingConnections $connections,
        private OnlineMeetings $online,
        private MeetingMail $mail,
    ) {}

    /**
     * The organizer's online meetings on the meeting's day, to pick from.
     *
     * @return list<array{join_url: string, title: string|null, starts_at: string|null, ends_at: string|null}>
     */
    public function candidates(Meeting $meeting, MeetingProvider $provider = MeetingProvider::Teams): array
    {
        $meeting->loadMissing('company');
        $connection = $this->connections->find($meeting->company, $provider);

        if (! $connection || ! $this->connections->canLink($meeting->company, $provider)) {
            return [];
        }

        $timezone = $meeting->company->timezone ?: config('app.timezone');
        $day = $meeting->starts_at->setTimezone($timezone);

        try {
            $found = $this->connections->client($provider)->findMeetings($connection, $day->startOfDay()->utc(), $day->endOfDay()->utc());
        } catch (ProviderException $e) {
            $this->connections->failed($connection, $e);

            return [];
        }

        return array_map(fn (OnlineMeeting $m) => [
            'join_url' => $m->joinUrl,
            'title' => $m->title,
            'starts_at' => $m->startsAt?->toIso8601String(),
            'ends_at' => $m->endsAt?->toIso8601String(),
        ], $found);
    }

    public function handle(Meeting $meeting, User $actor, string $joinUrl, MeetingProvider $provider = MeetingProvider::Teams): Meeting
    {
        $meeting->loadMissing('company');
        $joinUrl = trim($joinUrl);

        if ($meeting->isCancelled()) {
            throw ValidationException::withMessages(['join_url' => __('meetings.errors.cancelled')]);
        }

        if (! $this->connections->canLink($meeting->company, $provider)) {
            throw ValidationException::withMessages(['join_url' => __('meetings.errors.provider_unavailable')]);
        }

        if (! TeamsProvider::isTeamsLink($joinUrl)) {
            throw ValidationException::withMessages(['join_url' => __('meetings.errors.not_teams_link')]);
        }

        $connection = $this->connections->find($meeting->company, $provider);
        $found = null;

        if ($connection) {
            try {
                $found = $this->connections->client($provider)->meetingForJoinUrl($connection, $joinUrl);
            } catch (ProviderException $e) {
                // Linked anyway: the link works, only its attendance can't
                // be read until the organizer account can see it.
                $this->connections->failed($connection, $e);
            }
        }

        $before = ['provider' => $meeting->provider, 'external_id' => $meeting->external_id, 'created_via' => $meeting->created_via];

        $meeting->forceFill([
            'provider' => $provider,
            'location' => null,
            'join_url' => $joinUrl,
            'external_id' => $found?->externalId,
            'created_via' => OnlineOrigin::Linked,
            'online_error' => null,
            'sequence' => $meeting->sequence + 1,
            'reminded_at' => $meeting->starts_at->isFuture() ? null : $meeting->reminded_at,
        ])->save();

        if ($before['external_id'] !== $meeting->external_id) {
            $this->online->release($meeting, $before['provider'], $before['external_id'], $before['created_via']);
        }

        if (! $meeting->hasEnded()) {
            $this->mail->toAttendees($meeting, fn (MeetingAttendee $a) => new MeetingInvitation($meeting, $a, updated: true), exceptUserId: $actor->id);
        }

        return $meeting;
    }
}
