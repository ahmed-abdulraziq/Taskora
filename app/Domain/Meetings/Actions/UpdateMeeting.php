<?php

namespace App\Domain\Meetings\Actions;

use App\Domain\Meetings\Enums\MeetingProvider;
use App\Domain\Meetings\Enums\OnlineOrigin;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingAttendee;
use App\Domain\Meetings\Notifications\MeetingCancelled;
use App\Domain\Meetings\Notifications\MeetingInvitation;
use App\Domain\Meetings\Support\AttendeeList;
use App\Domain\Meetings\Support\MeetingAccess;
use App\Domain\Meetings\Support\MeetingFiles;
use App\Domain\Meetings\Support\MeetingMail;
use App\Domain\Meetings\Support\MeetingProviders;
use App\Domain\Meetings\Support\MeetingSchedule;
use App\Domain\Meetings\Support\OnlineMeetings;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Changes a meeting, or this one and the rest of its series (T-313).
 * When the time or place changes, everyone gets the updated invite; new
 * people get the invite, and people taken off get a cancellation.
 */
class UpdateMeeting
{
    public function __construct(
        private MeetingAccess $access,
        private MeetingProviders $providers,
        private MeetingSchedule $schedule,
        private AttendeeList $attendees,
        private MeetingFiles $files,
        private MeetingMail $mail,
        private OnlineMeetings $online,
    ) {}

    /**
     * @param  array<string, mixed>  $data  any of: title, description, starts_at (local), duration_minutes,
     *                                      provider, location, join_url, attendee_ids, guest_emails
     */
    public function handle(Meeting $meeting, User $actor, array $data, bool $following = false): Meeting
    {
        if ($meeting->isCancelled()) {
            throw ValidationException::withMessages(['title' => __('meetings.errors.cancelled')]);
        }

        $meeting->loadMissing(['company', 'project', 'organizer', 'attendees']);
        $company = $meeting->company;
        $organizer = $meeting->organizer;

        $peopleChanged = array_key_exists('attendee_ids', $data) || array_key_exists('guest_emails', $data);
        $people = $peopleChanged ? $this->attendees->resolve(
            $company,
            (array) ($data['attendee_ids'] ?? $meeting->attendees->pluck('user_id')->filter()->all()),
            (array) ($data['guest_emails'] ?? $meeting->attendees->pluck('email')->filter()->all()),
        ) : null;

        if ($people) {
            $this->access->assertCanOrganize($actor, $meeting->project, $people['members']);
        }

        $provider = isset($data['provider']) ? MeetingProvider::from((string) $data['provider']) : null;

        if ($provider && $provider !== $meeting->provider) {
            $this->providers->assertAvailable($company, $provider);
        }

        $meetings = $following && $meeting->series_id
            ? Meeting::query()->with('company')->where('series_id', $meeting->series_id)->where('starts_at', '>=', $meeting->starts_at)
                ->where('status', '!=', 'cancelled')->orderBy('starts_at')->get()->all()
            : [$meeting];

        $timezone = $this->schedule->timezone($company);
        $newStart = isset($data['starts_at']) ? $this->schedule->localStart($company, (string) $data['starts_at']) : null;
        $minutes = isset($data['duration_minutes']) ? (int) $data['duration_minutes'] : null;

        $changes = DB::transaction(function () use ($meetings, $meeting, $data, $provider, $newStart, $minutes, $timezone, $people, $organizer) {
            $changes = [];

            foreach ($meetings as $item) {
                $before = ['provider' => $item->provider, 'external_id' => $item->external_id, 'created_via' => $item->created_via];
                $item->fill(array_intersect_key($data, array_flip(['title', 'description'])));

                if ($newStart) {
                    $local = $item->starts_at->setTimezone($timezone);
                    // The meeting picked moves to the new day and time; the
                    // rest of the series keeps its days and takes the time.
                    $start = $item->is($meeting)
                        ? $newStart
                        : $local->setTime($newStart->hour, $newStart->minute);
                    $length = $minutes ?? $item->durationMinutes();
                    $item->starts_at = $start->utc();
                    $item->ends_at = $start->addMinutes($length)->utc();
                } elseif ($minutes !== null) {
                    $item->ends_at = $item->starts_at->addMinutes($minutes);
                }

                if ($provider || array_key_exists('location', $data) || array_key_exists('join_url', $data)) {
                    $this->providers->place($item, $provider ?? $item->provider, [
                        'location' => $data['location'] ?? $item->location,
                        'join_url' => $data['join_url'] ?? $item->join_url,
                    ]);
                }

                $timeOrPlace = $item->isDirty(['starts_at', 'ends_at', 'provider', 'location', 'join_url']);

                if ($timeOrPlace || $item->isDirty('title')) {
                    $item->sequence++;
                }

                if ($timeOrPlace && $item->reminded_at && $item->starts_at->isFuture()) {
                    $item->reminded_at = null;
                }

                $dirty = $item->isDirty();
                $moved = $item->isDirty(['starts_at', 'ends_at', 'title']);
                $item->save();

                $sync = $people ? $this->attendees->sync($item, $organizer, $people) : ['added' => [], 'removed' => []];
                $changes[] = ['meeting' => $item, 'changed' => $dirty, 'moved' => $moved, 'before' => $before, ...$sync];
            }

            return $changes;
        });

        $this->syncOnline($changes);

        foreach ($changes as $change) {
            /** @var Meeting $item */
            $item = $change['meeting'];
            $this->files->syncAccess($item);
            $addedIds = array_map(fn (MeetingAttendee $a) => $a->id, $change['added']);

            foreach ($change['removed'] as $removed) {
                $this->notifyRemoved($item, $removed);
            }

            if ($change['changed']) {
                $this->mail->toAttendees($item, fn (MeetingAttendee $a) => new MeetingInvitation($item, $a, updated: ! in_array($a->id, $addedIds, true)), exceptUserId: $actor->id);
            } elseif ($addedIds !== []) {
                $item->load('attendees.user');

                foreach ($item->attendees->whereIn('id', $addedIds) as $added) {
                    $this->sendOne($item, $added, new MeetingInvitation($item, $added));
                }
            }
        }

        return $meeting->refresh();
    }

