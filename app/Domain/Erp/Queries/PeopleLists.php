<?php

namespace App\Domain\Erp\Queries;

use App\Domain\Erp\Enums\AdvanceStatus;
use App\Domain\Erp\Enums\LeaveStatus;
use App\Domain\Erp\Models\Advance;
use App\Domain\Erp\Models\AttendanceDevice;
use App\Domain\Erp\Models\HomeRequest;
use App\Domain\Erp\Models\LeaveRequest;
use App\Domain\Erp\Support\Money;
use App\Domain\Erp\Support\People;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Leave requests, days from home and advances, each as "mine", "waiting for me" and
 * "everyone I look after".
 */
class PeopleLists
{
    public function __construct(private People $people, private PeoplePresenter $present, private LeaveBalances $balances) {}

    /**
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function leave(User $user, string $view, ?string $status = null): LengthAwarePaginator
    {
        $requests = $this->leaveQuery($user, $view)
            ->when($status, fn ($q) => $q->where('status', $status))
            ->with(['user', 'type', 'reviewer:id,name'])
            ->orderByDesc('starts_on')->orderByDesc('id')
            ->paginate(30)->withQueryString();
        $left = $view === 'review' ? $this->leftAfter($requests->getCollection()) : [];
        /** @var LengthAwarePaginator<int, array<string, mixed>> $rows */
        $rows = $requests->through(fn (LeaveRequest $request) => [
            ...$this->present->leave($request, $user),
            ...(array_key_exists($request->id, $left) ? ['left' => $left[$request->id]] : []),
        ]);

        return $rows;
    }

    /**
     * What each one's balance would have left after it, to decide with.
     *
     * @param  Collection<int, LeaveRequest>  $requests
     * @return array<int, float|null> by request id
     */
    private function leftAfter(Collection $requests): array
    {
        $left = [];

        foreach ($requests->groupBy(fn (LeaveRequest $r) => $r->starts_on->year) as $year => $inYear) {
            $balances = $this->balances->for(array_values($inYear->pluck('user_id')->unique()->all()), (int) $year);

            foreach ($inYear as $request) {
                $left[$request->id] = $balances[$request->user_id][$request->leave_type_id]['left'];
            }
        }

        return $left;
    }

    public function leaveWaiting(User $user): int
    {
        return $this->people->reviews($user) ? $this->leaveQuery($user, 'review')->count() : 0;
    }

    /**
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function home(User $user, string $view): LengthAwarePaginator
    {
        /** @var LengthAwarePaginator<int, array<string, mixed>> $rows */
        $rows = $this->scoped(HomeRequest::query(), $user, $view)
            ->with(['user', 'reviewer:id,name'])
            ->orderByDesc('starts_on')->orderByDesc('id')
            ->paginate(30)->withQueryString()
            ->through(fn (HomeRequest $request) => $this->present->home($request, $user));

        return $rows;
    }

    public function homeWaiting(User $user): int
    {
        return $this->people->reviews($user) ? $this->scoped(HomeRequest::query(), $user, 'review')->count() : 0;
    }

    public function devicesWaiting(): int
    {
        return $this->people->runs() ? AttendanceDevice::query()->whereNull('approved_at')->count() : 0;
    }

    /**
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function advances(User $user, string $view, ?string $status = null): LengthAwarePaginator
    {
        /** @var LengthAwarePaginator<int, array<string, mixed>> $rows */
        $rows = $this->advanceQuery($user, $view)
            ->when($status, fn ($q) => $q->where('status', $status))
            ->with(['user', 'reviewer:id,name', 'repayments'])
            ->orderByDesc('id')
            ->paginate(30)->withQueryString()
            ->through(fn (Advance $advance) => $this->present->advance($advance, $user));

        return $rows;
    }

    public function advancesWaiting(User $user): int
    {
        return $this->people->runs() ? $this->advanceQuery($user, 'review')->count() : 0;
    }

    /**
     * What is still out: the user's own, or the whole company's.
     *
     * @return numeric-string
     */
    public function outstanding(?User $user): string
    {
        $rows = Advance::query()->where('status', AdvanceStatus::Paid->value)
            ->when($user, fn ($q) => $q->where('user_id', $user?->id))
            ->get(['id', 'company_id', 'amount', 'repaid_total']);

        return Money::sum($rows->map(fn (Advance $a) => Money::minus($a->amount, $a->repaid_total)));
    }

    /**
     * @return Builder<LeaveRequest>
     */
    private function leaveQuery(User $user, string $view): Builder
    {
        return $this->scoped(LeaveRequest::query(), $user, $view);
    }

    /**
     * Requests a manager decides on: the user's own, those that wait for
     * them, or everyone's they look after.
     *
     * @template TRequest of LeaveRequest|HomeRequest
     *
     * @param  Builder<TRequest>  $query
     * @return Builder<TRequest>
     */
    private function scoped(Builder $query, User $user, string $view): Builder
    {
        $ids = $view === 'mine' ? [] : $this->people->reviewedIds($user);

        return match ($view) {
            'all' => $query->when($ids !== null, fn ($q) => $q->whereIn('user_id', [$user->id, ...$ids])),
            'review' => $query->where('status', LeaveStatus::Submitted->value)
                ->when($ids !== null, fn ($q) => $q->whereIn('user_id', $ids))
                ->when(! $this->people->canReview($user, $user->id), fn ($q) => $q->where('user_id', '!=', $user->id)),
            default => $query->where('user_id', $user->id),
        };
    }

    /**
     * @return Builder<Advance>
     */
    private function advanceQuery(User $user, string $view): Builder
    {
        $query = Advance::query();

        // Only whoever runs advances sees anyone else's.
        return match ($this->people->runs() ? $view : 'mine') {
            'all' => $query,
            // Waiting for an answer, or for the money.
            'review' => $query->whereIn('status', [AdvanceStatus::Submitted->value, AdvanceStatus::Approved->value])
                ->when(! $this->people->canRunAdvance($user, $user->id), fn ($q) => $q->where(fn ($q) => $q->where('user_id', '!=', $user->id)->orWhereNull('user_id'))),
            default => $query->where('user_id', $user->id),
        };
    }
}
