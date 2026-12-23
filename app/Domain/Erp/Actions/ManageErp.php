<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\CustomRole;
use App\Domain\Erp\Models\Advance;
use App\Domain\Erp\Models\Contract;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Models\ErpSettings;
use App\Domain\Erp\Models\Expense;
use App\Domain\Erp\Models\Purchase;
use App\Domain\Erp\Models\StockMovement;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\LegalDetails;
use App\Domain\Erp\Support\PayrollDefaults;
use App\Domain\Erp\Support\PeopleDefaults;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns a company's ERP section on and off and keeps its settings. Turning
 * it off hides it and keeps everything in it.
 */
class ManageErp
{
    /** What only people with erp.finance may change. */
    private const FINANCE_FIELDS = ['leads_see_profit', 'locked_until', 'account_codes'];

    public function __construct(private Erp $erp) {}

    public function enable(Company $company, User $actor): ErpSettings
    {
        return DB::transaction(function () use ($company, $actor) {
            // One at a time, so two clicks can't make two rows.
            Company::query()->lockForUpdate()->findOrFail($company->id);
            $settings = $this->erp->settings($company);

            if ($settings->isEnabled()) {
                return $settings;
            }

            $first = ! $settings->exists;
            $settings->enabled_at = now()->toImmutable();

            if ($first) {
                $settings->attendance_from = CarbonImmutable::now($company->timezone)->startOfDay();
            }

            $settings->save();

            if ($first) {
                $this->addAccountantRole($company, $actor);
                PeopleDefaults::add($company->id, (string) $company->country, $company->locale);
                PayrollDefaults::add($company->id, (string) $company->country);
            }

            AuditLog::record($actor, 'erp.enabled');

            return $settings->refresh();
        });
    }

    public function disable(Company $company, User $actor): ErpSettings
    {
        $settings = $this->erp->settings($company);

        if ($settings->isEnabled()) {
            $settings->forceFill(['enabled_at' => null])->save();
            AuditLog::record($actor, 'erp.disabled');
        }

        return $settings;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Company $company, User $actor, array $data): ErpSettings
    {
        $settings = $this->erp->settings($company);

        if (! $this->erp->finance()) {
            $data = array_diff_key($data, array_flip(self::FINANCE_FIELDS));
        }

        if (isset($data['currency']) && $data['currency'] !== $settings->currency && $this->hasAmounts($company)) {
            throw ValidationException::withMessages(['currency' => __('erp.errors.currency_locked')]);
        }

        if (array_key_exists('legal', $data)) {
            $data['legal'] = LegalDetails::clean((array) $data['legal']);
        }

        $settings->fill($data);
        $changed = array_keys($settings->getDirty());
        $settings->save();

        if ($changed !== []) {
            AuditLog::record($actor, 'erp.settings_updated', $settings, ['fields' => $changed]);
        }

        return $settings;
    }

    public function hasAmounts(Company $company): bool
    {
        return ErpDocument::query()->where('company_id', $company->id)->exists()
            || Expense::query()->where('company_id', $company->id)->exists()
            || Advance::query()->where('company_id', $company->id)->exists()
            || Contract::query()->where('company_id', $company->id)->exists()
            || Purchase::query()->where('company_id', $company->id)->exists()
            || StockMovement::query()->where('company_id', $company->id)->exists();
    }

    /**
     * A ready role for whoever keeps the books, to give or change.
     */
    private function addAccountantRole(Company $company, User $actor): void
    {
        $name = __('erp.accountant.name', locale: $company->locale);

        if (CustomRole::query()->where('name', $name)->exists()) {
            return;
        }

        $role = new CustomRole([
            'name' => $name,
            'description' => __('erp.accountant.description', locale: $company->locale),
            'permissions' => [
                CompanyPermission::ManageClients->value,
                CompanyPermission::ErpSales->value,
                CompanyPermission::ErpExpenses->value,
                CompanyPermission::ErpFinance->value,
                CompanyPermission::ErpStock->value,
            ],
        ]);
        $role->company_id = $company->id;
        $role->created_by = $actor->id;
        $role->save();
    }
}
