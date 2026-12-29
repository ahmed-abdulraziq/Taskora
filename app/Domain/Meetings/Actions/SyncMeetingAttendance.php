<?php

namespace App\Domain\Meetings\Actions;

use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Meetings\Enums\AttendanceSource;
use App\Domain\Meetings\Enums\MeetingProvider;
use App\Domain\Meetings\Enums\MeetingStatus;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingAttendanceRecord;
use App\Domain\Meetings\Models\MeetingAttendee;
use App\Domain\Meetings\Providers\AttendanceRecord;
use App\Domain\Meetings\Providers\AttendanceReport;
use App\Domain\Meetings\Providers\ProviderException;
use App\Domain\Meetings\Support\MeetingConnections;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Reads who attended an online meeting from the service's attendance
 * report (T-503) and keeps each join and leave. Reports can come late, so
 * it reads again 15 minutes, 1, 6 and 24 hours after the meeting ends;
 * every read replaces the last, so reading twice never doubles anything.
 *
 * People are matched to members by email. Attendees nobody marked by hand
 * are marked as attended or not from the report.
 */
class SyncMeetingAttendance
{
    /** Minutes after the end for each automatic read. */
    public const CHECKS = [15, 60, 360, 1440];

    /** A repeating meeting shares one link: its runs are told apart by time. */
    private const SERIES_WINDOW_MINUTES = 120;

    public function __construct(private MeetingConnections $connections) {}

    /**
     * Meetings (of every company) due for a read now.
     *
     * @return Builder<Meeting>
     */
    public function due(): Builder
    {
        $online = array_values(array_map(fn (MeetingProvider $p) => $p->value, array_filter(MeetingProvider::cases(), fn (MeetingProvider $p) => $p->isOnline())));

        return Meeting::withoutGlobalScopes()
            ->whereHas('company')
            ->whereIn('provider', $online)
            ->whereNotNull('external_id')
            ->where('status', MeetingStatus::Scheduled)
            ->where('attendance_checks', '<', count(self::CHECKS))
            ->where('ends_at', '<=', now()->subMinutes(self::CHECKS[0]))
            ->where(fn (Builder $q) => $q->whereNull('attendance_check_at')->orWhere('attendance_check_at', '<=', now()));
    }

    /**
     * Reads the report and stores it. Returns how many people it found, or
     * null when there is no report yet (or it couldn't be read).
     */
    public function handle(Meeting $meeting, bool $now = false): ?int
    {
        $meeting->loadMissing('company');

        if (! $meeting->isOnline() || ! $meeting->external_id || $meeting->isCancelled() || ! $meeting->starts_at->isPast()) {
            return null;
        }

        $connection = $this->connections->find($meeting->company, $meeting->provider);

        if ($connection && $connection->company_id !== $meeting->company_id) {
            // Never read one company's meeting with another's account.
            throw new LogicException('Meeting and connection belong to different companies.');
        }

        $reports = null;

        if ($connection && $this->connections->enabled()) {
            try {
                $reports = $this->connections->client($meeting->provider)->attendance($connection, $meeting->external_id);
            } catch (ProviderException $e) {
                $this->connections->failed($connection, $e);
            }
        }

        $found = $reports === null ? null : $this->store($meeting, $this->reportsFor($meeting, $reports));

        if (! $now) {
            $this->scheduleNext($meeting);
        }

        return $found;
    }

    /**
     * The runs of the online meeting that were this meeting.
     *
     * @param  list<AttendanceReport>  $reports
     * @return list<AttendanceReport>
     */
    private function reportsFor(Meeting $meeting, array $reports): array
    {
        if (! $meeting->series_id) {
            return $reports;
        }

        $from = $meeting->starts_at->subMinutes(self::SERIES_WINDOW_MINUTES);
        $to = $meeting->ends_at->addMinutes(self::SERIES_WINDOW_MINUTES);

        return array_values(array_filter($reports, fn (AttendanceReport $r) => $r->startedAt >= $from && $r->startedAt <= $to));
    }

