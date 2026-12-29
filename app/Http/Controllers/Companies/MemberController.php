<?php

namespace App\Http\Controllers\Companies;

use App\Domain\Companies\Actions\DeactivateMember;
use App\Domain\Companies\Actions\RemoveMember;
use App\Domain\Companies\Actions\TransferOwnership;
use App\Domain\Companies\Actions\UpdateMember;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\CustomRole;
use App\Domain\Companies\Models\Department;
use App\Domain\Companies\Models\Invitation;
use App\Domain\Companies\Models\JoinRequest;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Companies\Support\UsageLimits;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\MembershipResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
                    'name' => $i->name,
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
            // Open tasks per person, for handing them over (T-120).
            'openTasks' => Gate::allows('manageMembers', $company) ? $this->openTasks() : (object) [],
            'seats' => $limits->usageFor($company)['members'],
            // The company's own roles, given to Members (T-509).
            'customRoles' => Gate::allows('manageMembers', $company)
                ? CustomRole::query()->orderBy('name')->get(['id', 'name'])->map(fn (CustomRole $r) => ['id' => $r->id, 'name' => $r->name])
                : [],
            // Asked to join by the verified domain (T-119).
            'joinRequests' => Gate::allows('manageMembers', $company)
                ? JoinRequest::query()->with('user:id,name,email,avatar_url')->where('status', 'pending')->oldest()->get()
                    ->map(fn (JoinRequest $r) => [
                        'id' => $r->id,
                        'name' => $r->user->name,
                        'email' => $r->user->email,
                        'avatar_url' => $r->user->avatar_url,
                        'created_at' => $r->created_at?->toIso8601String(),
                    ])
                : [],
        ]);
    }

    /**
     * @return array<int, int> open tasks assigned, by user id
     */
    private function openTasks(): array
    {
        /** @var array<int, int> $counts */
        $counts = DB::table('task_user')
            ->join('tasks', 'tasks.id', '=', 'task_user.task_id')
            ->where('tasks.company_id', $this->current->id())
            ->whereNull('tasks.completed_at')
            ->groupBy('task_user.user_id')
            ->selectRaw('task_user.user_id, COUNT(*) as open')
            ->pluck('open', 'task_user.user_id')
            ->map(fn ($n) => (int) $n)
            ->all();

        return $counts;
    }

    public function update(Request $request, Company $company, Membership $member, UpdateMember $updateMember): RedirectResponse
    {
        Gate::authorize('manageMembers', $company);

        $data = $request->validate([
            'role' => ['sometimes', 'nullable', Rule::enum(CompanyRole::class)],
            'custom_role_id' => ['sometimes', 'nullable', 'integer'],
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

    /**
     * Offboarding (T-120): locks the member out and hands over their open tasks.
     */
    public function deactivate(Request $request, Company $company, Membership $member, DeactivateMember $deactivate): RedirectResponse
    {
        Gate::authorize('manageMembers', $company);

        $data = $request->validate(['hand_over_to' => ['nullable', 'integer']]);
        $moved = $deactivate->deactivate($member, $this->current->membership() ?? abort(403), isset($data['hand_over_to']) ? (int) $data['hand_over_to'] : null);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.member_deactivated', ['name' => $member->user->name, 'tasks' => $moved])]);

        return back();
    }

    public function reactivate(Company $company, Membership $member, DeactivateMember $deactivate): RedirectResponse
    {
        Gate::authorize('manageMembers', $company);

        $deactivate->reactivate($member, $this->current->membership() ?? abort(403));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.member_reactivated', ['name' => $member->user->name])]);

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
