<?php

namespace App\Domain\TimeTracking\Actions;

use App\Domain\TimeTracking\Enums\TimesheetStatus;
use App\Domain\TimeTracking\Models\Timesheet;
use App\Domain\TimeTracking\Notifications\TimesheetReviewed;
use App\Domain\TimeTracking\Support\Approvers;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * A manager approves a submitted week, which closes it for good, or sends
 * it back with a note, which opens it again for changes.
 */
class ReviewTimesheet
{
    public function __construct(private Approvers $approvers) {}

    public function approve(User $reviewer, Timesheet $timesheet): Timesheet
    {
        return $this->review($reviewer, $timesheet, TimesheetStatus::Approved, null);
    }

    public function reject(User $reviewer, Timesheet $timesheet, string $note): Timesheet
    {
        return $this->review($reviewer, $timesheet, TimesheetStatus::Rejected, $note);
    }

    private function review(User $reviewer, Timesheet $timesheet, TimesheetStatus $status, ?string $note): Timesheet
    {
        if (! $this->approvers->canReview($reviewer, $timesheet->user_id)) {
            throw new AuthorizationException(__('time.errors.not_your_report'));
        }

        if ($timesheet->status !== TimesheetStatus::Submitted) {
            throw ValidationException::withMessages(['timesheet' => __('time.errors.not_submitted')]);
        }

        $timesheet->forceFill([
            'status' => $status,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'review_note' => $note,
        ])->save();

        if ($status === TimesheetStatus::Rejected) {
            $timesheet->user->notify(
                (new TimesheetReviewed($timesheet, $reviewer))->locale($timesheet->user->locale ?? app()->getLocale())
            );
        }

        return $timesheet;
    }
}
