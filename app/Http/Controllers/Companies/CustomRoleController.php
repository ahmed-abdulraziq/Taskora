<?php

namespace App\Http\Controllers\Companies;

use App\Domain\Companies\Actions\ManageCustomRoles;
use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\CustomRole;
use App\Domain\Companies\Models\Membership;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Roles and permissions (T-509): what each built-in role may do, and the
 * company's own roles, each adding permissions to a Member.
 */
class CustomRoleController extends Controller
{
    public function index(Company $company): Response
    {
        Gate::authorize('manageMembers', $company);

        $counts = Membership::query()
            ->where('company_id', $company->id)
            ->whereNotNull('custom_role_id')
            ->where('role', CompanyRole::Member->value)
            ->selectRaw('custom_role_id, count(*) as n')
            ->groupBy('custom_role_id')
            ->pluck('n', 'custom_role_id');

        return Inertia::render('companies/roles', [
            'permissions' => array_map(fn (CompanyPermission $p) => [
                'value' => $p->value,
                'grantable' => in_array($p, CustomRole::GRANTABLE, true),
            ], CompanyPermission::cases()),
            'builtIn' => array_map(fn (CompanyRole $role) => [
                'value' => $role->value,
                'permissions' => array_map(fn (CompanyPermission $p) => $p->value, $role->permissions()),
            ], CompanyRole::cases()),
            'roles' => CustomRole::query()->orderBy('name')->get()->map(fn (CustomRole $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'description' => $role->description,
                'permissions' => array_map(fn (CompanyPermission $p) => $p->value, $role->permissionList()),
                'members' => (int) ($counts[$role->id] ?? 0),
            ]),
        ]);
    }

    public function store(Request $request, Company $company, ManageCustomRoles $roles): RedirectResponse
    {
        Gate::authorize('manageMembers', $company);

        $role = $roles->create($request->user(), $this->validated($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.custom_roles.created', ['name' => $role->name])]);

        return back();
    }

    public function update(Request $request, Company $company, CustomRole $customRole, ManageCustomRoles $roles): RedirectResponse
    {
        Gate::authorize('manageMembers', $company);

        $roles->update($customRole, $request->user(), $this->validated($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.custom_roles.updated', ['name' => $customRole->name])]);

        return back();
    }

    public function destroy(Request $request, Company $company, CustomRole $customRole, ManageCustomRoles $roles): RedirectResponse
    {
        Gate::authorize('manageMembers', $company);

        $members = $roles->delete($customRole, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.custom_roles.deleted', ['name' => $customRole->name, 'n' => $members])]);

        return back();
    }

    /**
     * @return array{name: string, description?: string|null, permissions: list<string>}
     */
    private function validated(Request $request): array
    {
        /** @var array{name: string, description?: string|null, permissions?: array<int, string>} $data */
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::in(CustomRole::grantableValues())],
        ]);

        return [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'permissions' => array_values($data['permissions'] ?? []),
        ];
    }
}
