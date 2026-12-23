<?php

namespace App\Http\Controllers\Companies;

use App\Domain\Calendar\Support\WorkHours;
use App\Domain\Companies\Actions\CreateCompany;
use App\Domain\Companies\Actions\DeleteCompany;
use App\Domain\Companies\Actions\JoinByDomain;
use App\Domain\Companies\Actions\UpdateCompany;
use App\Domain\Companies\Jobs\ExportCompany;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Holiday;
use App\Domain\Companies\Models\Invitation;
use App\Domain\Companies\Support\CompanySlug;
use App\Domain\Companies\Support\UsageLimits;
use App\Domain\Files\Support\FileStorage;
use App\Domain\Shared\Enums\Locale;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CompanyController extends Controller
{
    /**
     * The page to register a company, or accept a pending invitation.
     */
    public function create(Request $request, UsageLimits $limits, JoinByDomain $join, DeleteCompany $delete): Response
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
            // Deleted companies the user can still bring back (T-603).
            'deletedCompanies' => $delete->restorable($user)->count(),
            // Companies that let the user's email domain in (T-119).
            'domainCompanies' => $join->companiesFor($user)
                ->reject(fn (Company $company) => $company->activeMembershipFor($user) !== null)
                ->map(fn (Company $company) => [
                    ...$company->only(['name', 'slug', 'logo_url']),
                    'policy' => $company->join_policy,
                    'requested' => $join->hasAsked($user, $company),
                ])
                ->values(),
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

    public function edit(Request $request, Company $company, UsageLimits $limits, WorkHours $hours, CompanyCalendar $calendar): Response
    {
        Gate::authorize('update', $company);

        return Inertia::render('companies/settings', [
            'company' => [
                ...$company->only(['name', 'slug', 'logo_url', 'domain', 'industry', 'size', 'country', 'timezone', 'locale', 'work_week', 'week_starts_on']),
                'work_hours' => $hours->for($company),
            ],
            // This year's holidays and the ones ahead (T-118).
            'holidays' => Holiday::query()
                ->where('ends_on', '>=', $calendar->today()->startOfYear()->toDateString())
                ->orderBy('starts_on')
                ->get(['id', 'name', 'starts_on', 'ends_on'])
                ->map(fn (Holiday $h) => ['id' => $h->id, 'name' => $h->name, 'starts_on' => $h->starts_on->toDateString(), 'ends_on' => $h->ends_on->toDateString()])
                ->all(),
            'usage' => Gate::allows('viewUsage', $company) ? $limits->usageFor($company) : null,
            'timezones' => \DateTimeZone::listIdentifiers(),
            'hasPassword' => $request->user()->hasPassword(),
        ]);
    }

    /**
     * Deletes the company (H16): the Owner types its name, and their
     * password when they have one. It closes now and is erased after the
     * grace period (T-603).
     */
    public function destroy(Request $request, Company $company, DeleteCompany $delete): RedirectResponse
    {
        Gate::authorize('delete', $company);

        $request->validate([
            'name' => ['required', 'string', Rule::in([$company->name])],
            'password' => $request->user()->hasPassword() ? ['required', 'string', 'current_password'] : ['nullable'],
        ], ['name.in' => __('companies.delete.name_mismatch')]);

        $delete->handle($company, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.delete.done', ['company' => $company->name, 'days' => DeleteCompany::graceDays()])]);

        return redirect()->route('companies.deleted');
    }

    /**
     * Starts the company's data export; a link comes by email (H16).
     */
    public function export(Request $request, Company $company): RedirectResponse
    {
        Gate::authorize('export', $company);

        ExportCompany::dispatch($company->id, $request->user()->id);
        AuditLog::record($request->user(), 'company.exported');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.export.started')]);

        return back();
    }

    /**
     * The export's ZIP, from the signed link in the email, for an Owner.
     */
    public function download(Company $company, string $export, FileStorage $storage): StreamedResponse
    {
        Gate::authorize('export', $company);
        abort_unless(Str::isUuid($export), 404);

        $path = 'exports/'.$company->id.'/'.$export.'.zip';
        $disk = $storage->disk();
        abort_unless($disk->exists($path), 404);

        return response()->streamDownload(function () use ($disk, $path) {
            $stream = $disk->readStream($path);

            if (is_resource($stream)) {
                fpassthru($stream);
                fclose($stream);
            }
        }, 'taskora-'.$company->slug.'-export.zip', ['Content-Type' => 'application/zip']);
    }

    public function update(Request $request, Company $company, UpdateCompany $updateCompany, WorkHours $hours): RedirectResponse
    {
        Gate::authorize('update', $company);

        $data = $request->validate([
            ...self::rules(),
            'work_week' => ['nullable', 'array', 'max:7'],
            'work_week.*' => ['integer', 'between:1,7', 'distinct'],
            'week_starts_on' => ['nullable', 'integer', Rule::in([0, 1, 6])],
            ...WorkHours::rules(),
            'remove_logo' => ['nullable', 'boolean'],
        ]);

        if (isset($data['work_hours'])) {
            $hours->save($company, $data['work_hours']);
        }

        $updateCompany->handle($company, $data, $request->user());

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
