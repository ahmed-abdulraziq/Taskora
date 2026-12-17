<?php

namespace App\Http\Controllers\Companies;

use App\Domain\Companies\Actions\DeleteDepartment;
use App\Domain\Companies\Actions\SaveDepartment;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Department;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DepartmentController extends Controller
{
    public function index(Company $company): Response
    {
        Gate::authorize('viewMembers', $company);

        $departments = Department::query()
            ->with('head:id,name')
            ->withCount('memberships')
            ->orderBy('name')
            ->get()
            ->map(fn (Department $d) => [
                'id' => $d->id,
                'name' => $d->name,
                'parent_id' => $d->parent_id,
                'head' => $d->head?->only(['id', 'name']),
                'members_count' => $d->memberships_count,
            ]);

        return Inertia::render('companies/departments', [
            'departments' => $departments,
            'members' => $company->users()->orderBy('name')->get(['users.id', 'users.name'])
                ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name]),
            'canManage' => Gate::allows('manageDepartments', $company),
        ]);
    }

    public function store(Request $request, Company $company, SaveDepartment $save): RedirectResponse
    {
        Gate::authorize('manageDepartments', $company);

        $save->handle($company, $this->validated($request, $company));

        return back();
    }

    public function update(Request $request, Company $company, Department $department, SaveDepartment $save): RedirectResponse
    {
        Gate::authorize('manageDepartments', $company);

        $save->handle($company, $this->validated($request, $company, $department), $department);

        return back();
    }

    public function destroy(Company $company, Department $department, DeleteDepartment $delete): RedirectResponse
    {
        Gate::authorize('manageDepartments', $company);

        $delete->handle($department);

        return back();
    }

    /**
     * @return array{name: string, parent_id: int|null, head_user_id: int|null}
     */
    private function validated(Request $request, Company $company, ?Department $department = null): array
    {
        /** @var array{name: string, parent_id: int|null, head_user_id: int|null} */
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('departments')->where('company_id', $company->id)->ignore($department?->id)],
            'parent_id' => ['nullable', 'integer'],
            'head_user_id' => ['nullable', 'integer'],
        ]);
    }
}
