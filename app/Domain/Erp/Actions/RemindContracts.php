<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Models\Contract;
use App\Domain\Erp\Models\EmployeeFile;
use App\Domain\Erp\Models\ErpSettings;
use App\Domain\Erp\Notifications\ContractsEnding;
use App\Domain\TimeTracking\Support\CompanyCalendar;

/**
 * Emails whoever runs contracts about what runs out soon, once for each
 * date: contracts and IDs 60 days before, trial periods 14.
 */
class RemindContracts
{
    public const DAYS = 60;

    public const PROBATION_DAYS = 14;

    public function __construct(private CurrentCompany $current) {}

    /**
     * @return int how many dates it told someone about
     */
    public function handle(): int
    {
        $told = 0;

        foreach (ErpSettings::withoutGlobalScopes()->whereNotNull('enabled_at')->pluck('company_id') as $companyId) {
            $company = Company::query()->whereKey($companyId)->first();

            if ($company) {
                $told += (int) $this->current->runAs($company, fn () => $this->remind($company));
            }
        }

        return $told;
    }

    private function remind(Company $company): int
    {
        // Not injected: it keeps the company it was made for.
        $today = app(CompanyCalendar::class)->today();
        $from = $today->toDateString();
        $until = fn (int $days) => $today->addDays($days + 1)->toDateString();
        $soon = fn (string $column, string $reminded, int $days) => Contract::query()->whereNotNull('user_id')->whereNull($reminded)
            ->where($column, '>=', $from)->where($column, '<', $until($days))->with('user:id,name')->orderBy($column)->get();

        $ending = $soon('ends_on', 'end_reminded_at', self::DAYS)->whereNull('ended_at')
            // Already renewed.
            ->reject(fn (Contract $c) => Contract::query()->where('user_id', $c->user_id)->where('starts_on', '>', $c->starts_on->addDay()->toDateString())->exists());
        $trials = $soon('probation_ends_on', 'probation_reminded_at', self::PROBATION_DAYS)->whereNull('ended_at');
        $ids = EmployeeFile::query()->whereNull('id_reminded_at')->where('id_expires_on', '>=', $from)->where('id_expires_on', '<', $until(self::DAYS))
            ->whereIn('user_id', Membership::query()->where('company_id', $company->id)->where('status', MemberStatus::Active)->select('user_id'))
            ->with('user:id,name')->orderBy('id_expires_on')->get();

        $items = [
            ...$ending->map(fn (Contract $c) => ['kind' => 'contract', 'name' => $c->user->name ?? $c->person_name, 'date' => (string) $c->ends_on?->toDateString()])->values()->all(),
            ...$trials->map(fn (Contract $c) => ['kind' => 'probation', 'name' => $c->user->name ?? $c->person_name, 'date' => (string) $c->probation_ends_on?->toDateString()])->values()->all(),
            ...$ids->map(fn (EmployeeFile $f) => ['kind' => 'id', 'name' => $f->user->name, 'date' => (string) $f->id_expires_on?->toDateString()])->values()->all(),
        ];

        if ($items === []) {
            return 0;
        }

        $people = Membership::query()->where('company_id', $company->id)->where('status', MemberStatus::Active)->with(['user', 'customRole'])->get()
            ->filter(fn (Membership $m) => $m->can(CompanyPermission::ErpPayroll));

        foreach ($people as $member) {
            $member->user->notify((new ContractsEnding($items, $company->slug, $company->name))->locale($member->user->locale ?? $company->locale));
        }

        Contract::query()->whereKey($ending->pluck('id'))->update(['end_reminded_at' => now()]);
        Contract::query()->whereKey($trials->pluck('id'))->update(['probation_reminded_at' => now()]);
        EmployeeFile::query()->whereKey($ids->pluck('id'))->update(['id_reminded_at' => now()]);

        return count($items);
    }
}
