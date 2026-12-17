<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Department;

it('lets admins create, nest and rename departments', function () {
    [$admin, $company] = memberOf(role: CompanyRole::Admin);

    $this->actingAs($admin)->post(route('departments.store', $company), ['name' => 'Engineering', 'head_user_id' => $admin->id])
        ->assertSessionHasNoErrors();
    $engineering = Department::withoutGlobalScopes()->where('name', 'Engineering')->sole();

    $this->actingAs($admin)->post(route('departments.store', $company), ['name' => 'QA', 'parent_id' => $engineering->id])
        ->assertSessionHasNoErrors();
    $qa = Department::withoutGlobalScopes()->where('name', 'QA')->sole();

    expect($qa->parent_id)->toBe($engineering->id)
        ->and($engineering->head_user_id)->toBe($admin->id);

    // Engineering can't move under its own sub-department.
    $this->actingAs($admin)->patch(route('departments.update', [$company, $engineering]), ['name' => 'Engineering', 'parent_id' => $qa->id])
        ->assertSessionHasErrors('parent_id');
});

it('moves sub-departments up when a department is deleted', function () {
    [$admin, $company] = memberOf(role: CompanyRole::Admin);
    $parent = Department::factory()->for($company)->create();
    $child = Department::factory()->for($company)->create(['parent_id' => $parent->id]);

    $this->actingAs($admin)->delete(route('departments.destroy', [$company, $parent]))->assertRedirect();

    expect(Department::withoutGlobalScopes()->find($child->id)->parent_id)->toBeNull();
});

it('keeps department names unique inside a company only', function () {
    [$admin, $company] = memberOf(role: CompanyRole::Admin);
    Department::factory()->for($company)->create(['name' => 'Design']);
    [$otherAdmin, $other] = memberOf(role: CompanyRole::Admin);

    $this->actingAs($admin)->post(route('departments.store', $company), ['name' => 'Design'])->assertSessionHasErrors('name');
    $this->actingAs($otherAdmin)->post(route('departments.store', $other), ['name' => 'Design'])->assertSessionHasNoErrors();
});

it('does not let managers or members change departments', function () {
    [$manager, $company] = memberOf(role: CompanyRole::Manager);

    $this->actingAs($manager)->get(route('departments.index', $company))->assertOk();
    $this->actingAs($manager)->post(route('departments.store', $company), ['name' => 'X'])->assertForbidden();
});

it('enforces the department limit', function () {
    [$admin, $company] = memberOf(role: CompanyRole::Admin);
    $company->forceFill(['limit_overrides' => ['max_departments' => 1]])->save();

    $this->actingAs($admin)->post(route('departments.store', $company), ['name' => 'One'])->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('departments.store', $company), ['name' => 'Two'])->assertSessionHasErrors('name');
});
