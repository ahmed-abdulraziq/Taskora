<?php

use App\Domain\Clients\Models\Client;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Erp\Actions\ManageErp;
use Inertia\Testing\AssertableInertia;

/**
 * The steps done on someone's dashboard, or null when it shows none.
 *
 * @return list<string>|null
 */
function stepsDone($user, $company): ?array
{
    $done = null;
    test()->actingAs($user)->get(route('company.dashboard', $company))->assertOk()->assertInertia(function (AssertableInertia $page) use (&$done) {
        $data = $page->toArray()['props']['gettingStarted'];
        $done = $data === null ? null : array_values(array_column(array_filter($data['steps'], fn ($step) => $step['done']), 'key'));
    });

    return $done;
}

it('ticks each step as the company gets the thing, and goes away at the end', function () {
    [$owner, $company] = memberOf();
    expect(stepsDone($owner, $company))->toBe([]);

    $project = makeProject($company, $owner);
    expect(stepsDone($owner, $company))->toBe(['project']);

    makeTask($project, $owner);
    $member = memberOf($company, CompanyRole::Member)[0];
    inCompany($company, fn () => Client::query()->create(['company_id' => $company->id, 'name' => 'Acme']));
    expect(stepsDone($owner, $company))->toBe(['project', 'tasks', 'people', 'client'])
        // Whoever can't set the company up doesn't see it.
        ->and(stepsDone($member, $company))->toBeNull();

    $company->forceFill(['logo_path' => 'logos/x.png'])->save();
    inCompany($company, fn () => app(ManageErp::class)->enable($company, $owner));
    expect(stepsDone($owner, $company))->toBeNull();
});

it('is hidden by an Owner or Admin for the whole company', function () {
    [$owner, $company] = memberOf();
    $company->forceFill(['settings' => ['files_external_sharing' => false]])->save();
    $member = memberOf($company, CompanyRole::Member)[0];

    $this->actingAs($member)->post(route('company.getting-started.hide', $company))->assertForbidden();
    expect(stepsDone($owner, $company))->toBe(['people']);

    $this->actingAs($owner)->post(route('company.getting-started.hide', $company))->assertRedirect();
    expect(stepsDone($owner, $company->fresh()))->toBeNull()
        ->and($company->fresh()->settings)->toBe(['files_external_sharing' => false, 'getting_started_hidden' => true]);
});
