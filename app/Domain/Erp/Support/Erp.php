<?php

namespace App\Domain\Erp\Support;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Enums\AttendanceCheck;
use App\Domain\Erp\Models\ErpSettings;
use App\Domain\Erp\Models\Expense;
use App\Domain\Projects\Models\Project;
use App\Domain\TimeTracking\Support\Approvers;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The current company's ERP: its settings, whether it's on, and who may
 * see what.
 *
 * - erp.sales: catalogue, rates billed, quotes, statements and payments.
 * - erp.expenses: everyone's expenses, approving and paying them back.
 * - erp.people: everyone's leave, attendance and advances (see People).
 * - erp.payroll: contracts and salaries (see PayrollAccess). Owners only,
 *   unless a custom role gives it.
 * - erp.stock: suppliers, purchases and stock, once the company turns
 *   them on.
 * - erp.finance: profit and what people's hours cost. Owners only, unless
 *   a custom role gives it.
 * - Everyone but Guests adds their own expenses; managers approve those of
 *   the people who report to them.
 * - A project's lead sees its profit when the company allows it, as one
 *   total, never what a person costs.
 */
class Erp
{
    /** Tax rate and currency to start with, by the company's country. */
    private const COUNTRIES = [
        'SA' => ['SAR', '15.00'],
        'EG' => ['EGP', '14.00'],
        'AE' => ['AED', '5.00'],
        'BH' => ['BHD', '10.00'],
        'OM' => ['OMR', '5.00'],
        'QA' => ['QAR', '0.00'],
        'KW' => ['KWD', '0.00'],
        'JO' => ['JOD', '16.00'],
    ];

    /** Two decimals each: dinars and rials with three aren't offered yet. */
    public const CURRENCIES = ['SAR', 'EGP', 'AED', 'QAR', 'USD', 'EUR', 'GBP'];

    public const LEGAL_FIELDS = [
        'legal_name', 'tax_number', 'registration_number', 'building', 'street', 'district', 'city', 'postal_code', 'country',
    ];

    public function __construct(private CurrentCompany $current, private Approvers $approvers) {}

    /**
     * The company's settings, or unsaved defaults when it never had any.
     */
    public function settings(?Company $company = null): ErpSettings
    {
        $company ??= $this->current->get();
        $settings = $company ? ErpSettings::withoutGlobalScopes()->where('company_id', $company->id)->first() : null;

        if ($settings) {
            return $settings;
        }

        [$currency, $rate] = self::COUNTRIES[strtoupper((string) $company?->country)] ?? self::COUNTRIES['SA'];

        return new ErpSettings([
            'company_id' => $company?->id,
            'currency' => in_array($currency, self::CURRENCIES, true) ? $currency : 'USD',
            'tax_registered' => false,
            'tax_rate' => $rate,
            'payment_days' => 30,
            'quote_valid_days' => 30,
            'leads_see_profit' => false,
            'uses_stock' => false,
            'remind_clients' => false,
            'late_grace_minutes' => 15,
            'attendance_check' => AttendanceCheck::None,
            'payroll_day_basis' => '30',
            'payroll_deducts_absence' => true,
        ]);
    }

    public function enabled(?Company $company = null): bool
    {
        return $this->settings($company)->isEnabled();
    }

    /**
     * Whether the member sees the section at all.
     */
    public function visibleTo(?Membership $membership): bool
    {
        return $membership !== null && $membership->isActive() && $membership->role !== CompanyRole::Guest;
    }

    public function can(CompanyPermission $permission): bool
    {
        return $this->current->can($permission);
    }

    public function sales(): bool
    {
        return $this->can(CompanyPermission::ErpSales);
    }

    /**
     * Who can follow up a possible client: whoever has erp.sales.
     *
     * @return Collection<int, User>
     */
    public function sellers(): Collection
    {
        return Membership::query()
            ->where('company_id', $this->current->id())
            ->where('status', MemberStatus::Active)
            ->with(['user', 'customRole'])
            ->get()
            ->filter(fn (Membership $member) => $member->can(CompanyPermission::ErpSales))
            ->map(fn (Membership $member) => $member->user)
            ->sortBy(fn (User $user) => mb_strtolower($user->name))
            ->values()
            ->toBase();
    }

    public function expenses(): bool
    {
        return $this->can(CompanyPermission::ErpExpenses);
    }

    /**
     * Runs suppliers, purchases and stock, when the company uses them.
     */
    public function stock(): bool
    {
        return $this->settings()->uses_stock && $this->can(CompanyPermission::ErpStock);
    }

    public function finance(): bool
    {
        return $this->can(CompanyPermission::ErpFinance);
    }

    /**
     * Decides on someone's expense: never on your own, unless you own the
     * company.
     */
    public function canReviewExpense(User $user, Expense $expense): bool
    {
        if ($expense->user_id === $user->id) {
            return $this->current->membership()?->role === CompanyRole::Owner;
        }

        return $this->expenses() || ($expense->user_id !== null && in_array($expense->user_id, $this->approvers->reportsOf($user), true));
    }

    public function canSeeExpense(User $user, Expense $expense): bool
    {
        return $expense->user_id === $user->id || $this->canReviewExpense($user, $expense);
    }

    public function reviewsExpenses(User $user): bool
    {
        return $this->expenses() || $this->approvers->reportsOf($user) !== [];
    }

    /**
     * What an expense cost the company: a company registered for tax gets
     * the tax back, so only the rest counts.
     *
     * @return numeric-string
     */
    public function expenseNet(Expense $expense): string
    {
        return $this->settings()->tax_registered ? Money::minus($expense->amount, $expense->tax_amount) : $expense->amount;
    }

    /**
     * The projects whose profit the user sees: null for all of them.
     *
     * @return list<int>|null
     */
    public function profitProjectIds(User $user): ?array
    {
        if ($this->finance()) {
            return null;
        }

        if (! $this->visibleTo($this->current->membership()) || ! $this->settings()->leads_see_profit) {
            return [];
        }

        return array_values(Project::query()
            ->whereHas('members', fn ($q) => $q->where('users.id', $user->id)->where('project_user.role', ProjectRole::Lead->value))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all());
    }

    /**
     * @throws ValidationException when the day is in a closed period
     */
    public function assertPeriodOpen(CarbonInterface|string $day, string $field): void
    {
        $locked = $this->settings()->locked_until;
        $day = $day instanceof CarbonInterface ? $day->toDateString() : substr($day, 0, 10);

        if ($locked && $day <= $locked->toDateString()) {
            throw ValidationException::withMessages([$field => __('erp.errors.period_locked', ['date' => $locked->toDateString()])]);
        }
    }
}
