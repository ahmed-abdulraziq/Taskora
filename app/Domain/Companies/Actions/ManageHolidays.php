<?php

namespace App\Domain\Companies\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Holiday;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Adds and removes the company's public holidays (T-118), in the audit
 * log like every other settings change.
 */
class ManageHolidays
{
    /**
     * @param  array{name: string, starts_on: string, ends_on?: string|null}  $data
     */
    public function add(Company $company, User $actor, array $data): Holiday
    {
        $starts = CarbonImmutable::parse($data['starts_on'])->startOfDay();
        $ends = CarbonImmutable::parse($data['ends_on'] ?? $data['starts_on'])->startOfDay();

        if ($ends->lessThan($starts)) {
            throw ValidationException::withMessages(['ends_on' => __('companies.holidays.errors.ends_before_start')]);
        }

        if ($starts->diffInDays($ends) + 1 > Holiday::MAX_DAYS) {
            throw ValidationException::withMessages(['ends_on' => __('companies.holidays.errors.too_long', ['n' => Holiday::MAX_DAYS])]);
        }

        $holiday = Holiday::query()->create([
            'company_id' => $company->id,
            'name' => trim($data['name']),
            'starts_on' => $starts->toDateString(),
            'ends_on' => $ends->toDateString(),
            'created_by' => $actor->id,
        ]);

        AuditLog::record($actor, 'holiday.added', $holiday, $this->details($holiday));

        return $holiday;
    }

    public function remove(Holiday $holiday, User $actor): void
    {
        $details = $this->details($holiday);
        $holiday->delete();

        AuditLog::record($actor, 'holiday.removed', null, $details);
    }

    /**
     * @return array{name: string, starts_on: string, ends_on: string}
     */
    private function details(Holiday $holiday): array
    {
        return [
            'name' => $holiday->name,
            'starts_on' => $holiday->starts_on->toDateString(),
            'ends_on' => $holiday->ends_on->toDateString(),
        ];
    }
}
