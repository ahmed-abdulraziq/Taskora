<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Models\PlanLimit;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Companies\Support\UsageLimits;
use App\Domain\Platform\Actions\ModerateAccounts;
use App\Domain\Platform\Models\PlatformAuditLog;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every company on the platform, for its admins (T-605): find one, see its
 * use, suspend it, or raise its limits (T-604).
 */
class PlatformCompanyController extends Controller
{
    private const STATUSES = ['all', 'active', 'suspended', 'deleting'];

    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $status = in_array($request->query('status'), self::STATUSES, true) ? (string) $request->query('status') : 'all';

        $page = Company::withTrashed()
            ->when($q !== '', fn (Builder $query) => $query->where(fn (Builder $w) => $w->where('name', 'like', '%'.$q.'%')->orWhere('slug', 'like', '%'.$q.'%')->orWhere('verified_domain', 'like', '%'.$q.'%')))
            ->when($status === 'active', fn (Builder $query) => $query->whereNull('deleted_at')->whereNull('suspended_at'))
            ->when($status === 'suspended', fn (Builder $query) => $query->whereNotNull('suspended_at'))
            ->when($status === 'deleting', fn (Builder $query) => $query->whereNotNull('deleted_at'))
            ->withCount(['memberships', 'projects' => fn (Builder $query) => $query->withoutGlobalScopes()])
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $owners = Membership::query()
            ->whereIn('company_id', collect($page->items())->pluck('id'))
            ->where('role', CompanyRole::Owner->value)
            ->with('user:id,name,email')
            ->orderBy('id')
            ->get()
            ->unique('company_id')
            ->keyBy('company_id');

        return Inertia::render('platform/companies', [
            'companies' => collect($page->items())->map(fn (Company $company) => [
                ...self::summary($company),
                'owner' => $owners->get($company->id)?->user->only(['name', 'email']),
                'members' => (int) $company->getAttribute('memberships_count'),
                'projects' => (int) $company->getAttribute('projects_count'),
            ])->values(),
            'filters' => ['q' => $q, 'status' => $status],
            'pagination' => ['current' => $page->currentPage(), 'last' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(int $platformCompany, UsageLimits $limits, CurrentCompany $current): Response
    {
        $company = Company::withTrashed()->findOrFail($platformCompany);
        $plan = $company->plan ?? PlanLimit::default();

        return Inertia::render('platform/company', [
            'company' => [
                ...self::summary($company),
                'verified_domain' => $company->verified_domain,
                'timezone' => $company->timezone,
                'suspension_reason' => $company->suspension_reason,
                'purge_at' => $company->purge_at?->toIso8601String(),
                'owners' => Membership::query()->where('company_id', $company->id)->where('role', CompanyRole::Owner->value)
                    ->with('user:id,name,email')->get()->map(fn (Membership $m) => $m->user->only(['id', 'name', 'email']))->values(),
            ],
            'usage' => $current->runAs($company, fn () => $limits->usageFor($company)),
            'plan' => ['name' => $plan->name, ...$plan->only(PlanLimit::LIMITS)],
            'overrides' => (object) ($company->limit_overrides ?? []),
            'log' => PlatformController::rows(PlatformAuditLog::query()->with('admin:id,name,email')
                ->where('subject_type', 'company')->where('subject_id', $company->id)->latest('id')->limit(20)->get()->toBase()),
        ]);
    }

    public function limits(Request $request, int $platformCompany, ModerateAccounts $moderate): RedirectResponse
    {
        $company = Company::withTrashed()->findOrFail($platformCompany);
        $rules = [];

        foreach (PlanLimit::LIMITS as $key) {
            $rules[$key] = ['nullable', 'integer', 'min:1', 'max:1000000'];
        }

        /** @var array<string, int|null> $data */
        $data = $request->validate($rules);
        $moderate->setLimits($company, $request->user(), $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('platform.limits_saved')]);

        return back();
    }

    public function suspend(Request $request, int $platformCompany, ModerateAccounts $moderate): RedirectResponse
    {
        $company = Company::withTrashed()->findOrFail($platformCompany);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        $moderate->suspendCompany($company, $request->user(), $data['reason']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('platform.company_suspended', ['company' => $company->name])]);

        return back();
    }

    public function restore(Request $request, int $platformCompany, ModerateAccounts $moderate): RedirectResponse
    {
        $company = Company::withTrashed()->findOrFail($platformCompany);

        $moderate->restoreCompany($company, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('platform.company_restored', ['company' => $company->name])]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private static function summary(Company $company): array
    {
        return [
            ...$company->only(['id', 'name', 'slug', 'logo_url']),
            'status' => $company->deleted_at ? 'deleting' : ($company->suspended_at ? 'suspended' : 'active'),
            'created_at' => $company->created_at?->toIso8601String(),
        ];
    }
}
