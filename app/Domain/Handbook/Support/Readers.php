<?php

namespace App\Domain\Handbook\Support;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Models\Department;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Companies\Support\Staff;
use App\Domain\Handbook\Enums\PageKind;
use App\Domain\Handbook\Models\CompanyPage;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who a page is for and who read it. Runs inside the company.
 *
 * - Everyone but Guests reads what's published, or what's published for
 *   their department (its head too).
 * - handbook.manage writes them, and sees drafts and who read what.
 */
class Readers
{
    public function __construct(private CurrentCompany $current, private Staff $staff) {}

    public function writes(): bool
    {
        return $this->current->can(CompanyPermission::ManageHandbook);
    }

    /**
     * What this person may open.
     *
     * @return Builder<CompanyPage>
     */
    public function visibleTo(User $user): Builder
    {
        $query = CompanyPage::query();

        return $this->writes() ? $query : $this->meantFor($query, $user);
    }

    /**
     * Published, for this person, and not read yet: announcements they
     * haven't opened, and anything they haven't said they read.
     */
    public function unread(User $user): int
    {
        if (! $this->staff->includesMe()) {
            return 0;
        }

        return $this->meantFor(CompanyPage::query(), $user)
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('confirm', false)->where('kind', PageKind::Announcement)->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $user->id)))
                ->orWhere(fn ($q) => $q->where('confirm', true)->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $user->id)->whereNotNull('confirmed_at'))))
            // What someone published they've read.
            ->where(fn ($q) => $q->whereNull('created_by')->orWhere('created_by', '!=', $user->id))
            ->count();
    }

    /**
     * Whose reading counts: everyone it's for but its author.
     *
     * @return Collection<int, Membership>
     */
    public function audience(CompanyPage $page): Collection
    {
        $head = $page->department?->head_user_id;

        return $this->staff->members()
            ->reject(fn (Membership $m) => $m->user_id === $page->created_by)
            ->filter(fn (Membership $m) => ! $page->one_department || ($page->department_id !== null && ($m->department_id === $page->department_id || $m->user_id === $head)))
            ->values();
    }

    /**
     * @param  Builder<CompanyPage>  $query
     * @return Builder<CompanyPage>
     */
    private function meantFor(Builder $query, User $user): Builder
    {
        $departments = Department::query()->where('head_user_id', $user->id)->pluck('id')->push($this->current->membership()?->department_id)->filter()->all();

        return $query->whereNotNull('published_at')
            ->where(fn ($q) => $q->where('one_department', false)->orWhereIn('department_id', $departments));
    }
}
