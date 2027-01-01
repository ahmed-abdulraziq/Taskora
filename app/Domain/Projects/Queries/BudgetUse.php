<?php

namespace App\Domain\Projects\Queries;

use App\Domain\Erp\Queries\ProfitReport;
use App\Domain\Erp\Support\Erp;
use App\Domain\Projects\Enums\BudgetKind;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\ProjectBudget;
use App\Domain\Projects\Support\ProjectAccess;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Models\User;

/**
 * How much of a project's budget is spent, and who sees it: hours for
 * whoever runs the project, money for whoever sees its profit too, since
 * it's made of what people cost.
 *
 * @phpstan-type Budget array{kind: string, total: float, spent: float, percent: int, currency: string|null}
 */
class BudgetUse
{
    public function __construct(private Erp $erp, private ProjectAccess $access) {}

    /**
     * Every hour logged, or everything it cost: hours, expenses and goods.
     */
    public function spent(ProjectBudget $budget): float
    {
        if ($budget->kind === BudgetKind::Hours) {
            return round((int) TimeEntry::query()->finished()->where('project_id', $budget->project_id)->sum('duration_seconds') / 3600, 2);
        }

        return (float) app(ProfitReport::class)->run('1970-01-01', '9999-12-31', [$budget->project_id], false)['totals']['cost'];
    }

    public function percent(ProjectBudget $budget, float $spent): int
    {
        // Rounded down, so 80% is said only once it's reached.
        return (int) floor($spent / max(0.01, (float) $budget->total) * 100 + 1e-6);
    }

    /**
     * The kinds of budget the user can set on it.
     *
     * @return list<string>
     */
    public function kinds(User $user, Project $project): array
    {
        if (! $this->access->canManage($user, $project)) {
            return [];
        }

        return $this->seesMoney($user, $project) ? [BudgetKind::Hours->value, BudgetKind::Amount->value] : [BudgetKind::Hours->value];
    }

    /**
     * @return Budget|null null when there's none, or it isn't theirs to see
     */
    public function for(User $user, Project $project): ?array
    {
        $kinds = $this->kinds($user, $project);
        $budget = $kinds ? ProjectBudget::query()->where('project_id', $project->id)->first() : null;

        if (! $budget || ! in_array($budget->kind->value, $kinds, true)) {
            return null;
        }

        $spent = $this->spent($budget);

        return [
            'kind' => $budget->kind->value,
            'total' => (float) $budget->total,
            'spent' => $spent,
            'percent' => $this->percent($budget, $spent),
            'currency' => $budget->kind === BudgetKind::Amount ? $this->erp->settings()->currency : null,
        ];
    }

    private function seesMoney(User $user, Project $project): bool
    {
        if (! $this->erp->enabled()) {
            return false;
        }

        $projects = $this->erp->profitProjectIds($user);

        return $projects === null || in_array($project->id, $projects, true);
    }
}
