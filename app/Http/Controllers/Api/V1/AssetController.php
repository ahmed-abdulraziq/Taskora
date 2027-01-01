<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Assets\Actions\ManageAsset;
use App\Domain\Assets\Models\CompanyAsset;
use App\Domain\Assets\Queries\AssetPresenter;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Companies\Support\Staff;
use App\Http\Controllers\Controller;
use App\Http\Requests\Assets\AssetRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * What the company lends its people.
 */
class AssetController extends Controller
{
    public function __construct(private CurrentCompany $current, private ManageAsset $manage, private AssetPresenter $present, private Staff $staff) {}

    /**
     * Yours, or all of it with view=all.
     */
    public function index(Request $request): JsonResponse
    {
        abort_unless($this->staff->includesMe(), 403);
        $filter = $request->validate(AssetRules::filter());

        if (($filter['view'] ?? 'mine') === 'mine') {
            return response()->json(['data' => $this->present->mine($request->user())]);
        }

        $this->managing();

        return response()->json($this->present->list($filter['state'] ?? null, $filter['q'] ?? null));
    }

    public function show(CompanyAsset $companyAsset): JsonResponse
    {
        $this->managing();

        return $this->one($companyAsset);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->one($this->manage->create($this->managing(), $request->validate(AssetRules::asset())), 201);
    }

    public function update(Request $request, CompanyAsset $companyAsset): JsonResponse
    {
        $this->managing();

        return $this->one($this->manage->update($companyAsset, $request->validate(AssetRules::asset())));
    }

    public function destroy(CompanyAsset $companyAsset): Response
    {
        $this->managing();
        $this->manage->delete($companyAsset);

        return response()->noContent();
    }

    public function retire(Request $request, CompanyAsset $companyAsset): JsonResponse
    {
        $this->managing();

        return $this->one($this->manage->retire($companyAsset, (bool) $request->validate(AssetRules::retire())['retired']));
    }

    public function give(Request $request, CompanyAsset $companyAsset): JsonResponse
    {
        return $this->one($this->manage->give($this->managing(), $companyAsset, $request->user(), $request->validate(AssetRules::give())));
    }

    public function due(Request $request, CompanyAsset $companyAsset): JsonResponse
    {
        $this->managing();

        return $this->one($this->manage->setDue($companyAsset, $request->validate(AssetRules::due())['due_on']));
    }

    public function takeBack(Request $request, CompanyAsset $companyAsset): JsonResponse
    {
        $this->managing();

        return $this->one($this->manage->takeBack($companyAsset, $request->user(), $request->validate(AssetRules::takeBack())));
    }

    public function confirm(Request $request, CompanyAsset $companyAsset): JsonResponse
    {
        abort_unless($companyAsset->current?->user_id === $request->user()->id, 403);
        $this->manage->confirm($companyAsset);

        return response()->json(['data' => $this->present->mine($request->user())]);
    }

    private function one(CompanyAsset $asset, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->present->asset($asset)], $status);
    }

    private function managing(): Company
    {
        $company = $this->current->get();
        abort_if($company === null, 404);
        Gate::authorize('manageAssets', $company);

        return $company;
    }
}
