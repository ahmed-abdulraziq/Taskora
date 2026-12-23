<?php

namespace App\Http\Controllers\Companies;

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\CustomRole;
use App\Domain\Companies\Models\Department;
use App\Domain\Companies\Models\Invitation;
use App\Domain\Companies\Models\JoinRequest;
use App\Domain\Companies\Queries\AuditTrail;
use App\Domain\Companies\Support\UsageLimits;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The company admin panel (T-509): one page for Owners and Admins with
 * the people, waiting invitations and requests, departments, security
 * and roles at a glance, each leading to the page that changes it.
 */
class AdminPanelController extends Controller
{
    public function show(Company $company, UsageLimits $limits, AuditTrail $trail): Response
    {
        Gate::authorize('administer', $company);

        $byRole = $company->memberships()
            ->where('status', MemberStatus::Active)
            ->selectRaw('role, count(*) as n')
            ->groupBy('role')
            ->pluck('n', 'role');

        $recent = AuditLog::query()->with('user:id,name')->latest('id')->limit(6)->get();
        $names = $trail->namesFor($recent);

        return Inertia::render('companies/admin', [
            'people' => [
                'active' => (int) $byRole->sum(),
                'deactivated' => $company->memberships()->where('status', MemberStatus::Deactivated)->count(),
                'byRole' => array_map(fn (CompanyRole $role) => [
                    'role' => $role->value,
                    'n' => (int) ($byRole[$role->value] ?? 0),
                ], CompanyRole::cases()),
                'invitations' => Invitation::query()->pending()->count(),
                'requests' => JoinRequest::query()->where('status', 'pending')->count(),
            ],
            'departments' => Department::query()->count(),
            'security' => [
                'domain' => $company->domain,
                'verified_domain' => $company->verified_domain,
                'join_policy' => $company->join_policy,
                'sso_provider' => $company->sso_provider,
                'two_factor_required' => $company->two_factor_required,
            ],
            'roles' => CustomRole::query()->orderBy('name')->get(['id', 'name'])
                ->map(fn (CustomRole $role) => ['id' => $role->id, 'name' => $role->name]),
            'usage' => $limits->usageFor($company),
            'recent' => $recent->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'at' => $log->created_at?->toIso8601String(),
                'user' => $log->user?->name,
                'action' => $trail->label($log->action),
                'details' => $trail->details($log, $names),
            ]),
        ]);
    }
}
