<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Notifications\CompanyDeletionScheduled;
use App\Domain\Identity\Notifications\AccountDeletionScheduled;
use App\Domain\Identity\Notifications\AccountExportReady;
use App\Models\User;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
| T-603: deleting a company or an account closes it at once and erases it
| 14 days later; until then it can be undone. And anyone can take a copy
| of their own data.
*/

beforeEach(function () {
    Storage::fake('local');
});

it('closes a deleted company and lets its Owners restore it for 14 days', function () {
    Notification::fake();
    [$owner, $company] = memberOf();
    $coOwner = joinCompany(User::factory()->create(), $company, CompanyRole::Owner);
    $admin = joinCompany(User::factory()->create(), $company, CompanyRole::Admin);
    upload(companyRoot($company), $owner, 'plan.pdf', 'the plan');

    $this->actingAs($owner)->delete(route('company.destroy', $company), ['name' => $company->name, 'password' => 'password'])
        ->assertRedirect(route('companies.deleted'));

    $trashed = Company::onlyTrashed()->findOrFail($company->id);
    expect($trashed->purge_at->isSameDay(now()->addDays(14)))->toBeTrue()
        ->and($trashed->deleted_by)->toBe($owner->id)
        ->and(Storage::disk('local')->allFiles('companies/'.$company->id))->toHaveCount(1);
    Notification::assertSentTo([$owner, $coOwner], CompanyDeletionScheduled::class);
    Notification::assertNotSentTo($admin, CompanyDeletionScheduled::class);

    // Closed for everyone.
    $this->actingAs($admin)->get(route('company.dashboard', $company->slug))->assertNotFound();

    // Its Owners see it, and only they can bring it back.
    $this->actingAs($coOwner)->get(route('companies.deleted'))
        ->assertInertia(fn (Assert $page) => $page->component('companies/deleted')->where('companies.0.id', $company->id));
    $this->actingAs($admin)->get(route('companies.deleted'))
        ->assertInertia(fn (Assert $page) => $page->has('companies', 0));
    $this->actingAs($admin)->post(route('companies.restore', $company->id))->assertNotFound();
    $this->actingAs($owner->fresh())->get(route('onboarding'))
        ->assertInertia(fn (Assert $page) => $page->where('deletedCompanies', 1));

    $this->actingAs($coOwner)->post(route('companies.restore', $company->id))
        ->assertRedirect(route('company.dashboard', $company->slug));

    expect(Company::query()->find($company->id)?->purge_at)->toBeNull();
    $this->actingAs($admin->fresh())->get(route('company.dashboard', $company->slug))->assertOk();
    $this->artisan('taskora:purge-deleted');
    expect(Company::query()->find($company->id))->not->toBeNull();
});

it('erases a deleted company only once its 14 days are over', function () {
    [$owner, $company] = memberOf();
    upload(companyRoot($company), $owner, 'plan.pdf', 'the plan');
    $this->actingAs($owner)->delete(route('company.destroy', $company), ['name' => $company->name, 'password' => 'password']);

    $this->travel(13)->days();
    $this->artisan('taskora:purge-deleted')->assertSuccessful();
    expect(Company::withTrashed()->find($company->id))->not->toBeNull();

    $this->travel(2)->days();
    $this->actingAs($owner->fresh())->post(route('companies.restore', $company->id))->assertNotFound();
    $this->artisan('taskora:purge-deleted')->assertSuccessful();

    expect(Company::withTrashed()->find($company->id))->toBeNull()
        ->and(Storage::disk('local')->allFiles('companies/'.$company->id))->toBe([]);
});