    /**
     * @param  list<AttendanceReport>  $reports
     */
    private function store(Meeting $meeting, array $reports): ?int
    {
        if ($reports === []) {
            return null;
        }

        $records = array_map(
            fn (AttendanceRecord $r) => new AttendanceRecord($r->email ? mb_strtolower(trim($r->email)) : null, $r->name, $r->role, $r->intervals),
            array_merge(...array_map(fn (AttendanceReport $r) => $r->records, $reports)),
        );
        $emails = array_values(array_unique(array_filter(array_map(fn (AttendanceRecord $r) => $r->email, $records))));
        $members = $this->membersByEmail($meeting, $emails);

        return DB::transaction(function () use ($meeting, $records, $members) {
            MeetingAttendanceRecord::query()->where('meeting_id', $meeting->id)->delete();
            $people = [];

            foreach ($records as $record) {
                $userId = $record->email ? ($members[$record->email] ?? null) : null;
                $people[$record->email ?? $record->name] = $userId;

                foreach ($record->intervals as $interval) {
                    MeetingAttendanceRecord::query()->create([
                        'company_id' => $meeting->company_id,
                        'meeting_id' => $meeting->id,
                        'user_id' => $userId,
                        'email' => $record->email,
                        'name' => mb_substr($record->name, 0, 255),
                        'role' => $record->role ? mb_substr($record->role, 0, 40) : null,
                        'joined_at' => $interval['joined_at'],
                        'left_at' => $interval['left_at'],
                        'duration_seconds' => $interval['seconds'],
                    ]);
                }
            }

            $this->markAttendees($meeting, array_values(array_filter($people)), array_map('strval', array_keys($people)));
            $meeting->forceFill(['attendance_synced_at' => now()])->save();

            return count($people);
        });
    }

    /**
     * Marks attendees from the report, except those someone marked by hand.
     *
     * @param  list<int>  $userIds
     * @param  list<string>  $emails  everyone found, by email (or name)
     */
    private function markAttendees(Meeting $meeting, array $userIds, array $emails): void
    {
        $emails = array_map('mb_strtolower', $emails);
        $source = AttendanceSource::reportOf($meeting->provider);

        MeetingAttendee::query()->where('meeting_id', $meeting->id)->get()
            ->each(function (MeetingAttendee $attendee) use ($userIds, $emails, $source) {
                if ($attendee->attendance_source !== null && $attendee->attendance_source !== $source) {
                    return;
                }

                $there = $attendee->user_id
                    ? in_array($attendee->user_id, $userIds, true)
                    : ($attendee->email !== null && in_array(mb_strtolower($attendee->email), $emails, true));

                $attendee->forceFill(['attended' => $there, 'attendance_source' => $source])->save();
            });
    }

    /**
     * The company's members among these emails: email => user id.
     *
     * @param  list<string>  $emails
     * @return array<string, int>
     */
    private function membersByEmail(Meeting $meeting, array $emails): array
    {
        if ($emails === []) {
            return [];
        }

        $members = [];

        User::query()
            ->whereIn('id', $meeting->company->memberships()->where('status', MemberStatus::Active)->select('user_id'))
            ->whereIn(DB::raw('LOWER(email)'), $emails)
            ->get(['id', 'email'])
            ->each(function (User $user) use (&$members) {
                $members[mb_strtolower($user->email)] = $user->id;
            });

        return $members;
    }

    private function scheduleNext(Meeting $meeting): void
    {
        $checks = min(count(self::CHECKS), $meeting->attendance_checks + 1);

        $meeting->forceFill([
            'attendance_checks' => $checks,
            'attendance_check_at' => isset(self::CHECKS[$checks]) ? $meeting->ends_at->addMinutes(self::CHECKS[$checks]) : null,
        ])->save();
    }
}
