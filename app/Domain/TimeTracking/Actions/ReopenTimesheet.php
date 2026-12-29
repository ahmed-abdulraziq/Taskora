<?php

namespace App\Domain\TimeTracking\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Erp\Support\FinancialRecords;
use App\Domain\TimeTracking\Enums\TimesheetStatus;
use App\Domain\TimeTracking\Models\Timesheet;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * An admin opens a closed week again so its time can be corrected. This
 * is recorded in the audit log.
 */
class ReopenTimesheet
{
    public function __construct(private FinancialRecords $records) {}

    public function handle(User $admin, Timesheet $timesheet, ?string $reason = null): Timesheet
    {
        if (! $timesheet->isLocked()) {
            throw ValidationException::withMessages(['timesheet' => __('time.errors.not_locked')]);
        }

        $this->records->assertWeekReopenable($timesheet);
        $previous = $timesheet->status;

        $timesheet->forceFill([
            'status' => TimesheetStatus::Draft,
            'submitted_at' => null,
            'reviewed_by' => null,
            'reviewed_at' => null,
            'review_note' => $reason,
        ])->save();

        AuditLog::record($admin, 'timesheet.reopened', $timesheet, [
            'user_id' => $timesheet->user_id,
            'week_start' => $timesheet->week_start->toDateString(),
            'previous_status' => $previous->value,
            'reason' => $reason,
        ]);

        return $timesheet;
    }
}
