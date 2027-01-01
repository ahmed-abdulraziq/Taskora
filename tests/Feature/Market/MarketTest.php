<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\UsageLimits;
use App\Domain\Erp\Actions\ManageErp;
use App\Domain\Erp\Models\ErpSettings;
use App\Domain\Erp\Models\Expense;
use App\Domain\Identity\Actions\DeleteAccount;
use App\Domain\Market\Models\FreelancerProfile;
use App\Domain\Market\Models\MarketAgreement;
use App\Domain\Market\Models\MarketOffer;
use App\Domain\Market\Models\MarketProject;
use App\Domain\Market\Models\MarketReport;
use App\Domain\Market\Notifications\MarketNotice;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    Notification::fake();
    Storage::fake(config('taskora.files.disk'));
    [$this->owner, $this->company] = memberOf();
    $this->freelancer = freelancer();
});

function freelancer(array $with = []): User
{
    $user = User::factory()->create();
    test()->actingAs($user)->put(route('freelance.profile.update'), [
        'headline' => 'Laravel developer', 'specialty' => 'development', 'skills' => ['PHP', 'php', ' Laravel '], 'bio' => 'I build things.',
        'works' => [['title' => 'A shop', 'url' => 'https://example.test']], 'published' => true, 'available' => true, ...$with,
    ])->assertSessionHasNoErrors();

    return $user;
}

function postedWork(array $with = []): MarketProject
{
    test()->actingAs(test()->owner)->post(route('market.store', test()->company), [
        'title' => 'Build a shop', 'description' => 'A shop in Arabic.', 'specialty' => 'development', 'skills' => ['متجر'],
        'budget_min' => 1000, 'budget_max' => 2000, 'currency' => 'SAR', 'days' => 20, 'closes_on' => now()->addWeek()->toDateString(), ...$with,
    ])->assertSessionHasNoErrors();

    return MarketProject::withoutGlobalScopes()->latest('id')->firstOrFail();
}

function offerOn(MarketProject $project, User $user)
{
    return test()->actingAs($user)->post(route('freelance.offers.store', $project->id), ['amount' => 1500, 'days' => 15, 'message' => 'I have built five shops like this one.']);
}

function sentOffer(MarketProject $project, User $user): MarketOffer
{
    offerOn($project, $user)->assertSessionHasNoErrors();

    return MarketOffer::withoutGlobalScopes()->where('market_project_id', $project->id)->where('user_id', $user->id)->firstOrFail();
}

function market(string $name, MarketOffer $offer): string
{
    return route('market.offers.'.$name, [test()->company, $offer->market_project_id, $offer->id]);
}

function proposed(MarketOffer $offer, array $with = []): MarketAgreement
{
    test()->actingAs(test()->owner)->put(market('propose', $offer), [
        'amount' => 1400, 'deliverables' => 'The shop, online.', 'due_on' => now()->addDays(15)->toDateString(), ...$with,
    ])->assertSessionHasNoErrors();

    return MarketAgreement::withoutGlobalScopes()->latest('id')->firstOrFail();
}

/** An offer whose work has started. */
function startedWork(array $terms = []): array
{
    $offer = sentOffer(postedWork(), test()->freelancer);
    proposed($offer, $terms);
    test()->actingAs(test()->freelancer)->post(route('freelance.offers.accept', $offer->id), ['revision' => 1])->assertSessionHasNoErrors();

    return [$offer, MarketAgreement::withoutGlobalScopes()->latest('id')->firstOrFail()];
}

function agreementOf(MarketOffer $offer): MarketAgreement
{
    return MarketAgreement::withoutGlobalScopes()->where('market_offer_id', $offer->id)->latest('id')->firstOrFail();
}

