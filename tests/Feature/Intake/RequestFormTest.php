<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Erp\Models\Lead;
use App\Domain\Intake\Models\FormEntry;
use App\Domain\Intake\Models\RequestForm;
use App\Domain\Intake\Notifications\FormAnswered;
use App\Domain\Shared\Support\PlainText;
use App\Domain\Shared\Support\SpamGuard;
use App\Domain\Tasks\Models\Task;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/../Erp/ErpHelpers.php';

beforeEach(function () {
    Notification::fake();
    [$this->owner, $this->company] = erpCompany();
});

function formData(array $data = []): array
{
    return [
        'name' => 'Get a quote', 'target' => 'lead', 'owner_id' => test()->owner->id, 'open' => true,
        'asks' => ['email' => 'required', 'phone' => 'optional', 'organization' => 'optional'],
        'questions' => [
            ['label' => 'Budget', 'type' => 'choice', 'required' => true, 'options' => ['Small', ' Big ', '']],
            ['label' => 'Your site', 'type' => 'text'],
        ],
        ...$data,
    ];
}

function makeForm(array $data = []): RequestForm
{
    test()->actingAs(test()->owner)->post(route('forms.store', test()->company), formData($data))->assertSessionHasNoErrors()->assertRedirect();
    auth()->logout();

    return RequestForm::withoutGlobalScopes()->latest('id')->firstOrFail();
}

/** Sends it as a person would, some time after opening it. */
function sendForm(RequestForm $form, array $data = [])
{
    $opened = SpamGuard::stamp();
    test()->travel(10)->seconds();

    return test()->postJson("/forms/{$form->token}", [
        'name' => 'Mona', 'email' => 'mona@example.com', 'message' => 'We need a site.', 'answers' => ['q1' => 'Big'], 'website' => '', 'opened' => $opened, ...$data,
    ]);
}

it('turns what someone sends into a possible client', function () {
    $form = makeForm(['thanks' => 'We’ll call you.']);

    $this->get("/forms/{$form->token}")->assertOk()->assertHeaderMissing('X-Frame-Options')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('forms/public')->where('form.name', 'Get a quote')->where('form.questions.0.options', ['Small', 'Big'])
        ->missing('form.owner')->missing('form.id'));
    sendForm($form, ['organization' => 'Nile Co'])->assertCreated()->assertJson(['message' => 'We’ll call you.']);

    $lead = Lead::withoutGlobalScopes()->sole();
    expect($lead->name)->toBe('Nile Co')
        ->and($lead->contact_name)->toBe('Mona')
        ->and($lead->source->value)->toBe('website')
        ->and($lead->owner_id)->toBe($this->owner->id)
        ->and($lead->note)->toContain('We need a site.')->toContain('Budget: Big');
    Notification::assertSentTo($this->owner, FormAnswered::class, fn ($n) => str_contains($n->toMail($this->owner)->subject, 'Mona'));

    $this->actingAs($this->owner)->get(route('forms.show', [$this->company, $form->id]))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('entries.data.0.lead.id', $lead->id)->where('entries.data.0.answers.0.answer', 'Big')->where('form.entries_count', 1));
});

it('turns it into a task for whoever looks after the form', function () {
    $project = makeProject($this->company, $this->owner);
    [$member] = memberOf($this->company, CompanyRole::Member);
    $form = makeForm(['target' => 'task', 'project_id' => $project->id, 'owner_id' => $member->id]);
    sendForm($form)->assertCreated();

    $task = Task::withoutGlobalScopes()->sole();
    expect($task->title)->toBe('Get a quote: Mona')
        ->and($task->description)->toContain('mona@example.com')
        ->and($task->assignees()->pluck('users.id')->all())->toBe([$member->id]);
});

it('checks what each question asks for', function () {
    $form = makeForm();

    sendForm($form, ['name' => '', 'email' => 'nope', 'answers' => ['q1' => 'Huge']])->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'answers.q1']);
    sendForm($form, ['answers' => []])->assertJsonValidationErrors(['answers.q1' => 'Budget']);
    expect(FormEntry::withoutGlobalScopes()->count())->toBe(0);
});

