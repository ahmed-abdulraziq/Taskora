<?php

use App\Domain\Assets\Models\CompanyAsset;
use App\Domain\Assets\Notifications\AssetDue;
use App\Domain\Assets\Notifications\AssetHandedOver;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Notification::fake();
    $this->travelTo('2027-03-10 10:00:00');
    [$this->owner, $this->company] = memberOf();
    [$this->mona] = memberOf($this->company, CompanyRole::Member);
    [$this->omar] = memberOf($this->company, CompanyRole::Member);
    $this->actingAs($this->owner)->post(route('assets.store', $this->company), ['name' => 'MacBook', 'category' => 'Laptop', 'serial' => 'C02'])->assertSessionHasNoErrors();
    $this->asset = CompanyAsset::withoutGlobalScopes()->sole();
});

function onAsset(string $method, string $name, array $data = [], ?User $as = null)
{
    return test()->actingAs($as ?? test()->owner)->{$method}(route("assets.{$name}", ['company' => test()->company, 'companyAsset' => test()->asset->id]), $data);
}

it('is with one person at a time, and keeps who had it', function () {
    onAsset('post', 'give', ['user_id' => $this->mona->id, 'given_on' => '2027-03-01', 'due_on' => '2027-06-01', 'note' => 'With its charger'])->assertSessionHasNoErrors();
    Notification::assertSentTo($this->mona, AssetHandedOver::class, fn ($n) => $n->dueOn === '2027-06-01');
    onAsset('post', 'give', ['user_id' => $this->omar->id, 'given_on' => '2027-03-02'])->assertSessionHasErrors('user_id');
    onAsset('put', 'retire', ['retired' => true])->assertSessionHasErrors('asset');

    onAsset('post', 'confirm', as: $this->omar)->assertForbidden();
    $this->actingAs($this->mona)->get(route('assets.index', $this->company))->assertInertia(fn (AssertableInertia $p) => $p
        ->where('view', 'mine')->where('mine.0.name', 'MacBook')->where('mine.0.holder.confirmed_at', null)->where('assets', null));
    onAsset('post', 'confirm', as: $this->mona)->assertSessionHasNoErrors();

    onAsset('post', 'take-back', ['returned_on' => '2027-02-01'])->assertSessionHasErrors('returned_on');
    onAsset('post', 'take-back', ['returned_on' => '2027-03-11'])->assertSessionHasErrors('returned_on');
    onAsset('post', 'take-back', ['returned_on' => '2027-03-09', 'note' => 'A scratch'])->assertSessionHasNoErrors();
    onAsset('post', 'take-back', ['returned_on' => '2027-03-09'])->assertSessionHasErrors('asset');
    onAsset('post', 'give', ['user_id' => $this->omar->id, 'given_on' => '2027-03-10'])->assertSessionHasNoErrors();

    onAsset('get', 'show')->assertInertia(fn (AssertableInertia $p) => $p->where('asset.holder.name', $this->omar->name)
        ->has('asset.history', 2)->where('asset.history.1.returned_note', 'A scratch')->whereNot('asset.history.1.confirmed_at', null));
    expect(AuditLog::query()->where('company_id', $this->company->id)->whereIn('action', ['asset.given', 'asset.returned'])->count())->toBe(3);
});

