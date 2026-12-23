<?php

namespace App\Domain\Meetings\Actions;

use App\Domain\Companies\Models\Company;
use App\Domain\Meetings\Enums\MeetingProvider;
use App\Domain\Meetings\Enums\MeetingStatus;
use App\Domain\Meetings\Enums\Recurrence;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingAttendee;
use App\Domain\Meetings\Models\MeetingSeries;
use App\Domain\Meetings\Notifications\MeetingInvitation;
use App\Domain\Meetings\Support\AttendeeList;
use App\Domain\Meetings\Support\MeetingAccess;
use App\Domain\Meetings\Support\MeetingMail;
use App\Domain\Meetings\Support\MeetingProviders;
use App\Domain\Meetings\Support\MeetingSchedule;
use App\Domain\Meetings\Support\OnlineMeetings;
use App\Domain\Projects\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Creates a meeting, or every meeting of a repeating series (T-310,
 * T-313), makes its Teams meeting when it is on Teams (T-308), and emails
 * the invite with a calendar file to everyone but the organizer.
 */
class ScheduleMeeting
{
    public function __construct(
        private MeetingAccess $access,
        private MeetingProviders $providers,
        private MeetingSchedule $schedule,
        private AttendeeList $attendees,
        private MeetingMail $mail,
        private OnlineMeetings $online,
    ) {}

    /**
     * @param  array<string, mixed>  $data  title, starts_at (local), duration_minutes, provider, location, join_url,
     *                                      description, project_id, attendee_ids, guest_emails, agenda (titles),
     *                                      recurrence {frequency, until, except_dates}
     */
    public function handle(Company $company, User $organizer, array $data): Meeting
    {
        $project = null;

        if (! empty($data['project_id'])) {
            $project = Project::query()->find((int) $data['project_id']);

            if (! $project) {
                throw ValidationException::withMessages(['project_id' => __('meetings.errors.project_not_yours')]);
            }
        }

        $people = $this->attendees->resolve($company, (array) ($data['attendee_ids'] ?? []), (array) ($data['guest_emails'] ?? []));
        $this->access->assertCanOrganize($organizer, $project, $people['members']);

        $provider = MeetingProvider::from((string) ($data['provider'] ?? $this->providers->default($company)->value));
        $this->providers->assertAvailable($company, $provider);

        $recurrence = (array) ($data['recurrence'] ?? []);
        $frequency = Recurrence::tryFrom((string) ($recurrence['frequency'] ?? ''));
        $start = $this->schedule->localStart($company, (string) $data['starts_at']);
        $starts = $this->schedule->occurrences(
            $company,
            $start,
            $frequency,
            isset($recurrence['until']) ? (string) $recurrence['until'] : null,
            array_values(array_map('strval', (array) ($recurrence['except_dates'] ?? []))),
        );
        $minutes = (int) $data['duration_minutes'];

        $meetings = DB::transaction(function () use ($company, $organizer, $data, $project, $provider, $frequency, $recurrence, $starts, $minutes, $people) {
            $series = $frequency ? MeetingSeries::query()->create([
                'company_id' => $company->id,
                'frequency' => $frequency,
                'until' => (string) $recurrence['until'],
                'except_dates' => array_values(array_map('strval', (array) ($recurrence['except_dates'] ?? []))),
                'created_by' => $organizer->id,
            ]) : null;

            $made = [];

            foreach ($starts as $localStart) {
                $meeting = new Meeting([
                    'company_id' => $company->id,
                    'series_id' => $series?->id,
                    'project_id' => $project?->id,
                    'organizer_id' => $organizer->id,
                    'title' => (string) $data['title'],
                    'description' => $data['description'] ?? null,
                    'starts_at' => $localStart->utc(),
                    'ends_at' => $localStart->addMinutes($minutes)->utc(),
                    'status' => MeetingStatus::Scheduled,
                    'uid' => (string) Str::uuid(),
                ]);
                $this->providers->place($meeting, $provider, $data);
                $meeting->save();

                $this->attendees->sync($meeting, $organizer, $people);

                foreach (array_values((array) ($data['agenda'] ?? [])) as $i => $title) {
                    if (trim((string) $title) !== '') {
                        $meeting->agendaItems()->create(['company_id' => $company->id, 'title' => trim((string) $title), 'position' => $i]);
                    }
                }

                $made[] = $meeting;
            }

            return $made;
        });

        // On Teams: one online meeting, for the meeting or its whole series.
        // If Teams refuses, the meetings stay, with the reason on them.
        if ($provider->isOnline()) {
            $this->online->create($meetings);
        }

        $first = $meetings[0];
        $series = count($meetings) > 1 ? $meetings : [];

        $this->mail->toAttendees(
            $first,
            fn (MeetingAttendee $attendee) => new MeetingInvitation($first, $attendee, series: $series),
            exceptUserId: $organizer->id,
        );

        return $first;
    }
}
