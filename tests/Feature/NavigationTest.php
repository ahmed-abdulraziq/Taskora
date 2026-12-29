<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('keeps the main-menu sections behind sign-in', function () {
    [, $company] = memberOf();

    $this->get(route('teams.index', $company))->assertRedirect(route('login'));
    $this->get(route('calendar.index', $company))->assertRedirect(route('login'));
});
