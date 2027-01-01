<?php

namespace App\Domain\Market\Queries;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CompanyScope;
use App\Domain\Market\Actions\ManageOffer;
use App\Domain\Market\Enums\AgreementStatus;
use App\Domain\Market\Enums\MarketSide;
use App\Domain\Market\Enums\OfferStatus;
use App\Domain\Market\Enums\ProjectState;
use App\Domain\Market\Models\MarketAgreement;
use App\Domain\Market\Models\MarketDelivery;
use App\Domain\Market\Models\MarketMessage;
use App\Domain\Market\Models\MarketOffer;
use App\Domain\Market\Models\MarketProject;
use App\Domain\Market\Models\MarketReview;
use App\Domain\Market\Support\Market;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Support\ProjectAccess;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * An offer as its two sides see it: what was said, what was agreed and
 * how the work went. The company's lists of its posted work, too.
 */
class OfferPresenter
{
    public function __construct(private MarketListings $listings, private Reputation $reputation, private ManageOffer $offers, private ProjectAccess $projects) {}

    /**
     * The company's posted work, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function companyProjects(): array
    {
        $projects = MarketProject::query()->withCount(['offers' => fn ($q) => $q->where('status', '!=', OfferStatus::Withdrawn)])
            ->with('company')->latest('id')->limit(200)->get();
        $agreements = MarketAgreement::query()->with('user')->whereIn('market_project_id', $projects->modelKeys())->orderBy('id')->get()->keyBy('market_project_id');

        return array_values($projects->map(function (MarketProject $project) use ($agreements) {
            $agreement = $agreements[$project->id] ?? null;

            return [
                ...$this->companyProject($project),
                'agreement' => $agreement && ($agreement->status !== AgreementStatus::Cancelled) ? [
                    'status' => $agreement->status->value, 'freelancer' => $agreement->user->name, 'due_on' => $agreement->due_on->toDateString(),
                ] : null,
            ];
        })->all());
    }

    /**
     * @return array<string, mixed>
     */
    public function companyProject(MarketProject $project): array
    {
        return [
            ...collect($this->listings->project($project, ['rating' => null, 'reviews' => 0, 'done' => 0]))->except('company')->all(),
            'status' => $project->status->value,
            'hidden' => $project->hidden_at !== null,
            'url' => route('freelance.projects.show', ['project' => $project->id]),
        ];
    }

    /**
     * The offers on one of the company's projects: the one picked first.
     *
     * @return list<array<string, mixed>>
     */
    public function offersOn(MarketProject $project): array
    {
        $offers = $project->offers()->with(['user', 'profile.user'])->where('status', '!=', OfferStatus::Withdrawn)
            ->orderByRaw("CASE status WHEN 'accepted' THEN 0 WHEN 'sent' THEN 1 ELSE 2 END")->latest('id')->limit(500)->get();
        $ratings = $this->reputation->freelancers($offers->pluck('user_id')->all());

        return array_values($offers->map(fn (MarketOffer $offer) => [
            ...$this->facts($offer),
            'freelancer' => $this->freelancer($offer, $ratings[$offer->user_id]),
        ])->all());
    }

    /**
     * A freelancer's own offers, over every company.
     *
     * @return list<array<string, mixed>>
     */
    public function offersOf(User $user): array
    {
        /** @var Collection<int, MarketOffer> $offers */
        $offers = MarketOffer::withoutGlobalScope(CompanyScope::class)->where('user_id', $user->id)->whereHas('company')
            ->with(['project', 'company', 'agreement'])->latest('updated_at')->limit(200)->get();

        return array_values($offers->map(fn (MarketOffer $offer) => [
            ...$this->facts($offer),
            'project' => ['title' => $offer->project->title, 'currency' => $offer->project->currency],
            'company' => $offer->company?->name,
            'agreement' => $offer->agreement?->status->value,
            // Someone else was picked.
            'lost' => $offer->status === OfferStatus::Sent && $offer->project->status === ProjectState::Awarded,
        ])->all());
    }