it('shows projects and freelancers to anyone, and nothing private of them', function () {
    $open = postedWork();
    postedWork(['title' => 'Draw a logo', 'specialty' => 'design']);
    $closed = postedWork(['title' => 'Closed one']);
    $this->post(route('market.status', [$this->company, $closed->id]), ['open' => false])->assertSessionHasNoErrors();
    freelancer(['published' => false]);
    auth()->logout();

    $this->get(route('freelance.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('freelance/index')->has('projects.data', 2)->missing('projects.data.0.created_by')->where('projects.data.0.company.name', $this->company->name));
    // Arabic words are found in the skills.
    $this->get(route('freelance.index', ['q' => 'متجر shop', 'specialty' => 'development']))->assertInertia(fn (AssertableInertia $page) => $page->has('projects.data', 1)->where('projects.data.0.id', $open->id));
    $this->get(route('freelance.projects.show', $open->id))->assertOk()->assertSee('<meta name="description" content="A shop in Arabic.">', false)
        ->assertInertia(fn (AssertableInertia $page) => $page->where('blocked', 'sign_in')->where('mine', null));
    $this->get(route('freelance.projects.show', $closed->id))->assertOk()->assertSee('noindex');

    $slug = FreelancerProfile::query()->where('user_id', $this->freelancer->id)->value('slug');
    $this->get(route('freelance.people.index'))->assertInertia(fn (AssertableInertia $page) => $page->has('people.data', 1)->where('people.data.0.skills', ['PHP', 'Laravel']));
    $this->get(route('freelance.people.show', $slug))->assertOk()->assertDontSee($this->freelancer->email);
    $this->get('/sitemap.xml')->assertSee('/freelance/people/'.$slug)->assertSee('/freelance/projects/'.$open->id)->assertDontSee('/freelance/projects/'.$closed->id);

    // What's taken away from the platform goes from here too.
    $this->freelancer->forceFill(['suspended_at' => now()])->save();
    $this->company->forceFill(['suspended_at' => now()])->save();
    $this->get(route('freelance.people.show', $slug))->assertNotFound();
    $this->get(route('freelance.projects.show', $open->id))->assertNotFound();
});

it('is closed to everyone but platform admins until it opens', function () {
    config(['taskora.market.open' => false]);
    $this->actingAs($this->owner)->get(route('market.index', $this->company))->assertNotFound();
    auth()->logout();
    $this->get(route('freelance.index'))->assertNotFound();
    $this->get('/sitemap.xml')->assertOk()->assertDontSee('freelance');
    $this->owner->forceFill(['super_admin_at' => now()])->save();
    $this->actingAs($this->owner->fresh())->get(route('freelance.index'))->assertOk();
});

it('takes one offer from each freelancer, and only from freelancers', function () {
    $project = postedWork();
    offerOn($project, $this->owner)->assertSessionHasErrors('offer');
    offerOn($project, User::factory()->create())->assertSessionHasErrors('offer');
    offerOn($project, freelancer(['published' => false]))->assertSessionHasErrors('offer');

    $offer = sentOffer($project, $this->freelancer);
    Notification::assertSentTo($this->owner, MarketNotice::class, fn (MarketNotice $mail) => $mail->key === 'offer');
    offerOn($project, $this->freelancer)->assertSessionHasNoErrors();
    expect(MarketOffer::withoutGlobalScopes()->count())->toBe(1);

    $this->delete(route('freelance.offers.destroy', $offer->id))->assertRedirect(route('freelance.my'));
    expect($offer->fresh()->status->value)->toBe('withdrawn');
    sentOffer($project, $this->freelancer);

    $this->actingAs($this->owner)->post(market('decline', $offer))->assertSessionHasNoErrors();
    offerOn($project, $this->freelancer)->assertSessionHasErrors('offer');

    $this->travel(10)->days();
    offerOn($project, freelancer())->assertSessionHasErrors('offer');
});

it('keeps an offer, its messages and its files between its two sides', function () {
    $offer = sentOffer(postedWork(), $this->freelancer);
    $this->post(route('freelance.offers.message', $offer->id), ['body' => 'Here are the details.', 'file' => UploadedFile::fake()->create('plan.pdf', 20, 'application/pdf')])->assertSessionHasNoErrors();
    $this->post(route('freelance.offers.message', $offer->id), ['body' => 'And one more thing.']);
    $this->post(route('freelance.offers.message', $offer->id), [])->assertSessionHasErrors('body');
    $this->post(route('freelance.offers.message', $offer->id), ['file' => UploadedFile::fake()->create('a.html', 1, 'text/html')])->assertSessionHasErrors('file');
    // A few in a row send one email.
    Notification::assertSentToTimes($this->owner, MarketNotice::class, 2);

    $message = $offer->messages()->withoutGlobalScopes()->whereNotNull('file_path')->sole();
    $file = ['kind' => 'messages', 'upload' => $message->id];
    $this->get(route('freelance.offers.file', ['offer' => $offer->id, ...$file]))->assertOk();
    expect(app(UsageLimits::class)->storageBytesUsed($this->company))->toBe(20 * 1024);

    $this->actingAs($this->owner)->get(market('show', $offer))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('market/offer')->has('messages', 2)->where('messages.0.mine', false)->missing('messages.0.file.path'));
    $this->get(market('show', $offer).'/files/messages/'.$message->id)->assertOk();
    $this->post(market('message', $offer), ['body' => 'Thanks.'])->assertSessionHasNoErrors();

    // Not another freelancer, another company, or a member without the permission.
    $other = freelancer();
    $this->actingAs($other)->get(route('freelance.offers.show', $offer->id))->assertNotFound();
    $this->get(route('freelance.offers.file', ['offer' => $offer->id, ...$file]))->assertNotFound();
    [$stranger, $theirs] = memberOf();
    $this->actingAs($stranger)->get(route('market.offers.show', [$theirs, $offer->market_project_id, $offer->id]))->assertNotFound();
    $member = joinCompany(User::factory()->create(), $this->company);
    $this->actingAs($member)->get(market('show', $offer))->assertForbidden();
    $this->get(route('market.index', $this->company))->assertForbidden();

    $this->actingAs($this->freelancer)->get(route('freelance.offers.show', $offer->id))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('messages.2.author', $this->company->name)->where('work_projects', []));
});

