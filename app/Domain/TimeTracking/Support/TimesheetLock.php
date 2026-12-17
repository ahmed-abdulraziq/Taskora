<?php

namespace App\Domain\TimeTracking\Support;

use App\Domain\TimeTracking\Enums\TimesheetStatus;
use App\Domain\TimeTracking\Models\Timesheet;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * Submitted and approved weeks are closed: no time can be added, changed
 * or removed in them.
 */
class TimesheetLock
{
    public function __construct(private CompanyCalendar $calendar) {}

    public function statusFor(int $userId, CarbonInterface|string $day): TimesheetStatus
    {
        $status = Timesheet::query()
            ->where('user_id', $userId)
            ->whereDate('week_start', $this->calendar->weekStart($day)->toDateString())
            ->value('status');

        return $status instanceof TimesheetStatus ? $status : (TimesheetStatus::tryFrom((string) $status) ?? TimesheetStatus::Draft);
    }

    public function isLocked(int $userId, CarbonInterface|string $day): bool
    {
        return $this->statusFor($userId, $day)->isLocked();
    }

    /**
     * @throws ValidationException when the week is closed
     */
    public function assertOpen(int $userId, CarbonInterface|string $day, string $field = 'spent_on'): void
    {
        if ($this->isLocked($userId, $day)) {
            throw ValidationException::withMessages([$field => __('time.errors.week_locked')]);
        }
    }
}
