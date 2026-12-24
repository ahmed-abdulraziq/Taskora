<?php

namespace App\Domain\Erp\Queries;

use App\Domain\Erp\Enums\LeadStage;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Models\Lead;
use App\Domain\Erp\Models\LeadNote;
use App\Domain\Erp\Support\Money;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Possible clients, as the board and the API show them.
 */
class LeadList
{
    /** The most the board draws; past it, a search or a person narrows it. */
    public const BOARD = 300;

    /** How long won and lost ones stay on the board. */
    private const CLOSED_DAYS = 30;

    public function __construct(private ErpPresenter $present, private CompanyCalendar $calendar) {}

    /**
     * Open ones and the recently closed; a search also finds older ones.
     *
     * @param  array{q?: string|null, owner_id?: int|string|null}  $filters
     * @return array{leads: list<array<string, mixed>>, hidden: int}
     */
    public function board(array $filters): array
    {
        $query = $this->filtered($filters);

        if (blank($filters['q'] ?? null)) {
            $query->where(fn ($q) => $q->whereNull('closed_at')->orWhere('closed_at', '>=', now()->subDays(self::CLOSED_DAYS)));
        }

        $total = (clone $query)->count();
        $leads = $query->limit(self::BOARD)->get();

        return [
            'leads' => array_values($leads->map(fn (Lead $lead) => $this->lead($lead))->all()),
            'hidden' => $total - $leads->count(),
        ];
    }

    /**
     * @param  array{q?: string|null, owner_id?: int|string|null, stage?: string|null}  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function page(array $filters): LengthAwarePaginator
    {
        return $this->filtered($filters)->paginate(50)->withQueryString()->through(fn (Lead $lead) => $this->lead($lead));
    }

    /**
     * What's open, who waits for a word today, and this month's wins.
     *
     * @return array<string, int|string>
     */
    public function summary(): array
    {
        $open = fn () => Lead::query()->whereIn('stage', LeadStage::open());
        $won = fn () => Lead::query()->where('stage', LeadStage::Won->value)->where('closed_at', '>=', $this->calendar->today()->startOfMonth()->utc());

        return [
            'open_count' => $open()->count(),
            'open_value' => Money::round($open()->sum('value')),
            'due_count' => $open()->where('next_on', '<', $this->tomorrow())->count(),
            'won_count' => $won()->count(),
            'won_value' => Money::round($won()->sum('value')),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function lead(Lead $lead): array
    {
        return [
            'id' => $lead->id,
            'name' => $lead->name,
            'contact_name' => $lead->contact_name,
            'email' => $lead->email,
            'phone' => $lead->phone,
            'source' => $lead->source?->value,
            'stage' => $lead->stage->value,
            'value' => $lead->value,
            'owner' => $lead->owner?->only(['id', 'name', 'avatar_url']),
            'next_step' => $lead->next_step,
            'next_on' => $lead->next_on?->toDateString(),
            // Today, or already late.
            'due' => $lead->stage->isOpen() && $lead->next_on !== null && $lead->next_on->toDateString() < $this->tomorrow(),
            'note' => $lead->note,
            'lost_reason' => $lead->lost_reason,
            'closed_at' => $lead->closed_at?->toIso8601String(),
            'created_at' => $lead->created_at?->toIso8601String(),
        ];
    }

    /**
     * With its history and its quotes, the latest first.
     *
     * @return array<string, mixed>
     */
    public function details(Lead $lead): array
    {
        $lead->load(['owner:id,name,avatar_url', 'client:id,company_id,name']);

        return [
            ...$this->lead($lead),
            'client' => $lead->client?->only(['id', 'name']),
            'quotes' => $lead->quotes()->with(['client:id,company_id,name', 'project:id,company_id,key,name'])->latest('id')->get()
                ->map(fn (ErpDocument $quote) => $this->present->document($quote))->all(),
            'notes' => $lead->notes()->with('user:id,name')->latest('id')->get()->map(fn (LeadNote $note) => $this->note($note))->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function note(LeadNote $note): array
    {
        return [
            'id' => $note->id,
            'stage' => $note->stage?->value,
            'body' => $note->body,
            'by' => $note->user?->only(['id', 'name']),
            'created_at' => $note->created_at?->toIso8601String(),
        ];
    }

    /**
     * Those to get back to first come first; closed ones by when.
     *
     * @param  array{q?: string|null, owner_id?: int|string|null, stage?: string|null}  $filters
     * @return Builder<Lead>
     */
    private function filtered(array $filters): Builder
    {
        $words = array_slice(array_filter(explode(' ', (string) ($filters['q'] ?? ''))), 0, 6);

        return Lead::query()
            ->with('owner:id,name,avatar_url')
            ->when($filters['owner_id'] ?? null, fn ($q, $id) => $q->where('owner_id', $id))
            ->when($filters['stage'] ?? null, fn ($q, $stage) => $q->where('stage', $stage))
            ->when($words !== [], function ($q) use ($words) {
                foreach ($words as $word) {
                    $q->whereAny(['name', 'contact_name', 'email', 'phone'], 'like', '%'.addcslashes($word, '%_\\').'%');
                }
            })
            ->orderByRaw('closed_at IS NOT NULL')
            ->orderByDesc('closed_at')
            ->orderByRaw('next_on IS NULL')
            ->orderBy('next_on')
            ->orderByDesc('id');
    }

    private function tomorrow(): string
    {
        return $this->calendar->today()->addDay()->toDateString();
    }
}
