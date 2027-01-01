<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Companies\Support\Staff;
use App\Domain\Handbook\Actions\ManageCompanyPage;
use App\Domain\Handbook\Enums\PageKind;
use App\Domain\Handbook\Models\CompanyPage;
use App\Domain\Handbook\Queries\HandbookPresenter;
use App\Domain\Handbook\Support\Readers;
use App\Http\Controllers\Controller;
use App\Http\Requests\Handbook\HandbookRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * The company's handbook and announcements, and who read them.
 */
class HandbookController extends Controller
{
    public function __construct(private CurrentCompany $current, private ManageCompanyPage $manage, private HandbookPresenter $present, private Readers $readers, private Staff $staff) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless($this->staff->includesMe(), 403);
        $filter = $request->validate(HandbookRules::filter());

        return response()->json($this->present->list($request->user(), PageKind::from($filter['kind'] ?? PageKind::Announcement->value), $filter['q'] ?? null));
    }

    public function show(Request $request, CompanyPage $companyPage): JsonResponse
    {
        $this->readable($request, $companyPage);
        $this->manage->opened($companyPage, $request->user());

        return $this->one($request, $companyPage);
    }

    public function confirm(Request $request, CompanyPage $companyPage): JsonResponse
    {
        $this->readable($request, $companyPage);
        $this->manage->confirm($companyPage, $request->user());

        return $this->one($request, $companyPage);
    }

    public function store(Request $request): JsonResponse
    {
        $company = $this->writing();

        return $this->one($request, $this->manage->create($company, $request->user(), $request->validate(HandbookRules::page())), 201);
    }

    public function update(Request $request, CompanyPage $companyPage): JsonResponse
    {
        $company = $this->writing();

        return $this->one($request, $this->manage->update($company, $companyPage, [...$request->validate(HandbookRules::page()), 'kind' => $companyPage->kind->value]));
    }

    public function destroy(CompanyPage $companyPage): Response
    {
        $this->writing();
        $this->manage->delete($companyPage);

        return response()->noContent();
    }

    public function readers(CompanyPage $companyPage): JsonResponse
    {
        $this->writing();

        return response()->json(['data' => $this->present->readers($companyPage)]);
    }

    public function remind(CompanyPage $companyPage): JsonResponse
    {
        return response()->json(['reminded' => $this->manage->remind($this->writing(), $companyPage)]);
    }

    private function one(Request $request, CompanyPage $page, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->present->page($request->user(), $page)], $status);
    }

    private function readable(Request $request, CompanyPage $page): void
    {
        abort_unless($this->staff->includesMe() && $this->readers->visibleTo($request->user())->whereKey($page->id)->exists(), 403);
    }

    private function writing(): Company
    {
        $company = $this->current->get();
        abort_if($company === null, 404);
        Gate::authorize('manageHandbook', $company);

        return $company;
    }
}
