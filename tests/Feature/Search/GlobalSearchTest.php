<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

require_once __DIR__.'/../Erp/ErpHelpers.php';

/**
 * What the search box finds, as "kind:title".
 *
 * @return list<string>
 */
function found(User $user, Company $company, string $words): array
{
    $results = test()->actingAs($user)->getJson(route('search', ['company' => $company, 'q' => $words]))->assertOk()->json('results');

    return array_map(fn (array $result) => $result['kind'].':'.$result['title'], $results);
}

function searchMeeting(Company $company, User $organizer, string $title): Meeting
{
    return inCompany($company, fn () => Meeting::query()->forceCreate([
        'company_id' => $company->id, 'organizer_id' => $organizer->id, 'title' => $title, 'starts_at' => now()->addDay(),
        'ends_at' => now()->addDay()->addHour(), 'provider' => 'in_person', 'status' => 'scheduled', 'uid' => (string) Str::uuid(),
    ]));
}

beforeEach(function () {
    Storage::fake('local');
    [$this->owner, $this->company] = erpCompany();
    $this->owner->forceFill(['name' => 'Orbit Owner'])->save();
    $this->project = makeProject($this->company, $this->owner, ['name' => 'Orbit site', 'key' => 'ORB']);
    makeTask($this->project, $this->owner, ['title' => 'Draw the orbit logo']);
    $client = erpClient($this->company, 'Orbit Trading');
    searchMeeting($this->company, $this->owner, 'Orbit kickoff');
    upload(subfolder(companyRoot($this->company), $this->owner), $this->owner, 'orbit-brief.pdf');
    inCompany($this->company, fn () => ErpDocument::query()->create(['type' => 'quote', 'status' => 'draft', 'client_id' => $client->id, 'currency' => 'SAR', 'title' => 'Orbit website']));
});

it('finds every kind of thing', function () {
    expect(found($this->owner, $this->company, ' orbit '))->toBe([
        'task:Draw the orbit logo', 'project:Orbit site', 'client:Orbit Trading', 'person:Orbit Owner',
        'meeting:Orbit kickoff', 'quote:Orbit website', 'file:orbit-brief.pdf',
    ])
        // Words in any order, but all of them.
        ->and(found($this->owner, $this->company, 'logo draw'))->toBe(['task:Draw the orbit logo'])
        ->and(found($this->owner, $this->company, 'logo paint'))->toBe([])
        // One letter, and the wildcards of a LIKE, find nothing.
        ->and(found($this->owner, $this->company, 'o'))->toBe([])
        ->and(found($this->owner, $this->company, '%%'))->toBe([])
        ->and(found($this->owner, $this->company, '__'))->toBe([]);
});

it('finds a task by its number, and puts finished ones last', function () {
    $done = makeTask($this->project, $this->owner, ['title' => 'Logo sketch']);
    $last = makeTask($this->project, $this->owner, ['title' => 'New logo']);
    $done->forceFill(['completed_at' => now()])->saveQuietly();
    $first = makeTask($this->project, $this->owner, ['title' => 'Logo colours']);

    expect(found($this->owner, $this->company, 'orb-3'))->toBe(['task:New logo'])
        ->and(found($this->owner, $this->company, 'logo'))->toHaveCount(4)
        ->sequence(
            fn ($t) => $t->toBe('task:Logo colours'),
            fn ($t) => $t->toStartWith('task:'),
            fn ($t) => $t->toStartWith('task:'),
            fn ($t) => $t->toBe('task:Logo sketch'),
        );
});

it('never finds what someone can’t open', function () {
    $member = memberOf($this->company, CompanyRole::Member)[0];
    $guest = memberOf($this->company, CompanyRole::Guest)[0];
    [$stranger, $elsewhere] = memberOf();

    // Not in the project, not invited, no part in clients or sales.
    expect(found($member, $this->company, 'orbit'))->not->toContain('task:Draw the orbit logo', 'project:Orbit site', 'client:Orbit Trading', 'meeting:Orbit kickoff', 'quote:Orbit website')
        ->and(found($member, $this->company, 'ORB-1'))->toBe([])
        ->and(found($guest, $this->company, 'orbit'))->not->toContain('client:Orbit Trading', 'quote:Orbit website', 'file:orbit-brief.pdf')
        ->and(found($stranger, $elsewhere, 'orbit'))->toBe([]);

    addToProject($this->project, $member);
    expect(found($member, $this->company, 'orbit'))->toContain('task:Draw the orbit logo', 'project:Orbit site');

    $this->actingAs($stranger)->getJson(route('search', ['company' => $this->company, 'q' => 'orbit']))->assertNotFound();
});

it('answers the app too', function () {
    $this->actingAs($this->owner, 'sanctum')->getJson(route('api.v1.search', ['q' => 'orb-1']), companyHeaders($this->company))
        ->assertOk()
        ->assertExactJson(['data' => [[
            'kind' => 'task', 'id' => Task::withoutGlobalScopes()->sole()->id, 'ref' => 'ORB-1',
            'title' => 'Draw the orbit logo', 'detail' => 'Orbit site', 'done' => false,
        ]]]);
    $this->getJson(route('api.v1.search', ['q' => 'o']), companyHeaders($this->company))->assertUnprocessable();
});