it('reminds people once for each return date', function () {
    onAsset('post', 'give', ['user_id' => $this->mona->id, 'given_on' => '2027-03-01', 'due_on' => '2027-03-12']);
    $this->artisan('assets:remind');
    Notification::assertNotSentTo($this->mona, AssetDue::class);
    $this->travel(1)->days();
    $this->artisan('assets:remind');
    $this->artisan('assets:remind');
    Notification::assertSentToTimes($this->mona, AssetDue::class, 1);

    onAsset('put', 'due', ['due_on' => '2027-02-01'])->assertSessionHasErrors('due_on');
    onAsset('put', 'due', ['due_on' => '2027-03-20'])->assertSessionHasNoErrors();
    $this->travelTo('2027-03-21 10:00:00');
    $this->artisan('assets:remind');
    Notification::assertSentToTimes($this->mona, AssetDue::class, 2);

    $list = fn (array $with) => $this->actingAs($this->owner)->get(route('assets.index', ['company' => $this->company, ...$with]));
    $list(['state' => 'overdue'])->assertInertia(fn (AssertableInertia $p) => $p->where('assets.total', 1)->where('assets.data.0.holder.overdue', true));
    $list(['state' => 'free'])->assertInertia(fn (AssertableInertia $p) => $p->where('assets.total', 0));
    $list(['q' => mb_substr($this->mona->name, 0, 4)])->assertInertia(fn (AssertableInertia $p) => $p->where('assets.total', 1));
});

it('shows what is still with someone who left', function () {
    onAsset('post', 'give', ['user_id' => $this->mona->id, 'given_on' => '2027-03-01', 'due_on' => '2027-03-11']);
    Membership::query()->where('user_id', $this->mona->id)->update(['status' => MemberStatus::Deactivated]);
    onAsset('get', 'show')->assertInertia(fn (AssertableInertia $p) => $p->where('asset.holder.left', true));
    $this->artisan('assets:remind');
    Notification::assertNotSentTo($this->mona, AssetDue::class);
    onAsset('post', 'take-back', ['returned_on' => '2027-03-10']);
    onAsset('post', 'give', ['user_id' => $this->mona->id, 'given_on' => '2027-03-10'])->assertSessionHasErrors('user_id');

    onAsset('delete', 'destroy')->assertSessionHasErrors('asset');
    onAsset('put', 'retire', ['retired' => true])->assertSessionHasNoErrors();
    onAsset('post', 'give', ['user_id' => $this->omar->id, 'given_on' => '2027-03-10'])->assertSessionHasErrors('user_id');
    onAsset('put', 'retire', ['retired' => false]);
    expect($this->asset->refresh()->retired_at)->toBeNull();
});

it('is managed by whoever may', function () {
    foreach ([['get', 'show'], ['put', 'update'], ['delete', 'destroy'], ['post', 'give'], ['post', 'take-back'], ['put', 'due'], ['put', 'retire']] as [$method, $name]) {
        onAsset($method, $name, as: $this->mona)->assertForbidden();
    }

    $this->get(route('assets.index', ['company' => $this->company, 'view' => 'all']))->assertForbidden();
    [$guest] = memberOf($this->company, CompanyRole::Guest);
    $this->actingAs($guest)->get(route('assets.index', $this->company))->assertForbidden();
    onAsset('post', 'give', ['user_id' => $guest->id, 'given_on' => '2027-03-10'])->assertSessionHasErrors('user_id');
    onAsset('delete', 'destroy')->assertRedirect();
    expect(CompanyAsset::withoutGlobalScopes()->count())->toBe(0);
});

it('works through the API', function () {
    Sanctum::actingAs($this->owner);
    $h = companyHeaders($this->company);
    $url = "/api/v1/assets/{$this->asset->id}";
    $this->postJson("{$url}/give", ['user_id' => $this->mona->id, 'given_on' => '2027-03-10'], $h)->assertOk()->assertJsonPath('data.holder.name', $this->mona->name);
    $this->getJson('/api/v1/assets?view=all&state=held', $h)->assertOk()->assertJsonPath('total', 1);
    Sanctum::actingAs($this->mona);
    $this->getJson('/api/v1/assets?view=all', $h)->assertForbidden();
    $this->getJson('/api/v1/assets', $h)->assertOk()->assertJsonPath('data.0.serial', 'C02');
    $this->postJson("{$url}/confirm", [], $h)->assertOk();
    Sanctum::actingAs($this->owner);
    $this->postJson("{$url}/take-back", ['returned_on' => '2027-03-10'], $h)->assertOk()->assertJsonPath('data.holder', null);
});