it('starts the work once the freelancer agrees to the terms they saw', function () {
    $project = postedWork();
    $offer = sentOffer($project, $this->freelancer);
    $second = sentOffer($project, $other = freelancer());
    proposed($offer);
    proposed($offer, ['amount' => 1300]);
    $this->put(market('propose', $second), ['amount' => 1, 'deliverables' => 'x', 'due_on' => now()->addDay()->toDateString()])->assertSessionHasErrors('offer');

    $accept = fn (int $revision) => $this->actingAs($this->freelancer)->post(route('freelance.offers.accept', $offer->id), ['revision' => $revision]);
    $accept(1)->assertSessionHasErrors('agreement');
    $accept(2)->assertSessionHasNoErrors();
    $accept(2)->assertSessionHasErrors('agreement');

    $agreement = agreementOf($offer);
    $member = Membership::query()->where('user_id', $this->freelancer->id)->sole();
    expect($agreement->status->value)->toBe('active')->and($agreement->amount)->toBe('1300.00')
        ->and($member->role)->toBe(CompanyRole::Guest)->and($member->via_market)->toBeTrue()
        // No seat taken.
        ->and(app(UsageLimits::class)->seatsUsed($this->company))->toBe(1);
    Notification::assertSentTo($other, MarketNotice::class, fn (MarketNotice $mail) => $mail->key === 'awarded');

    $work = Project::withoutGlobalScopes()->findOrFail($agreement->project_id);
    expect($work->name)->toBe('Build a shop')
        ->and(Task::withoutGlobalScopes()->where('project_id', $work->id)->sole()->description)->toBe('The shop, online.');
});