it('keeps a deleted account for 14 days, and signing in lets its person keep it', function () {
    Notification::fake();
    [$user, $alone] = memberOf();
    [$owner, $shared] = memberOf();
    joinCompany($user, $shared);
    $user->createToken('Pixel 9');

    $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertRedirect('/')
        ->assertInertiaFlash('toast');
    $this->assertGuest('web');

    $user->refresh();
    expect($user->isLeaving())->toBeTrue()
        ->and($user->tokens()->count())->toBe(0)
        ->and($user->routeNotificationForMail())->toBeNull()
        ->and(Company::onlyTrashed()->find($alone->id)?->deleted_with_account)->toBeTrue()
        ->and(Membership::query()->where('company_id', $shared->id)->where('user_id', $user->id)->exists())->toBeTrue();
    Notification::assertSentOnDemand(AccountDeletionScheduled::class, fn ($n, $channels, AnonymousNotifiable $to) => $to->routes['mail'] === $user->email);

    // The app can't sign in to it; the web shows only the way back.
    $this->postJson(route('api.v1.auth.token.store'), ['email' => $user->email, 'password' => 'password', 'device_name' => 'Pixel 9'])
        ->assertUnprocessable()->assertJsonValidationErrors('email');
    $this->actingAs($user)->get(route('company.dashboard', $shared->slug))->assertRedirect(route('account.leaving'));
    $this->actingAs($user)->get(route('account.leaving'))
        ->assertInertia(fn (Assert $page) => $page->component('auth/account-leaving')->has('deletesAt'));

    $this->actingAs($user)->post(route('account.keep'))->assertRedirect(route('dashboard'));

    expect($user->fresh()->deletes_at)->toBeNull()
        ->and(Company::query()->find($alone->id))->not->toBeNull();
    $this->actingAs($user->fresh())->get(route('company.dashboard', $shared->slug))->assertOk();
});

it('waits to erase an account whose person became the only Owner of a busy company', function () {
    [$user, $company] = memberOf();
    $other = joinCompany(User::factory()->create(), $company, CompanyRole::Owner);
    joinCompany(User::factory()->create(), $company);

    $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect('/');
    Membership::query()->where('company_id', $company->id)->where('user_id', $other->id)->update(['role' => CompanyRole::Member->value]);

    $this->travel(15)->days();
    $this->artisan('taskora:purge-deleted')->assertSuccessful();

    expect($user->fresh()->anonymized_at)->toBeNull()
        ->and(Company::query()->find($company->id))->not->toBeNull();
});

it('sends people a copy of their own data, as JSON and CSV', function () {
    Notification::fake();
    [$user, $company] = memberOf();
    $company->forceFill(['name' => 'شركة النيل'])->save();
    $project = makeProject($company, $user, ['key' => 'WEB']);
    $task = makeTask($project, $user, ['title' => 'Ship the export']);
    $this->actingAs($user)->post(route('time.entries.store', $company), ['task_id' => $task->id, 'spent_on' => now()->toDateString(), 'minutes' => 45])
        ->assertSessionHasNoErrors();
    $stranger = User::factory()->create();

    $this->actingAs($user)->post(route('profile.export'))->assertInertiaFlash('toast');

    $link = null;
    Notification::assertSentTo($user, AccountExportReady::class, function (AccountExportReady $n) use (&$link) {
        $link = $n->link;

        return true;
    });

    $this->actingAs($stranger)->get($link)->assertNotFound();
    $zip = zipEntries($this->actingAs($user)->get($link)->assertOk()->streamedContent());

    expect($zip)->toHaveKeys(['README.txt', 'profile.json', 'companies.csv', 'time_entries.json', 'time_entries.csv', 'tasks.csv', 'account_history.json'])
        ->and(json_decode($zip['profile.json'], true))->toMatchArray(['email' => $user->email, 'two_factor' => false])
        ->and($zip['profile.json'])->not->toContain('password')
        ->and($zip['companies.csv'])->toContain('شركة النيل')
        ->and($zip['time_entries.csv'])->toStartWith("\u{FEFF}company,project,task,task_title,date,minutes")
        ->and(json_decode($zip['time_entries.json'], true)[0])->toMatchArray(['task' => 'WEB-'.$task->number, 'minutes' => 45])
        ->and($zip['tasks.csv'])->toContain('Ship the export')
        ->and(json_decode($zip['tasks.json'], true)[0])->toMatchArray(['task' => 'WEB-'.$task->number, 'created_by_me' => 1, 'assigned_to_me' => 0]);

    $this->travel(49)->hours();
    $this->actingAs($user)->get($link)->assertForbidden();
});
