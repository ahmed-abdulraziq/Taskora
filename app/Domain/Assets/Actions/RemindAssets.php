<?php

namespace App\Domain\Assets\Actions;

use App\Domain\Assets\Models\AssetCustody;
use App\Domain\Assets\Notifications\AssetDue;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\TimeTracking\Support\CompanyCalendar;

/**
 * Emails people the day before they're to give something back, once for
 * each date.
 */
class RemindAssets
{
    public function __construct(private CurrentCompany $current) {}

    /**
     * @return int how many people it told
     */
    public function handle(): int
    {
        $told = 0;
        $companies = AssetCustody::withoutGlobalScopes()->whereNull('returned_on')->whereNull('reminded_at')->whereNotNull('due_on')->distinct()->pluck('company_id');

        foreach (Company::query()->whereKey($companies)->get() as $company) {
            $told += (int) $this->current->runAs($company, fn () => $this->remind($company));
        }

        return $told;
    }

    private function remind(Company $company): int
    {
        // Not injected: it keeps the company it was made for.
        $tomorrow = app(CompanyCalendar::class)->today()->addDay()->toDateString();
        $told = 0;
        $due = AssetCustody::query()->whereNull('returned_on')->whereNull('reminded_at')->whereDate('due_on', '<=', $tomorrow)
            ->whereIn('user_id', Membership::query()->where('company_id', $company->id)->where('status', MemberStatus::Active)->select('user_id'))
            ->with(['user', 'asset'])->get();

        foreach ($due as $custody) {
            if ($custody->user && $custody->due_on) {
                $custody->user->notify((new AssetDue($custody->asset->name, $custody->due_on->toDateString(), $company->slug))->locale($custody->user->locale ?? $company->locale));
                $custody->fill(['reminded_at' => now()])->save();
                $told++;
            }
        }

        return $told;
    }
}
