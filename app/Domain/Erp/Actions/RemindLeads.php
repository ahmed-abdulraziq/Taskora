<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Enums\LeadStage;
use App\Domain\Erp\Models\ErpSettings;
use App\Domain\Erp\Models\Lead;
use App\Domain\Erp\Notifications\LeadsDue;
use App\Domain\Erp\Support\Erp;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;

/**
 * Emails each person the possible clients they are to get back to today,
 * once for each date set.
 */
class RemindLeads
{
    public function __construct(private CurrentCompany $current) {}

    /**
     * @return int how many leads it told someone about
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
        // Not injected: they keep the company they were made for.
        $tomorrow = app(CompanyCalendar::class)->today()->addDay()->toDateString();
        $due = Lead::query()->whereIn('stage', LeadStage::open())->whereNull('reminded_at')->where('next_on', '<', $tomorrow)
            ->orderBy('next_on')->orderBy('id')->get();

        if ($due->isEmpty()) {
            return 0;
        }

        $sellers = app(Erp::class)->sellers();
        $told = 0;

        foreach ($due->groupBy('owner_id') as $ownerId => $leads) {
            $owner = $sellers->firstWhere('id', $ownerId);

            // Nobody's, or someone's who no longer sells: it waits for a
            // new owner.
            if ($owner instanceof User) {
                $items = array_values($leads->map(fn (Lead $lead) => ['id' => $lead->id, 'name' => $lead->name, 'step' => $lead->next_step])->all());
                $owner->notify((new LeadsDue($items, $company->slug, $company->name))->locale($owner->locale ?? $company->locale));
                Lead::query()->whereKey($leads->modelKeys())->update(['reminded_at' => now()]);
                $told += count($items);
            }
        }

        return $told;
    }
}
