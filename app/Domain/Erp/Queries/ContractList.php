<?php

namespace App\Domain\Erp\Queries;

use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Actions\ManageContract;
use App\Domain\Erp\Actions\ManageSettlement;
use App\Domain\Erp\Actions\RemindContracts;
use App\Domain\Erp\Models\Contract;
use App\Domain\Erp\Models\EmployeeFile;
use App\Domain\Erp\Models\Settlement;
use App\Domain\Erp\Support\PayrollAccess;
use App\Domain\Erp\Support\People;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Everyone who has a contract or should: the company's people, and anyone
 * deactivated or gone who had one.
 */
class ContractList
{
    public function __construct(
        private CurrentCompany $current,
        private People $people,
        private PayrollAccess $access,
        private PayrollPresenter $present,
        private PeoplePresenter $person,
        private CompanyCalendar $calendar,
        private ManageContract $manage,
        private ManageSettlement $settlements,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function all(User $viewer): array
    {
        $contracts = Contract::query()->whereNotNull('user_id')->with('user:id,name,avatar_url')->orderBy('starts_on')->get()->groupBy('user_id');
        $files = EmployeeFile::query()->get()->keyBy('user_id');
        $rows = [];

        foreach ($this->people($contracts) as $who) {
            $own = $contracts->get($who['person']['id']) ?? new Collection;
            $current = $this->currentOf($own);
            $rows[] = [
                'person' => $who['person'],
                'active' => $who['active'],
                'job_title' => $current->job_title ?? $who['job_title'],
                'contract' => $current ? $this->present->contract($current) : null,
                'alerts' => $this->alerts($own, $current, $files->get($who['person']['id']), $who['active']),
                'can_change' => $this->access->canChange($viewer, $who['person']['id']),
            ];
        }

        return $rows;
    }

    /**
     * One person's contracts, latest first, with their file.
     *
     * @return array<string, mixed>
     */
    public function person(User $viewer, int $userId): array
    {
        $contracts = Contract::query()->where('user_id', $userId)->with('user:id,name,avatar_url')->orderByDesc('starts_on')->get();
        $who = collect($this->people($contracts->groupBy('user_id')))->first(fn (array $who) => $who['person']['id'] === $userId) ?? abort(404);
        $file = EmployeeFile::query()->where('user_id', $userId)->first();
        $approved = $this->manage->approvedTo($userId);
        $settled = Settlement::query()->whereIn('contract_id', $contracts->modelKeys())->get(['id', 'company_id', 'contract_id', 'status', 'total'])->keyBy('contract_id');
        $last = $contracts->first();

        return [
            ...$who,
            'contracts' => $contracts->map(fn (Contract $c) => [
                ...$this->present->contract($c),
                'used' => $approved !== null && $c->starts_on->lessThanOrEqualTo($approved),
                'settlement' => ($one = $settled->get($c->id)) ? ['id' => $one->id, 'status' => $one->status->value, 'total' => $one->total] : null,
            ])->all(),
            // They left on the last one, and nothing was settled yet.
            'settle' => $last?->ends_on && ! $settled->has($last->id) ? ['contract_id' => $last->id, ...$this->settlements->suggest($last)] : null,
            'file' => $this->present->employeeFile($file),
            'alerts' => $this->alerts($contracts, $this->currentOf($contracts->sortBy('starts_on')), $file, $who['active']),
            // A new contract can only begin after it.
            'approved_to' => $approved?->toDateString(),
            'can_change' => $this->access->canChange($viewer, $userId),
        ];
    }

    /**
     * Someone's own contracts, as they may see them.
     *
     * @return list<array<string, mixed>>
     */
    public function mine(User $user): array
    {
        return array_values(Contract::query()->where('user_id', $user->id)->orderByDesc('starts_on')->get()
            ->map(fn (Contract $c) => $this->present->contract($c))->all());
    }

    /**
     * The one running today, else the next one, else the last.
     *
     * @param  Collection<int, Contract>  $contracts  oldest first
     */
    private function currentOf(Collection $contracts): ?Contract
    {
        $today = $this->calendar->today()->toDateString();

        return $contracts->first(fn (Contract $c) => $c->covers($today))
            ?? $contracts->first(fn (Contract $c) => $c->starts_on->toDateString() > $today)
            ?? $contracts->last();
    }

    /**
     * What needs someone: no contract, one that runs out, an ID that did,
     * nowhere to send the salary, or a contract of someone deactivated.
     *
     * @param  Collection<int, Contract>  $contracts
     * @return list<array{kind: string, date: string|null}>
     */
    private function alerts(Collection $contracts, ?Contract $current, ?EmployeeFile $file, bool $active): array
    {
        $today = $this->calendar->today();
        $day = $today->toDateString();
        $alerts = [];
        $running = $current !== null && $this->present->state($current) !== 'finished';

        if (! $running && ! $active) {
            // Gone, and nothing left to pay them.
            return [];
        }

        if (! $running) {
            $alerts[] = ['kind' => $current ? 'finished' : 'none', 'date' => $current?->ends_on?->toDateString()];
        } elseif (! $active) {
            $alerts[] = ['kind' => 'inactive', 'date' => null];
        } else {
            $next = $contracts->contains(fn (Contract $c) => $c->starts_on->greaterThan($current->starts_on));

            if ($current->ends_on && ! $current->ended_at && ! $next && $current->ends_on->toDateString() <= $today->addDays(RemindContracts::DAYS)->toDateString()) {
                $alerts[] = ['kind' => 'ending', 'date' => $current->ends_on->toDateString()];
            }

            $trial = $current->probation_ends_on?->toDateString();

            if ($trial && $trial >= $day && $trial <= $today->addDays(RemindContracts::PROBATION_DAYS)->toDateString()) {
                $alerts[] = ['kind' => 'probation', 'date' => $trial];
            }

            if (! $file?->iban) {
                $alerts[] = ['kind' => 'no_iban', 'date' => null];
            }
        }

        $expires = $file?->id_expires_on?->toDateString();

        if ($active && $expires && $expires <= $today->addDays(RemindContracts::DAYS)->toDateString()) {
            $alerts[] = ['kind' => $expires < $day ? 'id_expired' : 'id_ending', 'date' => $expires];
        }

        return $alerts;
    }

    /**
     * The company's people, and whoever else had a contract: deactivated,
     * or removed from the company.
     *
     * @param  Collection<int|string, covariant Collection<int, Contract>>  $contracts  by user id
     * @return list<array{person: array<string, mixed>, active: bool, job_title: string|null, joined_on: string|null}>
     */
    private function people(Collection $contracts): array
    {
        $found = $this->people->employees()->keyBy('user_id');
        $gone = Membership::query()->where('company_id', $this->current->id())->where('status', '!=', MemberStatus::Active)
            ->whereIn('user_id', $contracts->keys())->with(['user:id,name,avatar_url', 'department:id,name'])->get();
        $people = [];

        foreach ([...$found, ...$gone] as $member) {
            $people[$member->user_id] = [
                'person' => $this->person->person($member),
                'active' => $member->status === MemberStatus::Active,
                'job_title' => $member->job_title,
                'joined_on' => $member->joined_at?->copy()->setTimezone($this->calendar->timezone())->toDateString(),
            ];
        }

        foreach ($contracts as $id => $own) {
            $user = $own[0]->user ?? null;

            if ($user) {
                $people[$id] ??= [
                    'person' => [...$user->only(['id', 'name', 'avatar_url']), 'department' => null], 'active' => false, 'job_title' => null, 'joined_on' => null,
                ];
            }
        }

        return array_values(collect($people)->sortBy(fn (array $who) => mb_strtolower($who['person']['name']))->all());
    }
}
