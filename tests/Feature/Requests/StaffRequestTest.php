<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Membership;
use App\Domain\Requests\Models\RequestType;
use App\Domain\Requests\Models\StaffRequest;
use App\Domain\Requests\Notifications\StaffRequestDecided;
use App\Domain\Requests\Notifications\StaffRequestWaiting;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Notification::fake();
    [$this->owner, $this->company] = memberOf();
    [$this->manager] = memberOf($this->company, CompanyRole::Manager);
    [$this->finance] = memberOf($this->company, CompanyRole::Member);
    [$this->member] = memberOf($this->company, CompanyRole::Member);
    Membership::query()->where('company_id', $this->company->id)->where('user_id', $this->member->id)->update(['manager_id' => $this->manager->id]);
});

function requestType(array $with = []): RequestType
{
    test()->actingAs(test()->owner)->post(route('requests.types.store', test()->company), [
        'name' => 'Device', 'approval' => 'both', 'approver_id' => test()->finance->id, 'open' => true,
        'questions' => [['label' => 'Which one?', 'type' => 'text', 'required' => true]], ...$with,
    ])->assertSessionHasNoErrors();

    return RequestType::withoutGlobalScopes()->latest('id')->firstOrFail();
}

function askFor(RequestType $type, User $user, array $with = []): StaffRequest
{
    test()->actingAs($user)->post(route('requests.store', ['company' => test()->company, 'requestType' => $type->id]), ['answers' => ['q1' => 'Laptop'], ...$with])->assertSessionHasNoErrors();

    return StaffRequest::withoutGlobalScopes()->latest('id')->firstOrFail();
}

function decide(string $how, StaffRequest $request, User $user, ?string $note = null)
{
    return test()->actingAs($user)->post(route("requests.{$how}", ['company' => test()->company, 'staffRequest' => $request->id]), ['note' => $note]);
}

it('goes to the manager, then to the named person', function () {
    $request = askFor(requestType(), $this->member, ['note' => 'Mine is slow']);
    expect($request)->stage->value->toBe('manager')->answers->toBe([['label' => 'Which one?', 'answer' => 'Laptop']]);
    Notification::assertSentTo($this->manager, StaffRequestWaiting::class);
    Notification::assertNotSentTo($this->finance, StaffRequestWaiting::class);

    decide('approve', $request, $this->member)->assertForbidden();
    decide('approve', $request, $this->finance)->assertForbidden();
    $this->actingAs($this->manager)->get(route('requests.index', ['company' => $this->company, 'view' => 'review']))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('requests/index')->where('requestsWaiting', 1)->where('requests.data.0.can.decide', true));

    decide('approve', $request, $this->manager, 'Needed')->assertSessionHasNoErrors();
    expect($request->refresh())->stage->value->toBe('person')->status->value->toBe('pending');
    Notification::assertSentTo($this->finance, StaffRequestWaiting::class);
    decide('approve', $request, $this->manager)->assertForbidden();

    decide('approve', $request, $this->finance)->assertSessionHasNoErrors();
    expect($request->refresh()->status->value)->toBe('approved')
        ->and(array_column($request->decisions, 'name'))->toBe([$this->manager->name, $this->finance->name]);
    Notification::assertSentTo($this->member, StaffRequestDecided::class, fn ($n) => $n->approved);
    decide('reject', $request, $this->owner, 'Late')->assertForbidden();
});

