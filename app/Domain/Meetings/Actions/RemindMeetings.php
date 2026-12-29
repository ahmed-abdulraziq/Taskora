<?php

namespace App\Domain\Meetings\Actions;

use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Meetings\Enums\MeetingStatus;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingAttendee;
use App\Domain\Meetings\Notifications\MeetingReminder;
use App\Domain\Meetings\Support\MeetingMail;

/**
 * Emails attendees 15 minutes before each meeting (T-313), once. Runs
 * every five minutes from the scheduler, for every company.
 */
class RemindMeetings
{
    public const MINUTES_BEFORE = 15;

    public function __construct(private MeetingMail $mail, private CurrentCompany $current) {}

    public function handle(): int
    {
        $sent = 0;

        Meeting::withoutGlobalScopes()
            ->with('company')
            // Not for a company that was deleted and waits to be erased.
            ->whereHas('company')
            ->where('status', MeetingStatus::Scheduled)
            ->whereNull('reminded_at')
            ->where('starts_at', '>', now())
            ->where('starts_at', '<=', now()->addMinutes(self::MINUTES_BEFORE))
            ->orderBy('id')
            ->each(function (Meeting $meeting) use (&$sent) {
                $this->current->runAs($meeting->company, function () use ($meeting, &$sent) {
                    // Claim it first, so two runs never send twice.
                    $claimed = Meeting::query()->whereKey($meeting->id)->whereNull('reminded_at')->update(['reminded_at' => now()]);

                    if ($claimed === 0) {
                        return;
                    }

                    $this->mail->toAttendees($meeting, function (MeetingAttendee $attendee) use ($meeting, &$sent) {
                        $sent++;

                        return new MeetingReminder($meeting, $attendee->user_id !== null);
                    });
                });
            });

        return $sent;
    }
}
