<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('shows a placeholder for each main-menu section that is not built yet', function (string $route, string $section) {
    [$user, $company] = memberOf();

    $this->actingAs($user)
        ->get(route($route, $company))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('coming-soon')
            ->where('section', $section)
            ->where('currentCompany.slug', $company->slug));
})->with([
    ['teams.index', 'teams'],
    ['calendar.index', 'calendar'],
    ['time.index', 'time'],
    ['my-tasks.index', 'myTasks'],
]);

it('keeps the main-menu sections behind sign-in', function () {
    [, $company] = memberOf();

    $this->get(route('teams.index', $company))->assertRedirect(route('login'));
});
