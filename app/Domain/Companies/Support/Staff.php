<?php

namespace App\Domain\Companies\Support;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Membership;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The company's own people: every active member but Guests. Runs inside
 * the company.
 */
class Staff
{
    public function __construct(private CurrentCompany $current) {}

    /**
     * Whether the signed-in person is one of them.
     */
    public function includesMe(): bool
    {
        $mine = $this->current->membership();

        return $mine !== null && $mine->isActive() && $mine->role !== CompanyRole::Guest;
    }

    public function iOwn(): bool
    {
        return $this->current->membership()?->role === CompanyRole::Owner;
    }

    /**
     * By name.
     *
     * @return Collection<int, Membership>
     */
    public function members(): Collection
    {
        return Membership::query()
            ->where('company_id', $this->current->id())
            ->where('status', MemberStatus::Active)
            ->where('role', '!=', CompanyRole::Guest)
            ->with(['user', 'customRole', 'department:id,name,head_user_id'])
            ->get()
            ->sortBy(fn (Membership $m) => mb_strtolower($m->user->name))
            ->values()
            ->toBase();
    }

    /**
     * To choose from.
     *
     * @return list<array{id: int, name: string}>
     */
    public function options(): array
    {
        return array_values($this->members()->map(fn (Membership $m) => ['id' => $m->user->id, 'name' => $m->user->name])->all());
    }

    /**
     * @return Collection<int, User>
     */
    public function whoCan(CompanyPermission $permission): Collection
    {
        return $this->members()->filter(fn (Membership $m) => $m->can($permission))->map(fn (Membership $m) => $m->user)->values();
    }

    /**
     * Someone's manager and the head of their department.
     *
     * @return Collection<int, User>
     */
    public function managersOf(int $userId): Collection
    {
        $members = $this->members();
        $person = $members->firstWhere('user_id', $userId);
        $ids = array_filter([$person?->manager_id, $person?->department?->head_user_id], fn ($id) => $id !== null && $id !== $userId);

        return $members->filter(fn (Membership $m) => in_array($m->user_id, $ids, true))->map(fn (Membership $m) => $m->user)->values();
    }
}
