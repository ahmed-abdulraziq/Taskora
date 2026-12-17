<?php

namespace App\Http\Controllers\Companies;

use App\Domain\Companies\Actions\CreateCompany;
use App\Domain\Companies\Actions\UpdateCompany;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Invitation;
use App\Domain\Companies\Support\CompanySlug;
use App\Domain\Companies\Support\UsageLimits;
use App\Domain\Shared\Enums\Locale;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CompanyController extends Controller
{
    /**
     * The page to register a company, or accept a pending invitation.
     */
    public function create(Request $request, UsageLimits $limits): Response
    {
        $user = $request->user();

        $invitations = Invitation::withoutGlobalScopes()
            ->with('company:id,name,slug,logo_path')
            ->where('email', $user->email)
            ->pending()
            ->get()
            ->map(fn (Invitation $invitation) => [
                'id' => $invitation->id,
                'company' => $invitation->company->only(['name', 'slug', 'logo_url']),
                'role' => $invitation->role->value,
                'expires_at' => $invitation->expires_at->toIso8601String(),
            ]);

        return Inertia::render('companies/create', [
            'invitations' => $invitations,
            'timezones' => \DateTimeZone::listIdentifiers(),
            'hasCompanies' => $user->companies()->exists(),
        ]);
    }

    public function store(Request $request, CreateCompany $createCompany): RedirectResponse
    {
        $data = $request->validate([
            ...self::rules(),
            'slug' => ['nullable', 'string', 'min:2', 'max:40', 'regex:/^'.CompanySlug::PATTERN.'$/', Rule::notIn(CompanySlug::RESERVED), Rule::unique(Company::class, 'slug')],
        ]);

        $company = $createCompany->handle($request->user(), $data);

        return redirect()->route('company.dashboard', $company);
    }

    public function edit(Company $company, UsageLimits $limits): Response
    {
        Gate::authorize('update', $company);

        return Inertia::render('companies/settings', [
            'company' => $company->only(['name', 'slug', 'logo_url', 'domain', 'industry', 'size', 'country', 'timezone', 'locale', 'work_week', 'week_starts_on']),
            'usage' => Gate::allows('viewUsage', $company) ? $limits->usageFor($company) : null,
            'timezones' => \DateTimeZone::listIdentifiers(),
        ]);
    }

    public function update(Request $request, Company $company, UpdateCompany $updateCompany): RedirectResponse
    {
        Gate::authorize('update', $company);

        $data = $request->validate([
            ...self::rules(),
            'work_week' => ['nullable', 'array', 'max:7'],
            'work_week.*' => ['integer', 'between:1,7', 'distinct'],
            'week_starts_on' => ['nullable', 'integer', Rule::in([0, 1, 6])],
            'remove_logo' => ['nullable', 'boolean'],
        ]);

        $updateCompany->handle($company, $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.saved')]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'domain' => ['nullable', 'string', 'max:255', 'regex:/^(?!-)[a-z0-9-]+(\.[a-z0-9-]+)+$/i'],
            'industry' => ['nullable', 'string', 'max:100'],
            'size' => ['nullable', 'string', Rule::in(['1-10', '11-50', '51-200', '201-500', '500+'])],
            'country' => ['nullable', 'string', 'size:2'],
            'timezone' => ['nullable', 'timezone:all'],
            'locale' => ['nullable', Rule::in(Locale::codes())],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ];
    }
}