    /**
     * The page of one offer, for one of its sides. Runs inside the
     * company.
     *
     * @return array<string, mixed>
     */
    public function page(Company $company, MarketOffer $offer, MarketSide $side, User $viewer): array
    {
        $offer->loadMissing(['project.company', 'user', 'profile.user', 'agreement']);
        $project = $offer->project;
        $agreement = $offer->agreement;
        $mine = $side === MarketSide::Freelancer;

        return [
            'side' => $side->value,
            'offer' => [
                ...$this->facts($offer),
                'freelancer' => $this->freelancer($offer, null),
                'lost' => $offer->status === OfferStatus::Sent && $project->status === ProjectState::Awarded,
            ],
            'project' => $this->listings->project($project),
            'messages' => $offer->messages()->with('user')->orderBy('id')->get()->map(fn (MarketMessage $message) => [
                'id' => $message->id,
                'mine' => $message->side === $side,
                // A freelancer sees the company's name over its messages.
                'author' => $message->side === MarketSide::Company && $mine ? $company->name : $message->user?->name,
                'body' => $message->body,
                'file' => $this->file($message),
                'created_at' => $message->created_at?->toIso8601String(),
            ])->all(),
            'agreement' => $agreement ? $this->agreement($company, $agreement, $side) : null,
            'can' => [
                'talk' => $this->offers->canTalk($offer),
                'edit_offer' => $mine && $offer->status === OfferStatus::Sent && $project->takesOffers(),
                'propose' => ! $mine && ($agreement?->status === AgreementStatus::Proposed
                    || ($offer->status === OfferStatus::Sent && $project->status !== ProjectState::Awarded)),
            ],
            // Where the work can happen, for the company's side.
            'work_projects' => $mine ? [] : $this->workProjects($viewer),
            'max_file_mb' => Market::MAX_FILE_MB,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function agreement(Company $company, MarketAgreement $agreement, MarketSide $side): array
    {
        $agreement->loadMissing(['project', 'expense']);
        $reviews = $agreement->reviews()->get();
        $ends = $agreement->completed_at?->addDays(Market::REVIEW_DAYS);
        $wrote = $reviews->contains(fn (MarketReview $review) => $review->side === $side);
        $works = $agreement->status->isRunning() && $agreement->project;

        return [
            ...$agreement->only(['id', 'amount', 'currency', 'deliverables', 'revision', 'cancel_reason']),
            'status' => $agreement->status->value,
            'due_on' => $agreement->due_on->toDateString(),
            'started_at' => $agreement->started_at?->toIso8601String(),
            'completed_at' => $agreement->completed_at?->toIso8601String(),
            'cancelled_side' => $agreement->cancelled_side?->value,
            'paid_at' => $agreement->paid_at?->toIso8601String(),
            'received_at' => $agreement->received_at?->toIso8601String(),
            'has_expense' => $side === MarketSide::Company && $agreement->expense !== null,
            'project' => $agreement->project ? [
                'id' => $agreement->project->id, 'name' => $agreement->project->name,
                // The freelancer's way in closes with the agreement.
                'url' => $side === MarketSide::Company || $works ? route('projects.show', ['company' => $company->slug, 'project' => $agreement->project->key]) : null,
            ] : null,
            'deliveries' => $agreement->deliveries()->latest('id')->get()->map(fn (MarketDelivery $delivery) => [
                ...$delivery->only(['id', 'note', 'response', 'response_note']),
                'file' => $this->file($delivery),
                'created_at' => $delivery->created_at?->toIso8601String(),
            ])->all(),
            'reviews' => array_values($reviews->filter(fn (MarketReview $review) => $review->side === $side || $review->shown_at->isPast())
                ->map(fn (MarketReview $review) => ['mine' => $review->side === $side, 'rating' => $review->rating, 'body' => $review->body, 'shown' => $review->shown_at->isPast()])->all()),
            'can_review' => $ends !== null && $ends->isFuture() && ! $wrote,
            'review_until' => $ends?->toDateString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function facts(MarketOffer $offer): array
    {
        return [
            ...$offer->only(['id', 'amount', 'days', 'message']),
            'status' => $offer->status->value,
            'created_at' => $offer->created_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array{rating: float|null, reviews: int, done: int}|null  $reputation
     * @return array<string, mixed>
     */
    private function freelancer(MarketOffer $offer, ?array $reputation): array
    {
        $profile = $offer->profile;

        return [
            'name' => $offer->user->name,
            'avatar_url' => $offer->user->avatar_url,
            'headline' => $profile?->headline,
            'verified' => $profile?->verify_status === 'approved',
            // Null once they took their page down.
            'slug' => $profile && $profile->published && $profile->hidden_at === null ? $profile->slug : null,
            ...($reputation ?? $this->reputation->freelancers([$offer->user_id])[$offer->user_id]),
        ];
    }

    /**
     * @return array{name: string, size: int}|null
     */
    private function file(MarketMessage|MarketDelivery $of): ?array
    {
        return $of->file_path ? ['name' => (string) $of->file_name, 'size' => (int) $of->file_size] : null;
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function workProjects(User $viewer): array
    {
        $projects = $this->projects->visibleProjects($viewer)->whereNull('archived_at')->orderBy('name')->limit(200)->get(['id', 'name', 'company_id', 'archived_at']);
        $this->projects->loadRoles($viewer, $projects);

        return array_values($projects->filter(fn (Project $project) => $this->projects->canManage($viewer, $project))
            ->map(fn (Project $project) => ['id' => $project->id, 'name' => $project->name])->all());
    }
}
