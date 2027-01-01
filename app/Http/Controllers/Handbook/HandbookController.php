<?php

namespace App\Http\Controllers\Handbook;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\Staff;
use App\Domain\Handbook\Actions\ManageCompanyPage;
use App\Domain\Handbook\Enums\PageKind;
use App\Domain\Handbook\Models\CompanyPage;
use App\Domain\Handbook\Queries\HandbookPresenter;
use App\Domain\Handbook\Support\Readers;
use App\Http\Controllers\Controller;
use App\Http\Requests\Handbook\HandbookRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The company's handbook and announcements.
 */
class HandbookController extends Controller
{
    public function __construct(private ManageCompanyPage $manage, private HandbookPresenter $present, private Readers $readers, private Staff $staff) {}

    public function index(Request $request, Company $company): Response
    {
        abort_unless($this->staff->includesMe(), 403);
        $filter = $request->validate(HandbookRules::filter());
        $kind = PageKind::from($filter['kind'] ?? PageKind::Announcement->value);

        return Inertia::render('handbook/index', [
            'kind' => $kind->value,
            'q' => $filter['q'] ?? '',
            'pages' => $this->present->list($request->user(), $kind, $filter['q'] ?? null),
            'writes' => $this->readers->writes(),
            'options' => $this->readers->writes() ? $this->present->options() : null,
        ]);
    }

    public function show(Request $request, Company $company, CompanyPage $companyPage): Response
    {
        $this->readable($request, $companyPage);

        // Not when the browser only loads it ahead of a click.
        if (! $request->headers->has('Purpose')) {
            $this->manage->opened($companyPage, $request->user());
        }

        return Inertia::render('handbook/show', [
            'page' => $this->present->page($request->user(), $companyPage),
            'writes' => $this->readers->writes(),
            'readers' => $this->readers->writes() ? $this->present->readers($companyPage) : null,
            'options' => $this->readers->writes() ? $this->present->options() : null,
        ]);
    }

    public function store(Request $request, Company $company): RedirectResponse
    {
        Gate::authorize('manageHandbook', $company);
        $page = $this->manage->create($company, $request->user(), $request->validate(HandbookRules::page()));

        return redirect()->route('handbook.show', ['company' => $company, 'companyPage' => $page->id]);
    }

    public function update(Request $request, Company $company, CompanyPage $companyPage): RedirectResponse
    {
        Gate::authorize('manageHandbook', $company);
        $this->manage->update($company, $companyPage, [...$request->validate(HandbookRules::page()), 'kind' => $companyPage->kind->value]);

        return back();
    }

    public function destroy(Company $company, CompanyPage $companyPage): RedirectResponse
    {
        Gate::authorize('manageHandbook', $company);
        $this->manage->delete($companyPage);

        return redirect()->route('handbook.index', ['company' => $company, 'kind' => $companyPage->kind->value]);
    }

    public function confirm(Request $request, Company $company, CompanyPage $companyPage): RedirectResponse
    {
        $this->readable($request, $companyPage);
        $this->manage->confirm($companyPage, $request->user());

        return back();
    }

    public function remind(Company $company, CompanyPage $companyPage): RedirectResponse
    {
        Gate::authorize('manageHandbook', $company);
        $count = $this->manage->remind($company, $companyPage);
        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('handbook.reminded', $count, ['count' => $count])]);

        return back();
    }

    private function readable(Request $request, CompanyPage $page): void
    {
        abort_unless($this->staff->includesMe() && $this->readers->visibleTo($request->user())->whereKey($page->id)->exists(), 403);
    }
}
