<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\Actions\CreateCompany;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CompanySlug;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Shared\Enums\Locale;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\CompanyResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Companies for the mobile app. Company-scoped endpoints take the company's
 * slug in the X-Company header.
 */
class CompanyController extends Controller
{
    /**
     * The companies the user belongs to, with their role in each.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return CompanyResource::collection(
            $request->user()->companies()->orderBy('name')->get(),
        );
    }

    public function store(Request $request, CreateCompany $createCompany): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'slug' => ['nullable', 'string', 'min:2', 'max:40', 'regex:/^'.CompanySlug::PATTERN.'$/', Rule::notIn(CompanySlug::RESERVED), Rule::unique(Company::class, 'slug')],
            'domain' => ['nullable', 'string', 'max:255'],
            'timezone' => ['nullable', 'timezone:all'],
            'locale' => ['nullable', Rule::in(Locale::codes())],
        ]);

        $company = $createCompany->handle($request->user(), $data);

        return (new CompanyResource($company))->response()->setStatusCode(201);
    }

    /**
     * The company named in X-Company.
     */
    public function current(CurrentCompany $current): CompanyResource
    {
        $company = $current->get();
        $company?->setRelation('membership', $current->membership());

        return new CompanyResource($company);
    }
}
