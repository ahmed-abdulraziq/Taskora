<?php

namespace App\Http\Controllers\Companies;

use App\Domain\Companies\Actions\RemoveMember;
use App\Domain\Companies\Actions\TransferOwnership;
use App\Domain\Companies\Actions\UpdateMember;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Department;
use App\Domain\Companies\Models\Invitation;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Companies\Support\UsageLimits;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\MembershipResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MemberController extends Controller
{
    public function __construct(private CurrentCompany $current) {}

    public function index(Request $request, Company $company, UsageLimits $limits): Response
    {
        Gate::authorize('viewMembers', $company);

        $actor = $this->current->membership();
        $canInvite = Gate::allows('inviteMembers', $company);

        $members = $company->memberships()
            ->with(['user:id,name,email,avatar_url', 'department:id,name'])
            ->orderByRaw("case role when 'owner' then 1 when 'admin' then 2 when 'manager' then 3 when 'member' then 4 else 5 end")
            ->orderBy('created_at')
            ->get();

        return Inertia::render('companies/members', [
            'members' => MembershipResource::collection($members)->resolve($request),
            'invitations' => $canInvite
                ? Invitation::query()->pending()->latest()->get()->map(fn (Invitation $i) => [
                    'id' => $i->id,
                    'email' => $i->email,
                    'role' => $i->role->value,
                    'expires_at' => $i->expires_at->toIso8601String(),
                ])
                : [],
            'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
            'assignableRoles' => array_map(fn (CompanyRole $r) => $r->value, $actor?->role->assignableRoles() ?? []),
            'can' => [
                'invite' => $canInvite,
                'manage' => Gate::allows('manageMembers', $company),
                'transfer' => Gate::allows('transferOwnership', $company),
            ],
            'actorRole' => $actor?->role->value,
            'seats' => $limits->usageFor($company)['members'],
        ]);
    }

    public function update(Request $request, Company $company, Membership $member, UpdateMember $updateMember): RedirectResponse
    {
        Gate::authorize('manageMembers', $company);

        $data = $request->validate([
            'role' => ['sometimes', 'nullable', Rule::enum(CompanyRole::class)],
            'job_title' => ['sometimes', 'nullable', 'string', 'max:100'],
            'department_id' => ['sometimes', 'nullable', 'integer'],
            'manager_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        if (isset($data['role'])) {
            $data['role'] = CompanyRole::from($data['role']);
        }

        $updateMember->handle($member, $this->current->membership(), $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.member_updated')]);

        return back();
    }

    public function destroy(Company $company, Membership $member, RemoveMember $removeMember): RedirectResponse
    {
        $actor = $this->current->membership();
        $leaving = $member->is($actor);

        if (! $leaving) {
            Gate::authorize('manageMembers', $company);
        }

        $removeMember->handle($member, $actor);

        if ($leaving) {
            return redirect()->route('dashboard');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.member_removed')]);

        return back();
    }

    public function transfer(Company $company, Membership $member, TransferOwnership $transfer): RedirectResponse
    {
        Gate::authorize('transferOwnership', $company);

        $transfer->handle($this->current->membership(), $member);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.ownership_transferred')]);

        return back();
    }
}
