<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Identity\Enums\SecurityEventType;
use App\Domain\Identity\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;

/*
| H10: what happened to each account (sign-ins, failed ones, lockouts,
| device tokens, password changes), and each company's audit log, which
| only its Owners and Admins read.
*/

const CHROME_ON_WINDOWS = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

/**
 * @return list<string>
 */
function eventsOf(User $user): array
{
    return SecurityEvent::query()->where('user_id', $user->id)->orderBy('id')->get()
        ->map(fn (SecurityEvent $event) => $event->event->value)
        ->all();
}

function memberRow(Company $company, User $user): Membership
{
    return Membership::query()->where('company_id', $company->id)->where('user_id', $user->id)->sole();
}

it('writes down sign-ins and failed ones, with the browser and address', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong']);
    $this->post(route('login.store'), ['email' => 'nobody@example.com', 'password' => 'wrong']);
    $this->withHeader('User-Agent', CHROME_ON_WINDOWS)
        ->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect();

    expect(eventsOf($user))->toBe(['sign_in_failed', 'signed_in'])
        ->and(SecurityEvent::query()->whereNull('user_id')->sole()->email)->toBe('nobody@example.com');

    $signIn = SecurityEvent::query()->where('event', SecurityEventType::SignedIn)->sole();
    expect($signIn->ip)->toBe('127.0.0.1')
        ->and($signIn->user_agent)->toBe(CHROME_ON_WINDOWS);
});

it('writes a lockout down once when someone keeps guessing', function () {
    $user = User::factory()->create();

    foreach (range(1, 7) as $try) {
        $response = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong']);
    }

    $response->assertStatus(429);
    expect(eventsOf($user))->toBe([...array_fill(0, 5, 'sign_in_failed'), 'locked_out']);
});

it('writes down device tokens and password changes', function () {
    $user = User::factory()->create();
    $login = ['email' => $user->email, 'password' => 'password', 'device_name' => 'Pixel 9'];

    $token = $this->postJson(route('api.v1.auth.token.store'), $login)->assertCreated()->json('token');
    $this->withToken($token)->deleteJson(route('api.v1.auth.token.destroy'))->assertNoContent();
    $this->flushHeaders();
    $this->postJson(route('api.v1.auth.token.store'), [...$login, 'password' => 'nope'])->assertUnprocessable();

    $this->actingAs($user)->put(route('user-password.update'), [
        'current_password' => 'password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertSessionHasNoErrors();

    expect(eventsOf($user))->toBe(['token_created', 'token_revoked', 'sign_in_failed', 'password_changed'])
        ->and(SecurityEvent::query()->where('event', SecurityEventType::TokenCreated)->sole()->data)->toBe(['device' => 'Pixel 9'])
        ->and(SecurityEvent::query()->where('event', SecurityEventType::SignInFailed)->sole()->data)->toBe(['via' => 'api']);
});

it('shows people their own recent activity on the security page', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $this->withHeader('User-Agent', CHROME_ON_WINDOWS)->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $this->post(route('logout'));
    $this->post(route('login.store'), ['email' => $other->email, 'password' => 'wrong']);

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertInertia(fn ($page) => $page
            ->has('activity', 1)
            ->where('activity.0.event', 'signed_in')
            ->where('activity.0.device', 'Chrome · Windows')
            ->where('activity.0.ip', '127.0.0.1'));
});

it('forgets account events after the kept days', function () {
    $user = User::factory()->create();
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    SecurityEvent::query()->update(['created_at' => now()->subDays(181)]);
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong']);

    Artisan::call('model:prune', ['--model' => [SecurityEvent::class]]);

    expect(eventsOf($user))->toBe(['sign_in_failed']);
});

it('keeps an audit log of roles, removals, the handover, deleted projects and shares', function () {
    [$owner, $company] = memberOf();
    $admin = joinCompany(User::factory()->create(['locale' => 'en']), $company, CompanyRole::Admin);
    $member = joinCompany(User::factory()->create(), $company);
    $leaver = joinCompany(User::factory()->create(), $company);
    $project = makeProject($company, $owner);
    $folder = subfolder(companyRoot($company), $owner);

    $this->actingAs($owner)->patch(route('members.update', [$company, memberRow($company, $member)]), ['role' => 'manager'])->assertSessionHasNoErrors();
    $this->actingAs($owner)->delete(route('members.destroy', [$company, memberRow($company, $leaver)]))->assertSessionHasNoErrors();
    $this->actingAs($owner)->post(route('files.shares.store', [$company, 'folder', $folder->id]), ['user_id' => $member->id, 'level' => 'edit'])->assertSessionHasNoErrors();
    $this->actingAs($owner)->delete(route('projects.destroy', [$company, $project]))->assertRedirect();
    $this->actingAs($owner)->post(route('members.transfer', [$company, memberRow($company, $admin)]))->assertSessionHasNoErrors();

    expect(AuditLog::withoutGlobalScopes()->where('company_id', $company->id)->orderBy('id')->pluck('action')->all())
        ->toBe(['member.role_changed', 'member.removed', 'files.shared', 'project.deleted', 'company.ownership_transferred']);

    $this->actingAs($admin)->get(route('audit.index', $company))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('companies/audit')
            ->has('entries.data', 5)
            ->where('entries.data.0.label', 'Handed over the company')
            ->where('entries.data.0.details', "From {$owner->name} to {$admin->name}")
            ->where('entries.data.0.person.id', $owner->id)
            ->where('entries.data.1.details', "{$project->name} ({$project->key})")
            ->where('entries.data.2.details', "“Contracts” with {$member->name}, Can edit")
            ->where('entries.data.3.details', "{$leaver->name} (Member)")
            ->where('entries.data.4.details', "{$member->name}: Member to Manager")
            ->where('entries.data.4.ip', '127.0.0.1'));

    $this->actingAs($admin)->get(route('audit.index', [$company, 'action' => 'member.removed']))
        ->assertInertia(fn ($page) => $page
            ->has('entries.data', 1)
            ->where('entries.data.0.label', 'Removed a member'));

    $csv = $this->actingAs($admin)->get(route('audit.export', $company))->assertOk()->streamedContent();
    expect($csv)->toContain('Deleted a project')
        ->and(substr_count($csv, "\n"))->toBe(6);

    $this->actingAs($member)->get(route('audit.index', $company))->assertForbidden();
    $this->actingAs($member)->get(route('audit.export', $company))->assertForbidden();
});

it('keeps each company’s audit log to itself', function () {
    [$owner, $company] = memberOf();
    [$otherOwner, $other] = memberOf();
    $theirs = makeProject($other, $otherOwner);
    $this->actingAs($otherOwner)->delete(route('projects.destroy', [$other, $theirs]))->assertRedirect();

    $this->actingAs($owner)->get(route('audit.index', $company))
        ->assertInertia(fn ($page) => $page->has('entries.data', 0)->where('actions', []));
    $this->actingAs($owner)->get(route('audit.index', $other))->assertNotFound();
});
