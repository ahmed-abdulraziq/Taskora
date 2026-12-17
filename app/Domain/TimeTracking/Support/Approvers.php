<?php

namespace App\Domain\TimeTracking\Support;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Department;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Models\User;

/**
 * Who reviews whose time.
 *
 * - Owners and Admins (timesheets.manage) see everyone's time and can
 *   approve any week but their own (an Owner may approve their own).
 * - Anyone else reviews the people who report to them: their direct
 *   reports (manager_id) and the members of the departments they head.
 * - Managers (reports.view) see the time of the people they review.
 * - Everyone sees their own time.
 */
class Approvers
{
    /** @var array<int, list<int>> */
    private array $cache = [];

    public function __construct(private CurrentCompany $current) {}

    public function managesAll(): bool
    {
        return $this->current->can(CompanyPermission::ManageTimesheets);
    }

    /**
     * The people whose weeks this user reviews (not counting "everyone"
     * for admins: check managesAll() first).
     *
     * @return list<int>
     */
    public function reportsOf(User $reviewer): array
    {
        $companyId = (int) $this->current->id();

        return $this->cache[$reviewer->id] ??= (function () use ($reviewer, $companyId) {
            $departments = Department::query()->where('head_user_id', $reviewer->id)->pluck('id');

            return array_values(Membership::query()
                ->where('company_id', $companyId)
                ->where('status', MemberStatus::Active)
                ->where('user_id', '!=', $reviewer->id)
                ->where(fn ($q) => $q->where('manager_id', $reviewer->id)
                    ->when($departments->isNotEmpty(), fn ($q) => $q->orWhereIn('department_id', $departments)))
                ->pluck('user_id')
                ->map(fn ($id) => (int) $id)
                ->all());
        })();
    }

    /**
     * Whether the user reviews anyone at all (shows the Approvals page).
     */
    public function reviewsAnyone(User $reviewer): bool
    {
        return $this->managesAll() || $this->reportsOf($reviewer) !== [];
    }

    public function canReview(User $reviewer, int $userId): bool
    {
        if ($reviewer->id === $userId) {
            return $this->current->membership()?->role === CompanyRole::Owner;
        }

        return $this->managesAll() || in_array($userId, $this->reportsOf($reviewer), true);
    }

    /**
     * Whose time the user may see in reports: null means everyone.
     *
     * @return list<int>|null
     */
    public function visibleUserIds(User $viewer): ?array
    {
        if ($this->managesAll()) {
            return null;
        }

        if ($this->current->can(CompanyPermission::ViewReports)) {
            return array_values(array_unique([$viewer->id, ...$this->reportsOf($viewer)]));
        }

        return [$viewer->id];
    }

    public function canSeeTimeOf(User $viewer, int $userId): bool
    {
        $ids = $this->visibleUserIds($viewer);

        return $ids === null || in_array($userId, $ids, true);
    }
}