    /**
     * Brings the online meetings along (T-308): moves the ones that moved,
     * removes the ones no longer used, and makes one for meetings just
     * put on Teams (or still waiting for their link), before anyone is
     * emailed the new details.
     *
     * @param  list<array{meeting: Meeting, moved: bool, before: array{provider: MeetingProvider, external_id: string|null, created_via: OnlineOrigin|null}}>  $changes
     */
    private function syncOnline(array $changes): void
    {
        $waiting = [];

        foreach ($changes as $change) {
            $item = $change['meeting'];
            $before = $change['before'];

            if ($before['provider'] !== $item->provider || ($before['external_id'] && $before['external_id'] !== $item->external_id)) {
                $this->online->release($item, $before['provider'], $before['external_id'], $before['created_via']);
            } elseif ($change['moved']) {
                $this->online->moved($item);
            }

            if ($item->isOnline() && ! $item->join_url) {
                $waiting[] = $item;
            }
        }

        $this->online->create($waiting);
    }

    private function notifyRemoved(Meeting $meeting, MeetingAttendee $removed): void
    {
        if ($meeting->ends_at->isPast()) {
            return;
        }

        $this->sendOne($meeting, $removed, new MeetingCancelled($meeting));
    }

    private function sendOne(Meeting $meeting, MeetingAttendee $attendee, \Illuminate\Notifications\Notification $notification): void
    {
        $locale = $attendee->user->locale ?? ($meeting->company->locale ?: app()->getLocale());

        if ($attendee->user) {
            $attendee->user->notify($notification->locale($locale));
        } elseif ($attendee->email) {
            Notification::route('mail', $attendee->email)->notify($notification->locale($locale));
        }
    }
}