it('falls to whoever manages requests when nobody else can decide', function () {
    // No manager over the finance person, who is also the one it names.
    $type = requestType();
    $own = askFor($type, $this->finance);
    expect($own)->stage->value->toBe('person')->approver_id->toBeNull();
    Notification::assertSentTo($this->owner, StaffRequestWaiting::class);
    decide('approve', $own, $this->finance)->assertForbidden();
    decide('reject', $own, $this->owner)->assertSessionHasErrors('note');
    decide('reject', $own, $this->owner, 'Not this month')->assertSessionHasNoErrors();
    Notification::assertSentTo($this->finance, StaffRequestDecided::class, fn ($n) => ! $n->approved && $n->note === 'Not this month');

    // The owner steps in for the manager; finance is still asked.
    $request = askFor($type, $this->member);
    decide('approve', $request, $this->owner);
    expect($request->refresh())->status->value->toBe('pending')->stage->value->toBe('person');

    // The kind changing or going doesn't change what was sent.
    $this->actingAs($this->owner)->delete(route('requests.types.destroy', ['company' => $this->company, 'requestType' => $type->id]));
    expect($request->refresh())->name->toBe('Device')->request_type_id->toBeNull();
    decide('approve', $request, $this->finance)->assertSessionHasNoErrors();
    expect($request->refresh()->status->value)->toBe('approved');
});

it('asks the same person once, and lets people cancel', function () {
    $request = askFor(requestType(['approver_id' => $this->manager->id]), $this->member);
    expect($request->stage->value)->toBe('person');

    decide('cancel', $request, $this->manager)->assertForbidden();
    decide('cancel', $request, $this->member)->assertSessionHasNoErrors();
    decide('cancel', $request, $this->member)->assertSessionHasErrors('request');
    decide('approve', $request->refresh(), $this->manager)->assertForbidden();
});

it('checks what is sent and who sets the kinds up', function () {
    $type = requestType();
    $store = route('requests.store', ['company' => $this->company, 'requestType' => $type->id]);
    $this->actingAs($this->member)->post($store, [])->assertSessionHasErrors('answers.q1');
    $this->get(route('requests.index', ['company' => $this->company, 'view' => 'all']))->assertForbidden();
    $this->post(route('requests.types.store', $this->company), ['name' => 'X', 'approval' => 'manager'])->assertForbidden();
    $this->post(route('requests.types.start', $this->company))->assertForbidden();

    [$guest] = memberOf($this->company, CompanyRole::Guest);
    $this->actingAs($guest)->get(route('requests.index', $this->company))->assertForbidden();
    $this->post($store, ['answers' => ['q1' => 'x']])->assertForbidden();

    $this->actingAs($this->owner)->post(route('requests.types.store', $this->company), ['name' => 'Other', 'approval' => 'person', 'approver_id' => $guest->id])->assertSessionHasErrors('approver_id');
    $this->put(route('requests.types.update', ['company' => $this->company, 'requestType' => $type->id]), ['name' => 'Device', 'approval' => 'manager', 'open' => false])->assertSessionHasNoErrors();
    $this->actingAs($this->member)->post($store, [])->assertSessionHasErrors('request_type_id');
});

it('starts a company with common kinds once', function () {
    $this->actingAs($this->owner)->post(route('requests.types.start', $this->company))->assertSessionHasNoErrors();
    $this->post(route('requests.types.start', $this->company));
    expect(RequestType::withoutGlobalScopes()->where('company_id', $this->company->id)->count())->toBe(4);
});

it('works through the API', function () {
    $type = requestType(['approval' => 'manager']);
    $h = companyHeaders($this->company);
    Sanctum::actingAs($this->member);
    $this->getJson('/api/v1/request-types', $h)->assertOk()->assertJsonPath('data.0.name', 'Device');
    $id = $this->postJson("/api/v1/request-types/{$type->id}/requests", ['answers' => ['q1' => 'Screen']], $h)->assertCreated()->assertJsonPath('data.waits_for.manager', true)->json('data.id');
    $this->getJson('/api/v1/requests', $h)->assertOk()->assertJsonPath('data.0.id', $id);

    Sanctum::actingAs($this->finance);
    $this->getJson("/api/v1/requests/{$id}", $h)->assertForbidden();
    Sanctum::actingAs($this->manager);
    $this->getJson('/api/v1/requests?view=review', $h)->assertOk()->assertJsonPath('total', 1);
    $this->postJson("/api/v1/requests/{$id}/approve", [], $h)->assertOk()->assertJsonPath('data.status', 'approved');
});
