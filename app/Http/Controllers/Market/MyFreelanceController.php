<?php

namespace App\Http\Controllers\Market;

use App\Domain\Market\Actions\SaveFreelancerProfile;
use App\Domain\Market\Enums\VerifyKind;
use App\Domain\Market\Models\FreelancerProfile;
use App\Domain\Market\Queries\MarketListings;
use App\Domain\Market\Queries\OfferPresenter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Market\MarketRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A freelancer's own side: their page, and every offer they sent.
 */
class MyFreelanceController extends Controller
{
    public function index(Request $request, OfferPresenter $present, MarketListings $listings): Response|RedirectResponse
    {
        $profile = $this->profileOf($request);

        if (! $profile) {
            return redirect()->route('freelance.profile');
        }

        return Inertia::render('freelance/my', [
            'person' => $listings->person($profile->load('user')),
            'published' => $profile->published,
            'hidden' => $profile->hidden_at !== null,
            'offers' => $present->offersOf($request->user()),
        ]);
    }

    public function edit(Request $request): Response
    {
        $profile = $this->profileOf($request);

        return Inertia::render('freelance/profile', [
            'profile' => $profile ? [
                ...$profile->only(['slug', 'headline', 'skills', 'bio', 'city', 'works', 'published', 'available', 'verify_status']),
                'specialty' => $profile->specialty->value,
                'hidden' => $profile->hidden_at !== null,
            ] : null,
        ]);
    }

    public function update(Request $request, SaveFreelancerProfile $save): RedirectResponse
    {
        $profile = $save->handle($request->user(), $request->validate(MarketRules::profile()));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('market.profile_saved')]);

        return $profile->wasRecentlyCreated ? redirect()->route('freelance.my') : back();
    }

    public function verify(Request $request, SaveFreelancerProfile $save): RedirectResponse
    {
        $data = $request->validate(MarketRules::verification());
        $save->verify($this->profileOf($request) ?? abort(404), VerifyKind::from($data['kind']), $data['number']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('market.verify_sent')]);

        return back();
    }

    private function profileOf(Request $request): ?FreelancerProfile
    {
        return FreelancerProfile::query()->firstWhere('user_id', $request->user()->id);
    }
}
