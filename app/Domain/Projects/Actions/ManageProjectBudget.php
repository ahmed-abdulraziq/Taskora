<?php

namespace App\Domain\Projects\Actions;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Support\Erp;
use App\Domain\Projects\Enums\BudgetKind;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\ProjectBudget;
use App\Domain\Projects\Notifications\BudgetNearlySpent;
use App\Domain\Projects\Queries\BudgetUse;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;

/**
 * A project's budget, and telling its leads when 80% of it is spent and
 * when all of it is.
 */
class ManageProjectBudget
{
    public function __construct(private BudgetUse $use, private CurrentCompany $current) {}

    public function set(Project $project, User $actor, BudgetKind $kind, float $total): ProjectBudget
    {
        $this->authorize($project, $actor, $kind);

        // A new budget starts over: its marks are told again.
        return ProjectBudget::query()->updateOrCreate(
            ['project_id' => $project->id],
            ['company_id' => $project->company_id, 'kind' => $kind, 'total' => number_format($total, 2, '.', ''), 'alerted' => 0, 'set_by' => $actor->id],
        );
    }

    public function remove(Project $project, User $actor): void
    {
        $this->authorize($project, $actor);
        ProjectBudget::query()->where('project_id', $project->id)->delete();
    }

    /**
     * Nobody replaces a budget they can't see.
     */
    private function authorize(Project $project, User $actor, ?BudgetKind $kind = null): void
    {
        $kinds = $this->use->kinds($actor, $project);
        $current = ProjectBudget::query()->where('project_id', $project->id)->first()?->kind;

        foreach (array_filter([$kind, $current]) as $needed) {
            if (! in_array($needed->value, $kinds, true)) {
                throw new AuthorizationException(__('projects.budget.money_only'));
            }
        }
    }

    /**
     * Checks every budget of the projects still running.
     *
     * @return int budgets people were told about
     */
    public function check(): int
    {
        $told = 0;
        $companies = ProjectBudget::withoutGlobalScopes()->where('alerted', '<', max(ProjectBudget::MARKS))->distinct()->pluck('company_id');

        foreach (Company::query()->whereKey($companies)->get() as $company) {
            $told += (int) $this->current->runAs($company, fn () => $this->checkIn($company));
        }

        return $told;
    }

    private function checkIn(Company $company): int
    {
        $told = 0;
        $erp = app(Erp::class);
        $budgets = ProjectBudget::query()
            ->where('alerted', '<', max(ProjectBudget::MARKS))
            ->whereHas('project', fn ($q) => $q->whereNull('archived_at'))
            ->with('project')->orderBy('id')->get();

        foreach ($budgets as $budget) {
            if ($budget->kind === BudgetKind::Amount && ! $erp->enabled()) {
                continue;
            }

            $percent = $this->use->percent($budget, $this->use->spent($budget));
            $mark = max([0, ...array_filter(ProjectBudget::MARKS, fn (int $mark) => $percent >= $mark)]);

            // Claimed by the mark it had, so two runs tell it once.
            if ($mark <= $budget->alerted || ! ProjectBudget::query()->whereKey($budget->id)->where('alerted', $budget->alerted)->update(['alerted' => $mark])) {
                continue;
            }

            foreach ($this->audience($budget, $erp) as $user) {
                $user->notify((new BudgetNearlySpent($budget->project->only(['key', 'name']), $percent, $company->slug))->locale($user->locale ?? $company->locale));
            }

            $told++;
        }

        return $told;
    }

    /**
     * The project's leads and whoever set the budget; for one in money,
     * only those of them who see what projects cost.
     *
     * @return Collection<int, User>
     */
    private function audience(ProjectBudget $budget, Erp $erp): Collection
    {
        $leads = $budget->project->members()->wherePivot('role', ProjectRole::Lead->value)->pluck('users.id')->map(fn ($id) => (int) $id)->all();

        return Membership::query()
            ->where('company_id', $budget->company_id)
            ->where('status', MemberStatus::Active)
            ->whereIn('user_id', [...$leads, $budget->set_by])
            ->with(['user', 'customRole'])->get()
            ->filter(fn (Membership $member) => $budget->kind === BudgetKind::Hours
                || $member->can(CompanyPermission::ErpFinance)
                || ($erp->settings()->leads_see_profit && in_array($member->user_id, $leads, true)))
            ->map(fn (Membership $member) => $member->user)->values()->toBase();
    }
}
