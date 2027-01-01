<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Files\Actions\CreateFolder;
use App\Domain\Files\Actions\UploadFile;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\Folder;
use App\Domain\Files\Support\FileAccess;
use App\Domain\Files\Support\FolderRoots;
use App\Domain\Projects\Actions\CreateProject;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Actions\CreateTask;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
    ->in('Feature/Api', 'Feature/Localization', 'Feature/Domain', 'Feature/Companies', 'Feature/Identity', 'Feature/Projects', 'Feature/Time', 'Feature/Files', 'Feature/Meetings', 'Feature/Security', 'Feature/Chat', 'Feature/Collaboration', 'Feature/Calendar', 'Feature/Sprints', 'Feature/Reports', 'Feature/Clients', 'Feature/Erp', 'Feature/GitHub', 'Feature/Performance', 'Feature/Site', 'Feature/Platform', 'Feature/Import', 'Feature/Intake', 'Feature/Assets', 'Feature/Handbook', 'Feature/Hiring', 'Feature/Market', 'Feature/Requests', 'Feature/People', 'Feature/Search');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * A user who belongs to a (new) company with the given role.
 *
 * @return array{0: User, 1: Company}
 */
function memberOf(?Company $company = null, CompanyRole $role = CompanyRole::Owner): array
{
    $user = User::factory()->create();
    $company ??= Company::factory()->create();

    $company->memberships()->create([
        'user_id' => $user->id,
        'role' => $role,
        'status' => 'active',
        'joined_at' => now(),
    ]);

    return [$user, $company];
}

/**
 * Adds an existing user to a company with the given role.
 */
function joinCompany(User $user, Company $company, CompanyRole $role = CompanyRole::Member): User
{
    $company->memberships()->create([
        'user_id' => $user->id,
        'role' => $role,
        'status' => 'active',
        'joined_at' => now(),
    ]);

    return $user;
}

/**
 * A project made the way the app makes it (default statuses, creator as
 * Lead), inside its company.
 *
 * @param  array<string, mixed>  $data
 */
function makeProject(Company $company, User $creator, array $data = []): Project
{
    return app(CurrentCompany::class)->runAs($company, fn () => app(CreateProject::class)->handle($company, $creator, [
        'name' => 'Vortex',
        'key' => 'VTX',
        ...$data,
    ]));
}

/**
 * @param  array<string, mixed>  $data
 */
function makeTask(Project $project, User $creator, array $data = []): Task
{
    $company = $project->company;

    return app(CurrentCompany::class)->runAs($company, fn () => app(CreateTask::class)->handle($project, $creator, [
        'title' => 'Build the thing',
        ...$data,
    ]));
}

/**
 * Adds a company member to a project with the given project role.
 */
function addToProject(Project $project, User $user, ProjectRole $role = ProjectRole::Member): User
{
    $project->members()->attach($user->id, ['role' => $role->value]);

    return $user;
}

/**
 * Headers for an API call inside a company.
 *
 * @return array<string, string>
 */
function companyHeaders(Company $company): array
{
    return ['X-Company' => $company->slug, 'Accept' => 'application/json'];
}

/**
 * Runs a callback inside a company, the way a request would.
 *
 * @template T
 *
 * @param  callable(): T  $callback
 * @return T
 */
function inCompany(Company $company, callable $callback): mixed
{
    return app(CurrentCompany::class)->runAs($company, $callback);
}

function companyRoot(Company $company): Folder
{
    return inCompany($company, fn () => app(FolderRoots::class)->company($company));
}

function subfolder(Folder $parent, User $by, string $name = 'Contracts'): Folder
{
    return inCompany($parent->company, fn () => app(CreateFolder::class)->handle($parent, $by, $name));
}

function upload(Folder $folder, User $by, string $name = 'brief.pdf', string $content = 'hello', ?int $taskId = null): File
{
    return inCompany($folder->company, fn () => app(UploadFile::class)->handle(
        $folder,
        $by,
        UploadedFile::fake()->createWithContent($name, $content),
        $taskId,
    ));
}

/**
 * A user's access level on a folder or file, worked out afresh.
 */
function levelOf(User $user, Folder|File $item): ?string
{
    app(FileAccess::class)->flush();

    return inCompany($item->company, fn () => app(FileAccess::class)->levelFor($user, $item)?->value);
}

/**
 * The entries of a ZIP, by name.
 *
 * @return array<string, string>
 */
function zipEntries(string $bytes): array
{
    $path = tempnam(sys_get_temp_dir(), 'zip');
    file_put_contents($path, $bytes);
    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();
    $entries = [];

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);
        $entries[$name] = (string) $zip->getFromIndex($i);
    }

    $zip->close();
    unlink($path);

    return $entries;
}
