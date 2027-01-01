<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Companies\Support\CompanyScope;
use App\Domain\Market\Actions\ModerateMarket;
use App\Domain\Market\Enums\ReportSubject;
use App\Domain\Market\Models\FreelancerProfile;
use App\Domain\Market\Models\MarketOffer;
use App\Domain\Market\Models\MarketProject;
use App\Domain\Market\Models\MarketReport;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The marketplace for the platform's admins: what people reported, and
 * who asked for the verified badge.
 */
class PlatformMarketController extends Controller
{
    public function index(Request $request): Response
    {
        $closed = $request->boolean('closed');
        $page = MarketReport::query()->with('reporter')->when($closed, fn ($q) => $q->whereNotNull('handled_at'), fn ($q) => $q->whereNull('handled_at'))
            ->latest('id')->paginate(25)->withQueryString();

        return Inertia::render('platform/market', [
            'open' => (bool) config('taskora.market.open'),
            'closed' => $closed,
            'reports' => collect($page->items())->map(fn (MarketReport $report) => [
                ...$report->only(['id', 'body', 'note', 'subject_id']),
                'reason' => $report->reason->value,
                'type' => $report->subject_type->value,
                'subject' => $this->subject($report),
                'reporter' => $report->reporter?->only(['name', 'email']),
                'created_at' => $report->created_at?->toIso8601String(),
            ])->all(),
            'pagination' => ['current' => $page->currentPage(), 'last' => $page->lastPage(), 'total' => $page->total()],
            'verifications' => FreelancerProfile::query()->where('verify_status', 'pending')->with('user')->oldest('updated_at')->limit(100)->get()
                ->map(fn (FreelancerProfile $profile) => [
                    'id' => $profile->id,
                    'name' => $profile->user->name,
                    'email' => $profile->user->email,
                    'url' => route('freelance.people.show', ['slug' => $profile->slug]),
                    'kind' => $profile->verify_kind?->value,
                    'number' => $profile->verify_number,
                ])->all(),
            // What's taken down now, to put back.
            'hidden' => [
                ...FreelancerProfile::query()->whereNotNull('hidden_at')->with('user')->latest('hidden_at')->limit(50)->get()
                    ->map(fn (FreelancerProfile $profile) => ['type' => 'profile', 'id' => $profile->id, 'name' => $profile->user->name])->all(),
                ...MarketProject::withoutGlobalScope(CompanyScope::class)->whereNotNull('hidden_at')->latest('hidden_at')->limit(50)->get()
                    ->map(fn (MarketProject $project) => ['type' => 'project', 'id' => $project->id, 'name' => $project->title])->all(),
            ],
        ]);
    }

    public function close(Request $request, int $report, ModerateMarket $moderate): RedirectResponse
    {
        $note = $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null;
        $moderate->close(MarketReport::query()->whereNull('handled_at')->findOrFail($report), $request->user(), $note);

        return back();
    }

    /**
     * Takes a freelancer's page or a project down, or puts it back.
     */
    public function visibility(Request $request, string $type, int $id, ModerateMarket $moderate): RedirectResponse
    {
        $data = $request->validate(['hidden' => ['required', 'boolean'], 'reason' => ['nullable', 'required_if:hidden,true,1', 'string', 'max:500']]);
        $subject = $type === 'profile' ? FreelancerProfile::query()->findOrFail($id) : MarketProject::withoutGlobalScope(CompanyScope::class)->findOrFail($id);
        $moderate->hide($subject, $request->user(), (bool) $data['hidden'], $data['reason'] ?? null);

        return back();
    }

    public function verification(Request $request, int $profile, ModerateMarket $moderate): RedirectResponse
    {
        $approved = (bool) $request->validate(['approved' => ['required', 'boolean']])['approved'];
        $moderate->decideVerification(FreelancerProfile::query()->with('user')->findOrFail($profile), $request->user(), $approved);

        return back();
    }

    /**
     * What a report is about, as far as an admin needs to find it. The
     * messages of an offer stay between its sides.
     *
     * @return array<string, mixed>|null
     */
    private function subject(MarketReport $report): ?array
    {
        if ($report->subject_type === ReportSubject::Profile) {
            $profile = FreelancerProfile::query()->with('user')->find($report->subject_id);

            return $profile ? [
                'name' => $profile->user->name, 'email' => $profile->user->email, 'hidden' => $profile->hidden_at !== null,
                'url' => route('freelance.people.show', ['slug' => $profile->slug]), 'verified' => $profile->verify_status === 'approved',
            ] : null;
        }

        if ($report->subject_type === ReportSubject::Project) {
            $project = MarketProject::withoutGlobalScope(CompanyScope::class)->with('company')->find($report->subject_id);

            return $project ? [
                'name' => $project->title, 'company' => $project->company?->only(['id', 'name']), 'hidden' => $project->hidden_at !== null,
                'url' => route('freelance.projects.show', ['project' => $project->id]),
            ] : null;
        }

        $offer = MarketOffer::withoutGlobalScope(CompanyScope::class)->with(['project', 'user', 'company'])->find($report->subject_id);

        return $offer ? [
            'name' => $offer->project->title, 'person' => $offer->user->only(['name', 'email']), 'company' => $offer->company?->only(['id', 'name']),
            'by' => $report->reporter_id === $offer->user_id ? 'freelancer' : 'company',
        ] : null;
    }
}
