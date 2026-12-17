<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Invitation;
use App\Domain\Companies\Notifications\CompanyInvitation;
use App\Models\User;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

it('emails an invitation that is valid for 7 days', function () {
    Notification::fake();
    [$owner, $company] = memberOf();

    $this->actingAs($owner)
        ->post(route('invitations.store', $company), ['email' => 'Sara@Example.com', 'role' => 'manager'])
        ->assertSessionHasNoErrors();

    $invitation = Invitation::withoutGlobalScopes()->sole();

    expect($invitation->email)->toBe('sara@example.com')
        ->and($invitation->role)->toBe(CompanyRole::Manager)
        ->and($invitation->expires_at->between(now()->addDays(7)->subMinute(), now()->addDays(7)->addMinute()))->toBeTrue();

    Notification::assertSentTo(new AnonymousNotifiable, CompanyInvitation::class,
        fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'sara@example.com');
});

it('renews a pending invitation instead of sending a second one', function () {
    Notification::fake();
    [$owner, $company] = memberOf();

    $this->actingAs($owner)->post(route('invitations.store', $company), ['email' => 'a@example.com', 'role' => 'member']);
    $this->actingAs($owner)->post(route('invitations.store', $company), ['email' => 'a@example.com', 'role' => 'guest']);

    expect(Invitation::withoutGlobalScopes()->count())->toBe(1)
        ->and(Invitation::withoutGlobalScopes()->first()->role)->toBe(CompanyRole::Guest);
    Notification::assertSentTimes(CompanyInvitation::class, 2);
});

it('does not invite people who are already members', function () {
    [$owner, $company] = memberOf();
    [$member] = memberOf($company, CompanyRole::Member);

    $this->actingAs($owner)
        ->post(route('invitations.store', $company), ['email' => $member->email, 'role' => 'member'])
        ->assertSessionHasErrors('email');
});

it('counts pending invitations against the member limit', function () {
    Notification::fake();
    [$owner, $company] = memberOf();
    $company->forceFill(['limit_overrides' => ['max_members' => 2]])->save();

    $this->actingAs($owner)->post(route('invitations.store', $company), ['email' => 'one@example.com', 'role' => 'member'])
        ->assertSessionHasNoErrors();
    $this->actingAs($owner)->post(route('invitations.store', $company), ['email' => 'two@example.com', 'role' => 'member'])
        ->assertSessionHasErrors('email');
});

it('lets the invited person join with the link', function () {
    [, $company] = memberOf();
    $user = User::factory()->create(['email' => 'new@example.com']);
    Invitation::factory()->for($company)->withToken('secret-token')->create(['email' => 'new@example.com', 'role' => 'guest']);

    $this->actingAs($user)
        ->get(route('invitations.show', 'secret-token'))
        ->assertInertia(fn ($page) => $page
            ->component('invitations/show')
            ->where('invitation.status', 'pending')
            ->where('invitation.emailMatches', true));

    $this->actingAs($user)
        ->post(route('invitations.accept', 'secret-token'))
        ->assertRedirect(route('company.dashboard', $company));

    expect($company->membershipFor($user)->role)->toBe(CompanyRole::Guest)
        ->and(Invitation::withoutGlobalScopes()->first()->accepted_at)->not->toBeNull();
});

it('shows the invitation to guests and brings them back after signing in', function () {
    [, $company] = memberOf();
    Invitation::factory()->for($company)->withToken('tok')->create(['email' => 'x@example.com']);

    $this->get(route('invitations.show', 'tok'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('invitation.company.name', $company->name));

    expect(session('url.intended'))->toBe(route('invitations.show', 'tok'));
});

it('refuses invitations for another email, expired or already used', function () {
    [, $company] = memberOf();
    $user = User::factory()->create(['email' => 'me@example.com']);

    Invitation::factory()->for($company)->withToken('other')->create(['email' => 'someone@example.com']);
    Invitation::factory()->for($company)->withToken('old')->expired()->create(['email' => 'me@example.com']);
    Invitation::factory()->for($company)->withToken('used')->create(['email' => 'me@example.com', 'accepted_at' => now()]);

    foreach (['other', 'old', 'used'] as $token) {
        $this->actingAs($user)->post(route('invitations.accept', $token))->assertSessionHasErrors('invitation');
    }

    expect($company->membershipFor($user))->toBeNull();
});

it('accepts a pending invitation from onboarding', function () {
    [, $company] = memberOf();
    $user = User::factory()->create();
    $invitation = Invitation::factory()->for($company)->create(['email' => $user->email]);
    $notMine = Invitation::factory()->for($company)->create();

    $this->actingAs($user)->post(route('invitations.accept-pending', $notMine->id))->assertNotFound();
    $this->actingAs($user)->post(route('invitations.accept-pending', $invitation->id))
        ->assertRedirect(route('company.dashboard', $company));
});

it('lets an admin revoke an invitation', function () {
    [$admin, $company] = memberOf(role: CompanyRole::Admin);
    $invitation = Invitation::factory()->for($company)->create();

    $this->actingAs($admin)->delete(route('invitations.destroy', [$company, $invitation]))->assertRedirect();

    expect(Invitation::withoutGlobalScopes()->count())->toBe(0);
});

it('limits how many invitations one person can send', function () {
    Notification::fake();
    config(['taskora.rate_limits.invitations_per_hour' => 2]);
    [$owner, $company] = memberOf();

    foreach (['a', 'b'] as $n) {
        $this->actingAs($owner)->post(route('invitations.store', $company), ['email' => "$n@example.com", 'role' => 'member']);
    }

    $this->actingAs($owner)
        ->post(route('invitations.store', $company), ['email' => 'c@example.com', 'role' => 'member'])
        ->assertTooManyRequests();
});
