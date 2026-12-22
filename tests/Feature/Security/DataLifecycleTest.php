<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Notifications\CompanyExportReady;
use App\Domain\Files\Models\File;
use App\Domain\Files\Support\FolderRoots;
use App\Domain\Tasks\Models\Task;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/*
| H16: deleting a company takes its files off the disk, deleting an
| account deals with the companies it owns and keeps what it did in the
| others, and an Owner can take all the company's data away as a ZIP.
*/

beforeEach(function () {
    Storage::fake('local');
});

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

it('deletes a company with its files, for everyone, once the Owner types its name', function () {
    [$owner, $company] = memberOf();
    $admin = joinCompany(User::factory()->create(), $company, CompanyRole::Admin);
    $project = makeProject($company, $owner);
    $parent = makeTask($project, $owner);
    makeTask($project, $owner, ['title' => 'A step', 'parent_id' => $parent->id]);
    upload(companyRoot($company), $owner, 'plan.pdf', 'the plan');
    expect(Storage::disk('local')->allFiles('companies/'.$company->id))->toHaveCount(1);

    $this->actingAs($admin)->delete(route('company.destroy', $company), ['name' => $company->name, 'password' => 'password'])->assertForbidden();
    $this->actingAs($owner)->delete(route('company.destroy', $company), ['name' => 'Something else', 'password' => 'password'])
        ->assertSessionHasErrors('name');
    $this->actingAs($owner)->delete(route('company.destroy', $company), ['name' => $company->name, 'password' => 'wrong'])
        ->assertSessionHasErrors('password');

    $this->actingAs($owner)->delete(route('company.destroy', $company), ['name' => $company->name, 'password' => 'password'])
        ->assertRedirect(route('dashboard'));

    expect(Company::withTrashed()->find($company->id))->toBeNull()
        ->and(Storage::disk('local')->allFiles('companies/'.$company->id))->toBe([])
        ->and(Task::withoutGlobalScopes()->where('company_id', $company->id)->count())->toBe(0)
        ->and(File::withoutGlobalScopes()->where('company_id', $company->id)->count())->toBe(0)
        ->and(Membership::query()->where('company_id', $company->id)->count())->toBe(0)
        ->and($owner->refresh()->current_company_id)->toBeNull();
});

it('exports a company’s data for its Owner, without chat, My files or restricted folders', function () {
    Notification::fake();
    [$owner, $company] = memberOf();
    $company->forceFill(['name' => 'Acme'])->save();
    $admin = joinCompany(User::factory()->create(), $company, CompanyRole::Admin);
    $project = makeProject($company, $owner);
    makeTask($project, $owner, ['title' => 'Ship the export']);
    $root = companyRoot($company);
    upload($root, $owner, 'plan.pdf', 'the plan');
    $locked = subfolder($root, $owner, 'HR');
    upload($locked, $owner, 'salaries.xlsx', 'secret numbers');
    inCompany($company, fn () => $locked->forceFill(['restricted' => true])->save());
    $mine = inCompany($company, fn () => app(FolderRoots::class)->personal($company, $admin));
    upload($mine, $admin, 'notes.txt', 'my own notes');

    $this->actingAs($admin)->post(route('company.export', $company))->assertForbidden();
    $this->actingAs($owner)->post(route('company.export', $company))->assertSessionHasNoErrors();

    $link = null;
    Notification::assertSentTo($owner, CompanyExportReady::class, function (CompanyExportReady $n) use (&$link) {
        $link = $n->link;

        return true;
    });
    expect(AuditLog::withoutGlobalScopes()->where('company_id', $company->id)->pluck('action')->all())->toContain('company.exported');

    $this->actingAs($admin)->get($link)->assertForbidden();
    $zip = zipEntries($this->actingAs($owner)->get($link)->assertOk()->streamedContent());

    expect($zip)->toHaveKeys(['README.txt', 'company.json', 'people.json', 'files.json', 'data/tasks.json', 'data/company_user.json', 'data/task_user.json'])
        ->and($zip['data/tasks.json'])->toContain('Ship the export')
        ->and($zip['files/Acme/plan.pdf'] ?? null)->toBe('the plan')
        ->and(implode("\n", array_keys($zip)))->not->toContain('salaries')
        ->and(implode("\n", array_keys($zip)))->not->toContain('notes.txt')
        ->and(json_decode($zip['people.json'], true))->toContain(['id' => $owner->id, 'name' => $owner->name, 'email' => $owner->email]);

    $this->actingAs($owner)->get(str_replace('signature=', 'signature=x', $link))->assertForbidden();
    $this->travel(49)->hours();
    $this->actingAs($owner)->get($link)->assertForbidden();
});

it('deletes an account, its lone company and its personal data, but keeps its work in other companies', function () {
    [$owner, $company] = memberOf();
    $user = joinCompany(User::factory()->create(), $company);
    $project = makeProject($company, $owner);
    addToProject($project, $user);
    $task = makeTask($project, $owner);
    $this->actingAs($user)->post(route('time.entries.store', $company), ['task_id' => $task->id, 'spent_on' => now()->toDateString(), 'minutes' => 45])
        ->assertSessionHasNoErrors();

    [, $alone] = memberOf(null);
    Membership::query()->where('company_id', $alone->id)->update(['user_id' => $user->id]);
    upload(companyRoot($alone), $user, 'mine.pdf', 'only mine');
    $user->createToken('Pixel 9');

    $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect('/');

    $user->refresh();
    expect($user->anonymized_at)->not->toBeNull()
        ->and($user->email)->toBe('deleted-'.$user->id.'@deleted.invalid')
        ->and($user->password)->toBeNull()
        ->and($user->tokens()->count())->toBe(0)
        ->and(Company::withTrashed()->find($alone->id))->toBeNull()
        ->and(Storage::disk('local')->allFiles('companies/'.$alone->id))->toBe([])
        ->and(Membership::query()->where('company_id', $company->id)->where('user_id', $user->id)->exists())->toBeFalse()
        ->and((int) TimeEntry::withoutGlobalScopes()->where('user_id', $user->id)->sum('duration_seconds'))->toBe(45 * 60);
    $this->assertGuest();
});

it('keeps the account while it alone owns a company others work in', function () {
    [$owner, $company] = memberOf();
    joinCompany(User::factory()->create(), $company);

    $this->actingAs($owner)->from(route('profile.edit'))->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasErrors(['password' => __('identity.delete_owned_companies', ['companies' => $company->name])]);

    expect($owner->refresh()->anonymized_at)->toBeNull()
        ->and(Company::query()->find($company->id))->not->toBeNull();
});