it('lets the freelancer work in that project alone, without running it', function () {
    $ours = makeProject($this->company, $this->owner);
    $private = makeProject($this->company, $this->owner, ['name' => 'Private', 'key' => 'PRV']);
    $colleague = addToProject($ours, joinCompany(User::factory()->create(), $this->company));
    $outside = joinCompany(User::factory()->create(), $this->company);
    [$offer, $agreement] = startedWork(['project_id' => $ours->id]);
    $task = makeTask($ours, $this->owner);

    $this->actingAs($this->freelancer);
    $this->get(route('projects.show', [$this->company, 'VTX']))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('can.edit', true)->where('can.plan', false)->where('can.manage', false));
    $this->get(route('projects.show', [$this->company, 'PRV']))->assertForbidden();
    $this->get(route('members.index', $this->company))->assertForbidden();
    $this->patch(route('tasks.update', [$this->company, $task]), ['title' => 'Built', 'assignee_ids' => [$colleague->id]])->assertSessionHasNoErrors();
    $this->patch(route('tasks.update', [$this->company, $task]), ['assignee_ids' => [$outside->id]])->assertSessionHasErrors('assignee_ids');
    $this->delete(route('tasks.destroy', [$this->company, $task]))->assertForbidden();
    $this->post(route('projects.milestones.store', [$this->company, $ours]), ['name' => 'M', 'due_on' => now()->addDay()->toDateString()])->assertForbidden();
    expect($this->freelancer->can('logTime', $task))->toBeFalse()->and($task->fresh()->title)->toBe('Built');

    // Another Guest of the same project still only reads.
    $client = addToProject($ours, joinCompany(User::factory()->create(), $this->company, CompanyRole::Guest));
    $this->actingAs($client)->patch(route('tasks.update', [$this->company, $task]), ['title' => 'No'])->assertForbidden();

    // Once it ends, so does everything.
    $this->actingAs($this->owner)->post(market('cancel', $offer), ['reason' => 'Plans changed.'])->assertSessionHasNoErrors();
    expect(Membership::query()->where('user_id', $this->freelancer->id)->exists())->toBeFalse()
        ->and($ours->members()->where('users.id', $this->freelancer->id)->exists())->toBeFalse();
    $this->actingAs($this->freelancer)->get(route('projects.show', [$this->company, 'VTX']))->assertNotFound();
    $this->get(route('freelance.offers.show', $offer->id))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('agreement.cancel_reason', 'Plans changed.')->where('agreement.project.url', null));
});

it('keeps someone who was there before, or was given more since', function () {
    joinCompany($this->freelancer, $this->company, CompanyRole::Guest);
    [$offer] = startedWork();
    $this->post(route('freelance.offers.cancel', $offer->id), ['reason' => 'Busy.'])->assertSessionHasNoErrors();
    expect(Membership::query()->where('user_id', $this->freelancer->id)->exists())->toBeTrue()
        ->and(MarketProject::withoutGlobalScopes()->sole()->status->value)->toBe('closed');

    $this->freelancer = freelancer();
    [$next] = startedWork();
    addToProject(makeProject($this->company, $this->owner), $this->freelancer);
    $this->post(route('freelance.offers.cancel', $next->id), ['reason' => 'Busy.']);
    $member = Membership::query()->where('user_id', $this->freelancer->id)->sole();
    expect($member->via_market)->toBeTrue();

    // Hired for good: takes a seat from then on.
    $seats = app(UsageLimits::class)->seatsUsed($this->company);
    $this->actingAs($this->owner)->patch(route('members.update', [$this->company, $member]), ['role' => 'member'])->assertSessionHasNoErrors();
    expect(app(UsageLimits::class)->seatsUsed($this->company))->toBe($seats + 1);
});

it('goes back to offers when the terms are turned down', function () {
    $offer = sentOffer(postedWork(), $this->freelancer);
    proposed($offer);
    $this->actingAs($this->freelancer)->post(route('freelance.offers.cancel', $offer->id), ['reason' => 'Too short.'])->assertSessionHasNoErrors();
    expect($offer->fresh()->status->value)->toBe('sent')->and($offer->project->fresh()->status->value)->toBe('open')
        ->and(Membership::query()->where('user_id', $this->freelancer->id)->exists())->toBeFalse();
    $this->actingAs($this->owner)->get(market('show', $offer))->assertInertia(fn (AssertableInertia $page) => $page->where('agreement', null)->where('can.propose', true));
    proposed($offer);
});

