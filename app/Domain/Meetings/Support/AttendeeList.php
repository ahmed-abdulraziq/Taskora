<?php

namespace App\Domain\Meetings\Support;

use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Meetings\Enums\AttendeeResponse;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingAttendee;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Who is invited: members by id, and guests from outside by email. An
 * email that belongs to a member of the company counts as that member.
 */
class AttendeeList
{
    /**
     * @param  array<mixed>  $memberIds
     * @param  array<mixed>  $emails
     * @return array{members: list<int>, emails: list<string>}
     */
    public function resolve(Company $company, array $memberIds, array $emails): array
    {
        $emails = array_values(array_unique(array_filter(array_map(fn ($e) => Str::lower(trim(is_scalar($e) ? (string) $e : '')), $emails))));

        $byEmail = $emails === [] ? [] : Membership::query()
            ->where('company_id', $company->id)
            ->where('status', MemberStatus::Active)
            ->whereHas('user', fn ($q) => $q->whereIn('email', $emails))
            ->with('user')
            ->get()
            ->mapWithKeys(fn (Membership $m) => [Str::lower($m->user->email) => $m->user_id])
            ->all();

        $members = array_values(array_unique([...array_map(fn ($id) => (int) $id, array_values($memberIds)), ...array_values($byEmail)]));

        return [
            'members' => $members,
            'emails' => array_values(array_diff($emails, array_keys($byEmail))),
        ];
    }

    /**
     * Makes the attendee rows match the list. The organizer is always in,
     * as accepted. Returns the rows added and removed.
     *
     * @param  array{members: list<int>, emails: list<string>}  $people
     * @return array{added: list<MeetingAttendee>, removed: list<MeetingAttendee>}
     */
    public function sync(Meeting $meeting, User $organizer, array $people): array
    {
        $meeting->load('attendees');
        $members = array_values(array_unique([$organizer->id, ...$people['members']]));
        $added = [];
        $removed = [];

        foreach ($meeting->attendees as $attendee) {
            $keep = $attendee->user_id
                ? in_array($attendee->user_id, $members, true)
                : in_array((string) $attendee->email, $people['emails'], true);

            if (! $keep) {
                $removed[] = $attendee;
                $attendee->delete();
            }
        }

        $existingUsers = $meeting->attendees->pluck('user_id')->filter()->map(fn ($id) => (int) $id)->all();
        $existingEmails = $meeting->attendees->pluck('email')->filter()->all();

        foreach ($members as $userId) {
            if (! in_array($userId, $existingUsers, true)) {
                $added[] = $meeting->attendees()->create([
                    'company_id' => $meeting->company_id,
                    'user_id' => $userId,
                    'response' => $userId === $organizer->id ? AttendeeResponse::Accepted : AttendeeResponse::Pending,
                    'responded_at' => $userId === $organizer->id ? now() : null,
                ]);
            }
        }

        foreach ($people['emails'] as $email) {
            if (! in_array($email, $existingEmails, true)) {
                $added[] = $meeting->attendees()->create([
                    'company_id' => $meeting->company_id,
                    'email' => $email,
                    'response' => AttendeeResponse::Pending,
                ]);
            }
        }

        $meeting->unsetRelation('attendees');

        return ['added' => $added, 'removed' => $removed];
    }
}
