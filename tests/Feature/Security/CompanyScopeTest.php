<?php

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Companies\Support\CompanyScope;
use App\Domain\Projects\Models\Project;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/*
| H7: the company scope fails closed. In a web or API request, a company's
| rows are only read inside that company; anything else finds nothing
| unless the code opts out of the scope on purpose.
*/

/**
 * Tables with a company_id column, and the model kept on each.
 *
 * @return array<string, class-string<Model>|null>
 */
function companyTables(): array
{
    $models = collect(File::allFiles(app_path()))
        ->map(fn ($file) => 'App\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname()))
        ->filter(fn (string $class) => class_exists($class) && is_subclass_of($class, Model::class) && ! (new ReflectionClass($class))->isAbstract())
        ->mapWithKeys(fn (string $class) => [(new $class)->getTable() => $class]);

    return collect(Schema::getTables())
        ->pluck('name')
        ->filter(fn (string $table) => Schema::hasColumn($table, 'company_id'))
        ->mapWithKeys(fn (string $table) => [$table => $models->get($table)])
        ->all();
}

it('finds no company rows in a request made outside a company', function () {
    [$owner, $company] = memberOf();
    makeProject($company, $owner);

    Route::middleware('web')->get('/_h7/projects', fn () => [
        'scoped' => Project::query()->count(),
        'unscoped' => Project::query()->withoutGlobalScope(CompanyScope::class)->count(),
    ]);

    $this->actingAs($owner)->get('/_h7/projects')->assertExactJson(['scoped' => 0, 'unscoped' => 1]);
});

it('reads normally inside a company, and in commands and jobs', function () {
    [$owner, $company] = memberOf();
    [$other, $elsewhere] = memberOf();
    makeProject($company, $owner);
    makeProject($elsewhere, $other, ['key' => 'OTH']);

    // Outside a request (a command or a queued job) nothing is closed.
    expect(Project::query()->count())->toBe(2)
        ->and(inCompany($company, fn () => Project::query()->pluck('key')->all()))->toBe(['VTX']);

    // A request inside a company sees only its own.
    $this->actingAs($owner)->get(route('projects.index', $company))->assertOk();
    expect(Project::query()->count())->toBe(2);
});

it('keeps every table with a company id behind the company scope', function () {
    // Memberships are how someone's companies are found, so they are read
    // across companies on purpose, always by company id.
    $acrossCompanies = ['company_user'];
    $unscoped = [];

    foreach (companyTables() as $table => $model) {
        if (in_array($table, $acrossCompanies, true)) {
            continue;
        }

        if ($model === null || ! in_array(BelongsToCompany::class, class_uses_recursive($model), true)) {
            $unscoped[] = $table.' ('.($model ?? 'no model').')';
        }
    }

    expect($unscoped)->toBe([]);
});

it('filters raw queries on company tables by company', function () {
    $tables = array_keys(companyTables());
    $unfiltered = [];

    foreach ([...File::allFiles(app_path()), ...File::allFiles(base_path('routes'))] as $file) {
        preg_match_all("/DB::table\\(\\s*'([a-z_]+)'\\s*\\)(.*?);/s", $file->getContents(), $matches, PREG_SET_ORDER);

        foreach ($matches as [, $table, $query]) {
            if (in_array($table, $tables, true) && ! str_contains($query, 'company_id')) {
                $unfiltered[] = $file->getFilename().": DB::table('{$table}')";
            }
        }
    }

    expect($unfiltered)->toBe([]);
});
