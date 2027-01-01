<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Department;
use App\Domain\Companies\Models\Membership;
use App\Domain\Handbook\Models\CompanyPage;
use App\Domain\Handbook\Notifications\PageToRead;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Notification::fake();
    [$this->owner, $this->company] = memberOf();
    [$this->mona] = memberOf($this->company, CompanyRole::Member);
    [$this->omar] = memberOf($this->company, CompanyRole::Member);
});

function pageData(array $with = []): array
{
    return ['kind' => 'announcement', 'title' => 'Office closed', 'body' => "# Sunday\n- **No** work", 'published' => true, ...$with];
}

function writePage(array $with = []): CompanyPage
{
    test()->actingAs(test()->owner)->post(route('handbook.store', test()->company), pageData($with))->assertSessionHasNoErrors();

    return CompanyPage::withoutGlobalScopes()->latest('id')->firstOrFail();
}

function pageRoute(string $name, CompanyPage $page): string
{
    return route("handbook.{$name}", ['company' => test()->company, 'companyPage' => $page->id]);
}

it('tells people about an announcement and keeps who opened it', function () {
    [$guest] = memberOf($this->company, CompanyRole::Guest);
    $page = writePage(['email' => true]);
    Notification::assertSentTo([$this->mona, $this->omar], PageToRead::class);
    Notification::assertNotSentTo([$this->owner, $guest], PageToRead::class);

    $this->actingAs($this->mona)->get(route('handbook.index', $this->company))->assertInertia(fn (AssertableInertia $p) => $p
        ->where('handbookUnread', 1)->where('pages.data.0.read', false)->where('pages.data.0.excerpt', 'Sunday - No work')->where('options', null));
    // A browser loading it ahead of a click isn't reading it.
    $this->get(pageRoute('show', $page), ['Purpose' => 'prefetch'])->assertOk();
    expect($page->reads()->count())->toBe(0);
    $this->get(pageRoute('show', $page))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('page.read', true)->where('readers', null)->where('handbookUnread', 0));
    $this->get(pageRoute('show', $page));

    $this->actingAs($this->owner)->get(pageRoute('show', $page))->assertInertia(fn (AssertableInertia $p) => $p
        ->has('readers', 2)->where('readers', fn ($readers) => collect($readers)->whereNotNull('read_at')->pluck('person.id')->all() === [$this->mona->id]));

    $this->actingAs($guest)->get(route('handbook.index', $this->company))->assertForbidden();
    $this->get(pageRoute('show', $page))->assertForbidden();
});

it('asks people to confirm a policy, and reminds the rest', function () {
    $page = writePage(['kind' => 'handbook', 'section' => 'Leave', 'confirm' => true, 'pinned' => true]);
    expect($page)->pinned->toBeFalse()->section->toBe('Leave');
    Notification::assertNothingSent();

    $this->actingAs($this->mona)->get(pageRoute('show', $page))->assertInertia(fn (AssertableInertia $p) => $p->where('page.read', false)->where('handbookUnread', 1));
    $this->post(pageRoute('confirm', $page))->assertSessionHasNoErrors();
    $this->get(pageRoute('show', $page))->assertInertia(fn (AssertableInertia $p) => $p->where('page.read', true)->where('handbookUnread', 0));
    $this->post(pageRoute('remind', $page))->assertForbidden();

    $this->actingAs($this->owner)->post(pageRoute('remind', $page))->assertSessionHasNoErrors();
    Notification::assertSentTo($this->omar, PageToRead::class);
    Notification::assertNotSentTo($this->mona, PageToRead::class);

    // A small fix keeps who read it; a real change doesn't.
    $came = $page->published_at;
    $this->travel(1)->hours();
    $this->put(pageRoute('update', $page), pageData(['kind' => 'announcement', 'confirm' => true]))->assertSessionHasNoErrors();
    expect($page->refresh())->kind->value->toBe('handbook')->published_at->equalTo($came)->toBeTrue()->and($page->reads()->count())->toBe(1);
    $this->put(pageRoute('update', $page), pageData(['confirm' => true, 'read_again' => true]))->assertSessionHasNoErrors();
    expect($page->reads()->count())->toBe(0);
});

it('keeps drafts and department pages to whoever they are for', function () {
    $department = Department::query()->create(['company_id' => $this->company->id, 'name' => 'Design', 'head_user_id' => $this->omar->id]);
    $draft = writePage(['published' => false]);
    $page = writePage(['department_id' => $department->id, 'email' => true]);
    Notification::assertSentTo($this->omar, PageToRead::class);
    Notification::assertNotSentTo($this->mona, PageToRead::class);

    $this->actingAs($this->mona)->get(route('handbook.index', $this->company))->assertInertia(fn (AssertableInertia $p) => $p->has('pages.data', 0)->where('handbookUnread', 0));
    $this->get(pageRoute('show', $draft))->assertForbidden();
    $this->get(pageRoute('show', $page))->assertForbidden();
    $this->post(pageRoute('confirm', $page))->assertForbidden();
    $this->actingAs($this->omar)->get(pageRoute('show', $page))->assertOk();

    Membership::query()->where('user_id', $this->mona->id)->update(['department_id' => $department->id]);
    $this->actingAs($this->mona)->get(pageRoute('show', $page))->assertOk();

    // Deleting the department doesn't open it to everyone.
    $department->delete();
    expect($page->refresh()->department_id)->toBeNull();
    $this->get(pageRoute('show', $page))->assertForbidden();
    $this->actingAs($this->owner)->get(pageRoute('show', $page))->assertOk();
    $this->post(pageRoute('remind', $draft))->assertSessionHasErrors('page');
});

it('lets only whoever manages it write', function () {
    $page = writePage();
    $this->actingAs($this->mona)->post(route('handbook.store', $this->company), pageData())->assertForbidden();
    $this->put(pageRoute('update', $page), pageData())->assertForbidden();
    $this->delete(pageRoute('destroy', $page))->assertForbidden();
    $this->actingAs($this->owner)->post(route('handbook.store', $this->company), pageData(['department_id' => 999]))->assertSessionHasErrors('department_id');
    $this->delete(pageRoute('destroy', $page))->assertRedirect();
    expect(CompanyPage::withoutGlobalScopes()->count())->toBe(0);
});

it('works through the API', function () {
    Sanctum::actingAs($this->owner);
    $h = companyHeaders($this->company);
    $id = $this->postJson('/api/v1/handbook', pageData(['kind' => 'handbook', 'confirm' => true]), $h)->assertCreated()->json('data.id');
    Sanctum::actingAs($this->mona);
    $this->getJson('/api/v1/handbook?kind=handbook&q=closed', $h)->assertOk()->assertJsonPath('data.0.id', $id);
    $this->getJson('/api/v1/handbook?kind=handbook&q=100%25', $h)->assertOk()->assertJsonPath('total', 0);
    $this->getJson("/api/v1/handbook/{$id}", $h)->assertOk()->assertJsonPath('data.read', false);
    $this->postJson("/api/v1/handbook/{$id}/confirm", [], $h)->assertOk()->assertJsonPath('data.read', true);
    $this->getJson("/api/v1/handbook/{$id}/readers", $h)->assertForbidden();
    Sanctum::actingAs($this->owner);
    $this->getJson("/api/v1/handbook/{$id}/readers", $h)->assertOk()->assertJsonCount(2, 'data');
    $this->postJson("/api/v1/handbook/{$id}/remind", [], $h)->assertOk()->assertJsonPath('reminded', 1);
    $this->deleteJson("/api/v1/handbook/{$id}", [], $h)->assertNoContent();
});
