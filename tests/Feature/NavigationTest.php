<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('shows a placeholder for each main-menu section that is not built yet', function (string $route, string $section) {
    $this->actingAs(User::factory()->create())
        ->get(route($route))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('coming-soon')
            ->where('section', $section));
})->with([
    ['teams.index', 'teams'],
    ['calendar.index', 'calendar'],
    ['time.index', 'time'],
    ['my-tasks.index', 'myTasks'],
]);

it('keeps the main-menu sections behind sign-in', function () {
    $this->get(route('teams.index'))->assertRedirect(route('login'));
});
