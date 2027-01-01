<?php

namespace App\Domain\Requests\Queries;

use App\Domain\Requests\Enums\RequestStage;
use App\Domain\Requests\Enums\RequestStatus;
use App\Domain\Requests\Models\RequestType;
use App\Domain\Requests\Models\StaffRequest;
use App\Domain\Requests\Support\RequestAccess;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Requests and their kinds, for the web app and the API.
 */
class RequestPresenter
{
    public function __construct(private RequestAccess $access) {}

    /**
     * @param  'mine'|'review'|'all'  $view
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function list(User $user, string $view, ?RequestStatus $status = null): LengthAwarePaginator
    {
        $query = match ($view) {
            'mine' => StaffRequest::query()->where('user_id', $user->id),
            'review' => $this->access->waitingFor($user),
            'all' => StaffRequest::query(),
        };
        $page = $query->when($status, fn ($q) => $q->where('status', $status))->with(['user', 'approver'])
            ->orderByDesc('id')->paginate(25)->withQueryString();

        /** @var LengthAwarePaginator<int, array<string, mixed>> $rows */
        $rows = $page->through(fn (StaffRequest $request) => $this->request($user, $request));

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    public function request(User $viewer, StaffRequest $request): array
    {
        $pending = $request->status === RequestStatus::Pending;

        return [
            'id' => $request->id,
            'name' => $request->name,
            'person' => $request->user->only(['id', 'name', 'avatar_url']),
            'answers' => $request->answers,
            'note' => $request->note,
            'status' => $request->status->value,
            // Who it waits for: their manager, one person, or (null)
            // whoever runs requests.
            'waits_for' => $pending ? ['manager' => $request->stage === RequestStage::Manager, 'name' => $request->stage === RequestStage::Person ? $request->approver?->name : null] : null,
            'decisions' => array_map(fn (array $d) => ['name' => $d['name'], 'approved' => $d['approved'], 'note' => $d['note'], 'at' => $d['at']], $request->decisions),
            'created_at' => $request->created_at?->toIso8601String(),
            'can' => ['decide' => $this->access->canDecide($viewer, $request), 'cancel' => $pending && $request->user_id === $viewer->id],
        ];
    }

    /**
     * What can be asked for; all of them for whoever sets them up.
     *
     * @return list<array<string, mixed>>
     */
    public function types(): array
    {
        $runs = $this->access->runs();

        return array_values(RequestType::query()->when(! $runs, fn ($q) => $q->where('open', true))->with('approver')->orderBy('name')->get()
            ->map(fn (RequestType $type) => $this->type($type))->all());
    }

    /**
     * @return array<string, mixed>
     */
    public function type(RequestType $type): array
    {
        return [
            ...$type->only(['id', 'name', 'description', 'questions', 'open']),
            'approval' => $type->approval->value,
            'approver' => $type->approver?->only(['id', 'name']),
        ];
    }
}
