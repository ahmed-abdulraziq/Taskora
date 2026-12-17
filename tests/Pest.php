<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| New tests are written with Pest. Feature tests run on the Laravel test
| case with a fresh database. The older class-based tests from the starter
| kit keep working side by side.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature/Api', 'Feature/Localization', 'Feature/Domain');