it('drops what robots send without saying so', function () {
    $form = makeForm();

    sendForm($form, ['website' => 'https://spam.example'])->assertCreated();
    $this->travel(9)->seconds();
    $justNow = SpamGuard::stamp();
    $this->travel(-9)->seconds();
    sendForm($form, ['opened' => $justNow])->assertCreated();
    sendForm($form, ['opened' => 'made-up'])->assertCreated();
    expect(FormEntry::withoutGlobalScopes()->count())->toBe(0);
});

it('limits how many one address sends', function () {
    $form = makeForm();
    $this->freezeTime();

    foreach (range(1, 5) as $i) {
        $this->postJson("/forms/{$form->token}", [])->assertUnprocessable();
    }

    $this->postJson("/forms/{$form->token}", [])->assertTooManyRequests();
});

it('closes when switched off, or with nowhere to put an answer', function () {
    $project = makeProject($this->company, $this->owner);
    $closed = makeForm(['open' => false]);
    $gone = makeForm(['target' => 'task', 'project_id' => $project->id]);
    $project->forceFill(['archived_at' => now()])->save();

    foreach ([$closed, $gone] as $form) {
        $this->get("/forms/{$form->token}")->assertInertia(fn (AssertableInertia $page) => $page->where('form', null));
        sendForm($form)->assertGone();
    }

    $this->company->forceFill(['suspended_at' => now()])->save();
    $this->get("/forms/{$closed->token}")->assertGone();
    $this->get('/forms/'.str_repeat('a', 20))->assertNotFound();
});

it('goes to the company’s Owner once who looked after it left', function () {
    [$admin, , $membership] = [...memberOf($this->company, CompanyRole::Admin), null];
    $form = makeForm(['owner_id' => $admin->id]);
    $this->company->memberships()->where('user_id', $admin->id)->update(['status' => 'deactivated']);
    sendForm($form)->assertCreated();

    expect(Lead::withoutGlobalScopes()->sole()->owner_id)->toBe($this->owner->id);
});

it('lets people choose only where they could put answers themselves', function () {
    [$manager] = memberOf($this->company, CompanyRole::Manager);
    [$member] = memberOf($this->company, CompanyRole::Member);
    $theirs = makeProject($this->company, $this->owner);
    $mine = makeProject($this->company, $this->owner, ['key' => 'MIN', 'name' => 'Mine']);
    addToProject($mine, $manager, ProjectRole::Lead);
    $url = route('forms.store', $this->company);

    $this->actingAs($manager);
    $this->post($url, formData())->assertSessionHasErrors('target');
    $this->post($url, formData(['target' => 'task', 'project_id' => $theirs->id]))->assertSessionHasErrors('project_id');
    $this->post($url, formData(['target' => 'task', 'project_id' => $mine->id]))->assertSessionHasNoErrors();
    $this->post($url, formData(['target' => 'task', 'project_id' => $mine->id, 'asks' => ['email' => 'optional', 'phone' => 'optional', 'organization' => 'hidden']]))->assertSessionHasErrors('asks');
    $this->post($url, formData(['target' => 'task', 'project_id' => $mine->id, 'questions' => [['label' => 'x', 'type' => 'choice', 'options' => ['one']]]]))->assertSessionHasErrors('questions.0.options');

    $this->actingAs($member)->get(route('forms.index', $this->company))->assertForbidden();
});

it('is managed over the API', function () {
    Sanctum::actingAs($this->owner);
    $h = companyHeaders($this->company);

    $id = $this->postJson('/api/v1/forms', formData(), $h)->assertCreated()->assertJsonPath('data.takes_answers', true)->json('data.id');
    $this->getJson('/api/v1/forms', $h)->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('options.leads', true);
    $this->putJson("/api/v1/forms/{$id}", formData(['open' => false]), $h)->assertOk()->assertJsonPath('data.open', false);
    $this->getJson("/api/v1/forms/{$id}", $h)->assertOk();
    $this->getJson("/api/v1/forms/{$id}/entries", $h)->assertOk()->assertJsonPath('total', 0);
    $entry = inCompany($this->company, fn () => FormEntry::query()->create(['request_form_id' => $id, 'name' => 'x', 'message' => 'y', 'answers' => []]));
    $this->deleteJson("/api/v1/forms/{$id}/entries/{$entry->id}", [], $h)->assertNoContent();
    $this->deleteJson("/api/v1/forms/{$id}", [], $h)->assertNoContent();
});

it('keeps links out of what strangers write in an email', function () {
    expect(PlainText::line('[Win](https://bad.example) **now** www.bad.example/x'))->toBe('Win now');
});
