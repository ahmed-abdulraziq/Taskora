<?php

namespace App\Http\Controllers\Market;

use App\Domain\Companies\Support\CompanyScope;
use App\Domain\Market\Actions\ModerateMarket;
use App\Domain\Market\Enums\ReportReason;
use App\Domain\Market\Enums\ReportSubject;
use App\Domain\Market\Models\FreelancerProfile;
use App\Domain\Market\Models\MarketOffer;
use App\Domain\Market\Models\MarketProject;
use App\Domain\Market\Queries\MarketListings;
use App\Domain\Market\Queries\Reputation;
use App\Domain\Market\Support\Market;
use App\Http\Controllers\Controller;
use App\Http\Requests\Market\MarketRules;
use App\Support\PageMeta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The marketplace for anyone, search engines included: projects open for
 * offers, and the people who offer their work.
 */
class FreelanceController extends Controller
{
    public function __construct(private MarketListings $listings) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate(MarketRules::filter());

        return Inertia::render('freelance/index', [
            'projects' => $this->listings->projects($filters),
            'filters' => ['q' => $filters['q'] ?? '', 'specialty' => $filters['specialty'] ?? ''],
        ])->withViewData(['meta' => PageMeta::of('/freelance', __('site.freelance.title'), __('site.freelance.description'))]);
    }

    public function project(Request $request, int $project, Market $market): Response
    {
        $found = MarketProject::withoutGlobalScope(CompanyScope::class)->listed()->with('company')
            ->withCount(['offers' => fn ($q) => $q->withoutGlobalScope(CompanyScope::class)])->findOrFail($project);
        $user = $request->user();
        $offer = $user ? MarketOffer::withoutGlobalScope(CompanyScope::class)->where('market_project_id', $found->id)->firstWhere('user_id', $user->id) : null;
        $profile = $user ? FreelancerProfile::query()->firstWhere('user_id', $user->id) : null;

        return Inertia::render('freelance/project', [
            'project' => $this->listings->project($found),
            'mine' => $offer ? [...$offer->only(['id', 'amount', 'days', 'message']), 'status' => $offer->status->value] : null,
            'blocked' => $market->whyNot($user, $found, $profile, $offer),
        ])->withViewData(['meta' => PageMeta::of('/freelance/projects/'.$found->id, $found->title.' · Taskora', $found->description, index: $found->takesOffers())]);
    }

    public function people(Request $request): Response
    {
        $filters = $request->validate(MarketRules::filter());

        return Inertia::render('freelance/people', [
            'people' => $this->listings->people($filters),
            'filters' => ['q' => $filters['q'] ?? '', 'specialty' => $filters['specialty'] ?? ''],
        ])->withViewData(['meta' => PageMeta::of('/freelance/people', __('site.freelancers.title'), __('site.freelancers.description'))]);
    }

    public function person(Request $request, string $slug, Reputation $reputation): Response
    {
        $profile = FreelancerProfile::query()->where('slug', $slug)
            // Their own page shows to them before it's published.
            ->where(fn ($q) => $q->listed()->when($request->user(), fn ($q, $user) => $q->orWhere('user_id', $user->id)))
            ->with('user')->firstOrFail();

        return Inertia::render('freelance/person', [
            'person' => [...$this->listings->person($profile), 'works' => $profile->works, 'published' => $profile->published && $profile->hidden_at === null],
            'reviews' => $reputation->reviewsOf($profile->user_id),
            'own' => $profile->user_id === $request->user()?->id,
        ])->withViewData(['meta' => PageMeta::of('/freelance/people/'.$profile->slug, $profile->user->name.' · '.$profile->headline, $profile->bio, index: $profile->published)]);
    }

    /**
     * Tells the platform about a page, or about the other side of an
     * offer.
     */
    public function report(Request $request, ModerateMarket $moderate): RedirectResponse
    {
        $data = $request->validate(MarketRules::report());
        $moderate->report($request->user(), ReportSubject::from($data['subject']), (int) $data['id'], ReportReason::from($data['reason']), $data['body'] ?? null);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('market.reported')]);

        return back();
    }
}