it('takes the work from delivery to payment and the two reviews', function () {
    inCompany($this->company, fn () => app(ManageErp::class)->enable($this->company, $this->owner));
    ErpSettings::withoutGlobalScopes()->update(['currency' => 'SAR']);
    [$offer] = startedWork();
    $deliver = fn () => $this->actingAs($this->freelancer)->post(route('freelance.offers.deliver', $offer->id), ['note' => 'Ready.', 'file' => UploadedFile::fake()->create('shop.zip', 5, 'application/zip')]);
    $respond = fn (array $with) => $this->actingAs($this->owner)->post(market('respond', $offer), $with);

    $respond(['accepted' => true])->assertSessionHasErrors('agreement');
    $deliver()->assertSessionHasNoErrors();
    $respond(['accepted' => false])->assertSessionHasErrors('note');
    $respond(['accepted' => false, 'note' => 'The colours.'])->assertSessionHasNoErrors();
    $deliver()->assertSessionHasNoErrors();
    $this->post(route('freelance.offers.review', $offer->id), ['rating' => 5])->assertSessionHasErrors('agreement');
    $respond(['accepted' => true])->assertSessionHasNoErrors();
    expect(agreementOf($offer)->status->value)->toBe('completed')
        ->and(Membership::query()->where('user_id', $this->freelancer->id)->exists())->toBeFalse();

    // Both say the money moved: one expense, waiting for approval.
    $this->post(market('paid', $offer))->assertSessionHasNoErrors();
    $this->post(market('paid', $offer))->assertSessionHasErrors('payment');
    expect(Expense::withoutGlobalScopes()->count())->toBe(0);
    $this->actingAs($this->freelancer)->post(route('freelance.offers.received', $offer->id))->assertSessionHasNoErrors();
    $expense = Expense::withoutGlobalScopes()->sole();
    expect($expense->amount)->toBe('1400.00')->and($expense->category->value)->toBe('subcontractor')->and($expense->status->value)->toBe('submitted')
        ->and($expense->project_id)->toBe(agreementOf($offer)->project_id);

    // Neither sees the other's review before writing theirs.
    $slug = FreelancerProfile::query()->where('user_id', $this->freelancer->id)->value('slug');
    $this->actingAs($this->owner)->post(market('review', $offer), ['rating' => 4, 'body' => 'Good work.'])->assertSessionHasNoErrors();
    $this->post(market('review', $offer), ['rating' => 1])->assertSessionHasErrors('rating');
    $this->actingAs($this->freelancer)->get(route('freelance.offers.show', $offer->id))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('agreement.reviews', [])->where('agreement.can_review', true));
    $this->get(route('freelance.people.show', $slug))->assertInertia(fn (AssertableInertia $page) => $page->where('reviews', [])->where('person.done', 1));
    $this->post(route('freelance.offers.review', $offer->id), ['rating' => 5])->assertSessionHasNoErrors();
    $this->get(route('freelance.people.show', $slug))->assertInertia(fn (AssertableInertia $page) => $page->has('reviews', 1)->where('person.rating', 4)->where('reviews.0.from', $this->company->name));
    $this->get(route('freelance.projects.show', $offer->market_project_id))->assertInertia(fn (AssertableInertia $page) => $page->where('project.company.rating', 5));
});

it('shows a review left alone after two weeks', function () {
    [$offer] = startedWork();
    $this->post(route('freelance.offers.deliver', $offer->id), ['note' => 'Ready.']);
    $this->actingAs($this->owner)->post(market('respond', $offer), ['accepted' => true]);
    $this->post(market('review', $offer), ['rating' => 2]);
    $this->travel(15)->days();
    $this->actingAs($this->freelancer)->post(route('freelance.offers.review', $offer->id), ['rating' => 1])->assertSessionHasErrors('rating');
    $this->get(route('freelance.offers.show', $offer->id))->assertInertia(fn (AssertableInertia $page) => $page->has('agreement.reviews', 1)->where('agreement.reviews.0.rating', 2));
});

