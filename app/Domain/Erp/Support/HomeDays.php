<?php

namespace App\Domain\Erp\Support;

use App\Domain\Erp\Enums\LeaveStatus;
use App\Domain\Erp\Models\HomeRequest;
use App\Domain\TimeTracking\Support\CompanyCalendar;

/**
 * Which days people work from home, once approved.
 */
class HomeDays
{
    public function __construct(private CompanyCalendar $calendar) {}

    /**
     * @param  list<int>  $people
     * @return array<int, array<string, true>> by user id, then day
     */
    public function approved(string $from, string $to, array $people): array
    {
        $requests = HomeRequest::query()->whereIn('user_id', $people)
            ->where('status', LeaveStatus::Approved->value)
            ->where('starts_on', '<', $this->calendar->date($to)->addDay()->toDateString())
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $from))
            ->get();
        $days = [];

        foreach ($requests as $request) {
            for ($date = $this->calendar->date($from); $date->toDateString() <= $to; $date = $date->addDay()) {
                if ($request->covers($date)) {
                    $days[$request->user_id][$date->toDateString()] = true;
                }
            }
        }

        return $days;
    }

    public function today(int $personId): bool
    {
        $today = $this->calendar->today()->toDateString();

        return isset($this->approved($today, $today, [$personId])[$personId]);
    }
}
