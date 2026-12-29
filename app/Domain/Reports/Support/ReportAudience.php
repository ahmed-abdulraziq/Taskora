<?php

namespace App\Domain\Reports\Support;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Department;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\TimeTracking\Support\Approvers;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Who sees what on the Reports page (T-511).
 *
 * - Owners and Admins (timesheets.manage) see the whole company, and can
 *   narrow it to one department.
 * - Managers (reports.view) see their departments: the ones they head,
 *   with the departments under them, and the one they belong to. Their
 *   people are the members of those departments, the people who report
 *   to them and themselves; their projects are the ones those people are
 *   members of.
 * - Nobody else opens the page.
 */
class ReportAudience
{
    public function __construct(private CurrentCompany $current, private Approvers $approvers) {}

    public function canView(): bool
    {
        return $this->current->can(CompanyPermission::ViewReports);
    }

    public function seesCompany(): bool
    {
        return $this->current->can(CompanyPermission::ManageTimesheets);
    }

    public function for(User $viewer, ?int $departmentId = null): ReportScope
    {
        $departments = Department::query()->get(['id', 'parent_id', 'head_user_id']);
        $children = [];

        foreach ($departments as $department) {
            if ($department->parent_id !== null) {
                $children[(int) $department->parent_id][] = (int) $department->id;
            }
        }

        if ($this->seesCompany()) {
            $all = array_values($departments->pluck('id')->map(fn ($id) => (int) $id)->all());

            if ($departmentId === null || ! in_array($departmentId, $all, true)) {
                return new ReportScope(true, null, $all, null);
            }

            $picked = $this->withDescendants([$departmentId], $children);
            $people = $this->membersOf($picked);

            return new ReportScope(true, $people, $picked, $this->projectsOf($people), $departmentId);
        }

        $headed = array_values($departments->where('head_user_id', $viewer->id)->pluck('id')->map(fn ($id) => (int) $id)->all());
        $own = $this->current->membership()?->department_id;
        $mine = $this->withDescendants($headed, $children);

        if ($own !== null && ! in_array((int) $own, $mine, true)) {
            $mine[] = (int) $own;
        }

        sort($mine);

        if ($departmentId !== null && in_array($departmentId, $mine, true)) {
            $picked = array_values(array_intersect($this->withDescendants([$departmentId], $children), $mine));
            $people = $this->membersOf($picked);

            return new ReportScope(false, $people, $picked, $this->projectsOf($people), $departmentId);
        }

        $people = array_values(array_unique([
            $viewer->id,
            ...$this->membersOf($mine),
            ...$this->approvers->reportsOf($viewer),
        ]));
        sort($people);

        return new ReportScope(false, $people, $mine, $this->projectsOf($people));
    }

    /**
     * The departments, with every department under them.
     *
     * @param  list<int>  $ids
     * @param  array<int, list<int>>  $children  Each department's sub-departments.
     * @return list<int>
     */
    private function withDescendants(array $ids, array $children): array
    {
        $out = [];
        $queue = $ids;

        while ($queue !== []) {
            $id = array_shift($queue);

            if (isset($out[$id])) {
                continue;
            }

            $out[$id] = true;

            foreach ($children[$id] ?? [] as $child) {
                $queue[] = $child;
            }
        }

        $list = array_keys($out);
        sort($list);

        return $list;
    }

    /**
     * Active members (not guests) of the departments.
     *
     * @param  list<int>  $departmentIds
     * @return list<int>
     */
    private function membersOf(array $departmentIds): array
    {
        if ($departmentIds === []) {
            return [];
        }

        return array_values(Membership::query()
            ->where('company_id', $this->current->id())
            ->where('status', MemberStatus::Active)
            ->where('role', '!=', CompanyRole::Guest)
            ->whereIn('department_id', $departmentIds)
            ->orderBy('user_id')
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all());
    }

    /**
     * Projects any of these people are members of.
     *
     * @param  list<int>  $userIds
     * @return list<int>
     */
    private function projectsOf(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return array_values(DB::table('project_user')
            ->join('projects', 'projects.id', '=', 'project_user.project_id')
            ->where('projects.company_id', $this->current->id())
            ->whereIn('project_user.user_id', $userIds)
            ->distinct()
            ->orderBy('project_user.project_id')
            ->pluck('project_user.project_id')
            ->map(fn ($id) => (int) $id)
            ->all());
    }
}
