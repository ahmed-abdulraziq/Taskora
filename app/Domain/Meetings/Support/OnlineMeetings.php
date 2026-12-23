<?php

namespace App\Domain\Meetings\Support;

use App\Domain\Meetings\Enums\MeetingProvider;
use App\Domain\Meetings\Enums\MeetingStatus;
use App\Domain\Meetings\Enums\OnlineOrigin;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingConnection;
use App\Domain\Meetings\Providers\MeetingDetails;
use App\Domain\Meetings\Providers\ProviderException;

/**
 * Keeps Taskora's meetings and their online meetings in step (T-308):
 * makes the online meeting when a meeting is put on Teams or Google Meet,
 * moves it when
 * the meeting moves, and removes it when nothing uses it any more.
 *
 * A repeating series shares one online meeting, as a repeating Teams or
 * Meet meeting does: one link for every meeting of the series.
 *
 * If the service refuses, the meeting is still saved, with the reason, so
 * its page can say what happened and offer to try again or link one.
 */
class OnlineMeetings
{
    public function __construct(private MeetingConnections $connections) {}

    /**
     * Makes one online meeting for these meetings (one, or a series).
     *
     * @param  list<Meeting>  $meetings
     */
    public function create(array $meetings): bool
    {
        $meetings = array_values(array_filter($meetings, fn (Meeting $m) => $m->isOnline() && ! $m->isCancelled()));

        if ($meetings === []) {
            return true;
        }

        $first = $meetings[0];
        $connection = $this->connection($first);

        if (! $connection) {
            $this->markFailed($meetings, ProviderException::ORGANIZER);

            return false;
        }

        try {
            $online = $this->connections->client($first->provider)->createMeeting($connection, $this->details($first));
        } catch (ProviderException $e) {
            $this->connections->failed($connection, $e);
            $this->markFailed($meetings, $e->reason);

            return false;
        }

        foreach ($meetings as $meeting) {
            $meeting->forceFill([
                'external_id' => $online->externalId,
                'join_url' => $online->joinUrl,
                'created_via' => OnlineOrigin::Created,
                'online_error' => null,
            ])->save();
        }

        return true;
    }

    /**
     * Tries again for a meeting the service refused, with the rest of its
     * series that is still waiting for a link.
     */
    public function retry(Meeting $meeting): bool
    {
        $meetings = $meeting->series_id
            ? array_values(Meeting::query()->where('series_id', $meeting->series_id)->where('provider', $meeting->provider->value)
                ->whereNull('join_url')->where('status', MeetingStatus::Scheduled)->where('ends_at', '>', now())
                ->orderBy('starts_at')->get()->all())
            : [$meeting];

        if (! in_array($meeting->id, array_map(fn (Meeting $m) => $m->id, $meetings), true)) {
            $meetings = [$meeting];
        }

        return $this->create($meetings);
    }

    /**
     * Moves the online meeting with its meeting. A series' shared online
     * meeting stays as it is: its link works for every meeting.
     */
    public function moved(Meeting $meeting): void
    {
        if (! $meeting->isOnline() || $meeting->series_id || $meeting->created_via !== OnlineOrigin::Created || ! $meeting->external_id) {
            return;
        }

        $connection = $this->connection($meeting);

        if (! $connection) {
            return;
        }

        try {
            $this->connections->client($meeting->provider)->updateMeeting($connection, $meeting->external_id, $this->details($meeting));
        } catch (ProviderException $e) {
            // The link keeps working at any time, so the meeting is fine.
            $this->connections->failed($connection, $e);
        }
    }

    /**
     * Removes an online meeting Taskora made, once no meeting that is
     * still on uses it.
     */
    public function release(Meeting $meeting, MeetingProvider $provider, ?string $externalId, ?OnlineOrigin $origin): void
    {
        // A meeting that already happened keeps its online meeting, and
        // with it the attendance report.
        if (! $provider->isOnline() || ! $externalId || $origin !== OnlineOrigin::Created || $meeting->hasEnded()) {
            return;
        }

        $stillUsed = Meeting::query()
            ->where('external_id', $externalId)
            ->where('provider', $provider->value)
            ->where('status', MeetingStatus::Scheduled)
            ->whereKeyNot($meeting->id)
            ->where('ends_at', '>', now())
            ->exists();

        if ($stillUsed) {
            return;
        }

        $connection = $this->connection($meeting, $provider);

        if (! $connection) {
            return;
        }

        try {
            $this->connections->client($provider)->cancelMeeting($connection, $externalId);
        } catch (ProviderException $e) {
            $this->connections->failed($connection, $e);
        }
    }

    private function connection(Meeting $meeting, ?MeetingProvider $provider = null): ?MeetingConnection
    {
        $meeting->loadMissing('company');
        $connection = $this->connections->find($meeting->company, $provider ?? $meeting->provider);

        // A meeting only ever uses its own company's connection.
        return $connection && $connection->company_id === $meeting->company_id ? $connection : null;
    }

    private function details(Meeting $meeting): MeetingDetails
    {
        return new MeetingDetails($meeting->title, $meeting->starts_at, $meeting->ends_at);
    }

    /**
     * @param  list<Meeting>  $meetings
     */
    private function markFailed(array $meetings, string $reason): void
    {
        foreach ($meetings as $meeting) {
            $meeting->forceFill(['online_error' => $reason])->save();
        }
    }
}