it('keeps a project work was done on, and removes one with only offers', function () {
    $offer = sentOffer(postedWork(), $this->freelancer);
    $this->post(route('freelance.offers.message', $offer->id), ['file' => UploadedFile::fake()->create('plan.pdf', 20, 'application/pdf')]);
    $path = $offer->messages()->withoutGlobalScopes()->value('file_path');
    $this->actingAs($this->owner)->delete(route('market.destroy', [$this->company, $offer->market_project_id]))->assertRedirect(route('market.index', $this->company));
    Storage::disk(config('taskora.files.disk'))->assertMissing($path);

    [$started] = startedWork();
    $destroy = fn () => $this->actingAs($this->owner)->delete(route('market.destroy', [$this->company, $started->market_project_id]));
    $destroy()->assertSessionHasErrors('project');
    $this->post(market('cancel', $started), ['reason' => 'x']);
    $destroy()->assertSessionHasErrors('project');
});

it('takes reports and badge requests to the platform admins', function () {
    $admin = User::factory()->create(['super_admin_at' => now(), 'two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('x')]);
    $project = postedWork();
    $offer = sentOffer($project, $this->freelancer);
    $profile = FreelancerProfile::query()->where('user_id', $this->freelancer->id)->sole();
    $report = fn (array $with) => $this->post(route('freelance.report'), ['subject' => 'project', 'id' => $project->id, 'reason' => 'scam', ...$with]);

    $this->post(route('freelance.profile.verify'), ['kind' => 'freelance', 'number' => 'FL-123456'])->assertSessionHasNoErrors();
    $report([])->assertSessionHasNoErrors();
    $report(['body' => 'Again'])->assertSessionHasNoErrors();
    $report(['subject' => 'offer', 'id' => $offer->id])->assertSessionHasNoErrors();
    expect(MarketReport::query()->count())->toBe(2)
        ->and($profile->fresh()->getRawOriginal('verify_number'))->not->toContain('FL-123456');
    $this->actingAs(User::factory()->create());
    $report(['subject' => 'offer', 'id' => $offer->id])->assertNotFound();
    $this->get(route('platform.market.index'))->assertNotFound();

    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);
    $this->get(route('platform.market.index'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->has('reports', 2)->has('verifications', 1)->where('verifications.0.number', 'FL-123456'));
    $this->post(route('platform.market.visibility', ['project', $project->id]), ['hidden' => true, 'reason' => 'A scam'])->assertSessionHasNoErrors();
    $this->post(route('platform.market.visibility', ['profile', $profile->id]), ['hidden' => true])->assertSessionHasErrors('reason');
    $this->post(route('platform.market.verification', $profile->id), ['approved' => true])->assertSessionHasNoErrors();
    $this->post(route('platform.market.close', MarketReport::query()->value('id')), ['note' => 'Taken down'])->assertSessionHasNoErrors();
    $this->get(route('platform.log'))->assertOk();
    $this->get(route('platform.market.index'))->assertInertia(fn (AssertableInertia $page) => $page->has('reports', 1)->has('verifications', 0)->has('hidden', 1));
    auth()->logout();
    $this->get(route('freelance.projects.show', $project->id))->assertNotFound();
    $this->get(route('freelance.people.show', $profile->slug))->assertInertia(fn (AssertableInertia $page) => $page->where('person.verified', true));
});

it('sends a freelancer with no company to their own side', function () {
    $this->actingAs($this->freelancer)->get(route('dashboard'))->assertRedirect(route('freelance.my'));
    $this->actingAs($new = User::factory()->create())->get(route('dashboard'))->assertRedirect(route('onboarding'));
    $this->get(route('freelance.my'))->assertRedirect(route('freelance.profile'));
    $this->get(route('freelance.profile'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('profile', null));
});

it('ends an erased account’s work and removes its page', function () {
    [$offer] = startedWork();
    $waiting = sentOffer(postedWork(['title' => 'Another']), $this->freelancer);
    app(DeleteAccount::class)->handle($this->freelancer);

    expect(agreementOf($offer)->status->value)->toBe('cancelled')->and($waiting->fresh()->status->value)->toBe('withdrawn')
        ->and(FreelancerProfile::query()->count())->toBe(0)
        ->and(Membership::query()->where('user_id', $this->freelancer->id)->exists())->toBeFalse();
    $this->actingAs($this->owner)->get(market('show', $offer))->assertOk();
});
