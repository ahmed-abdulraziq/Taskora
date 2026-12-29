<?php

namespace App\Domain\Erp\Support;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\TimeTracking\Support\Approvers;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Who sees and decides what in the ERP's people part.
 *
 * - Everyone but Guests has their own leave, attendance and advances.
 * - A manager reviews the leave and attendance of the people who report
 *   to them. They don't see advances, which are about someone's money.
 * - erp.people runs all three for the whole company.
 * - Nobody decides on their own, except an Owner.
 */
class People
{
    public function __construct(private CurrentCompany $current, private Approvers $approvers) {}

    public function runs(): bool
    {
        return $this->current->can(CompanyPermission::ErpPeople);
    }

    /**
     * Whether the user looks after anyone's leave and attendance.
     */
    public function reviews(User $user): bool
    {
        return $this->runs() || $this->approvers->reportsOf($user) !== [];
    }

    public function canReview(User $user, ?int $personId): bool
    {
        if ($personId === $user->id) {
            return $this->isOwner();
        }

        return $this->runs() || ($personId !== null && in_array($personId, $this->approvers->reportsOf($user), true));
    }

    public function canRunAdvance(User $user, ?int $personId): bool
    {
        return $personId === $user->id ? $this->isOwner() : $this->runs();
    }

    /**
     * Whose leave and attendance the user looks after: null for everyone.
     *
     * @return list<int>|null
     */
    public function reviewedIds(User $user): ?array
    {
        return $this->runs() ? null : $this->approvers->reportsOf($user);
    }

    /**
     * The people the user looks after, by name. Guests aren't employees.
     *
     * @return Collection<int, Membership>
     */
    public function team(User $user): Collection
    {
        $ids = $this->reviewedIds($user);

        return $this->employees()->when($ids !== null, fn ($people) => $people->whereIn('user_id', $ids))->values();
    }

    /**
     * @return Collection<int, Membership>
     */
    public function employees(): Collection
    {
        return Membership::query()
            ->where('company_id', $this->current->id())
            ->where('status', MemberStatus::Active)
            ->where('role', '!=', CompanyRole::Guest)
            ->with(['user:id,name,avatar_url', 'department:id,name'])
            ->get()
            ->sortBy(fn (Membership $m) => mb_strtolower($m->user->name))
            ->values();
    }

    /**
     * @throws ValidationException when it's nobody the user looks after
     */
    public function employee(User $user, int $personId, string $field = 'user_id'): Membership
    {
        return $this->team($user)->firstWhere('user_id', $personId)
            ?? throw ValidationException::withMessages([$field => __('erp.errors.unknown_target')]);
    }

    /**
     * Keeps two changes to one person's records from passing each other.
     * Call it inside a transaction.
     */
    public function lock(int $companyId, int $personId): void
    {
        Membership::query()->where('company_id', $companyId)->where('user_id', $personId)->lockForUpdate()->first(['id']);
    }

    /**
     * Who hears about someone's request: their manager and the head of
     * their department, else (or for money) whoever runs the people part.
     *
     * @return Collection<int, User>
     */
    public function reviewersOf(int $personId, bool $money = false): Collection
    {
        $members = Membership::query()
            ->where('company_id', $this->current->id())
            ->where('status', MemberStatus::Active)
            ->with(['user', 'customRole', 'department:id,head_user_id'])
            ->get();
        $person = $members->firstWhere('user_id', $personId);
        $closest = $money ? [] : array_filter([$person?->manager_id, $person?->department?->head_user_id], fn ($id) => $id !== null && $id !== $personId);
        $found = $members->filter(fn (Membership $m) => in_array($m->user_id, $closest, true));

        if ($found->isEmpty()) {
            $found = $members->filter(fn (Membership $m) => $m->user_id !== $personId && $m->can(CompanyPermission::ErpPeople));
        }

        return new Collection($found->map(fn (Membership $m) => $m->user)->values()->all());
    }

    private function isOwner(): bool
    {
        return $this->current->membership()?->role === CompanyRole::Owner;
    }
}
