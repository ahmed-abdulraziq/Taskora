<?php

use App\Domain\Companies\Actions\ExportCompanyData;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Performance\Models\PerformanceReview;
use App\Domain\Performance\Notifications\ReviewAcknowledged;
use App\Domain\Performance\Notifications\ReviewShared;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->travelTo('2026-12-20 12:00');
    Notification::fake();
    [$this->owner, $this->company] = memberOf();
    [$this->manager] = memberOf($this->company, CompanyRole::Manager);
    [$this->person] = memberOf($this->company, CompanyRole::Member);
    [$this->admin] = memberOf($this->company, CompanyRole::Admin);
    $this->company->memberships()->update(['joined_at' => '2026-03-10']);
    $this->company->memberships()->where('user_id', $this->person->id)->update(['manager_id' => $this->manager->id]);
    $this->url = "/{$this->company->slug}";
    $this->start = function (array $data = []) {
        $this->actingAs($this->manager)->post("{$this->url}/performance/{$this->person->id}/reviews", ['from' => '2026-01', 'to' => '2026-12', ...$data])->assertSessionHasNoErrors()->assertRedirect();

        return PerformanceReview::withoutGlobalScopes()->latest('id')->firstOrFail();
    };
});

it('is written next to its months’ numbers, shared, and answered by its person', function () {
    $project = makeProject($this->company, $this->owner);
    addToProject($project, $this->person);
    $task = makeTask($project, $this->owner, ['assignee_ids' => [$this->person->id], 'story_points' => 3]);
    $done = $project->statuses()->where('category', 'done')->value('id');
    $this->travelTo('2026-05-04 10:00');
    inCompany($this->company, fn () => $task->forceFill(['status_id' => $done])->save());
    $this->travelTo('2026-12-20 12:00');

    $review = ($this->start)();
    $page = "{$this->url}/reviews/{$review->id}";
    $this->get($page)->assertInertia(fn (AssertableInertia $i) => $i
        ->component('performance/review')
        // From the month they joined.
        ->has('review.numbers.periods', 10)
        ->where('review.numbers.total.done', 1)->where('review.numbers.total.points', 3)
        ->where('review.can.write', true)->where('review.can.acknowledge', false));

    $this->put($page, ['level' => 'meets', 'strengths' => 'Careful work.'])->assertSessionHasNoErrors();
    Notification::assertNotSentTo($this->person, ReviewShared::class);
    $this->post("{$page}/share", ['level' => 'exceeds', 'strengths' => 'Careful work.', 'goals' => 'Lead a project.'])->assertSessionHasNoErrors();
    Notification::assertSentTo($this->person, ReviewShared::class, fn (ReviewShared $mail) => ! str_contains((string) $mail->toMail($this->person)->render(), 'Careful'));

    // The numbers stay as they were.
    $late = makeTask($project, $this->owner, ['assignee_ids' => [$this->person->id]]);
    inCompany($this->company, fn () => $late->forceFill(['status_id' => $done])->save());
    $this->actingAs($this->person)->get($page)->assertInertia(fn (AssertableInertia $i) => $i
        ->where('review.numbers.total.done', 1)->where('review.level', 'exceeds')->where('review.goals', 'Lead a project.')
        ->where('review.can', ['write' => false, 'take_back' => false, 'acknowledge' => true]));
    $this->post("{$page}/acknowledge", ['reply' => 'Thank you.'])->assertSessionHasNoErrors();
    Notification::assertSentTo($this->manager, ReviewAcknowledged::class);
    $this->post("{$page}/acknowledge", ['reply' => 'Again'])->assertSessionHasErrors('review');
    expect($review->refresh()->reply)->toBe('Thank you.');
});

it('keeps a draft to its writer, and a shared one to its person, their manager and the Owner', function () {
    $review = ($this->start)();
    $page = "{$this->url}/reviews/{$review->id}";

    foreach ([$this->owner, $this->person, $this->admin] as $other) {
        $this->actingAs($other)->get($page)->assertForbidden();
    }

    $this->actingAs($this->person)->get("{$this->url}/performance")->assertInertia(fn (AssertableInertia $i) => $i->has('reviews', 0)->where('can_review', false));
    $this->actingAs($this->manager)->post("{$page}/share", ['improve' => 'Ask earlier.'])->assertSessionHasNoErrors();

    foreach ([$this->owner, $this->person, $this->manager] as $reader) {
        $this->actingAs($reader)->get($page)->assertOk();
    }

    $this->actingAs($this->admin)->get($page)->assertForbidden();
    // Only its writer changes it, and only its person answers it.
    $this->actingAs($this->owner)->post("{$page}/take-back")->assertForbidden();
    $this->post("{$page}/acknowledge")->assertForbidden();
});

it('moves to a new manager with its person', function () {
    $review = inCompany($this->company, fn () => PerformanceReview::query()->create([
        'user_id' => $this->person->id, 'reviewer_id' => $this->manager->id, 'reviewer_name' => $this->manager->name,
        'from_month' => '2026-01-01', 'to_month' => '2026-12-01', 'goals' => 'Lead a project.', 'shared_at' => now(),
    ]));
    $page = "{$this->url}/reviews/{$review->id}";
    [$next] = memberOf($this->company, CompanyRole::Manager);
    $this->company->memberships()->where('user_id', $this->person->id)->update(['manager_id' => $next->id]);
    $this->actingAs($next)->get($page)->assertOk();
    $this->post("{$page}/take-back")->assertForbidden();
    $this->actingAs($this->manager)->get($page)->assertForbidden();
    $this->post("{$page}/take-back")->assertForbidden();
});

it('is only for those who report to them, never themself', function () {
    $months = ['from' => '2026-01', 'to' => '2026-06'];
    $this->actingAs($this->owner)->post("{$this->url}/performance/{$this->owner->id}/reviews", $months)->assertNotFound();
    $this->actingAs($this->person)->post("{$this->url}/performance/{$this->manager->id}/reviews", $months)->assertNotFound();
    $this->actingAs($this->admin)->post("{$this->url}/performance/{$this->person->id}/reviews", $months)->assertNotFound();
    $this->actingAs($this->owner)->post("{$this->url}/performance/{$this->person->id}/reviews", $months)->assertRedirect();
});

it('covers up to a year of months that have started', function (array $months, bool $ok) {
    $response = $this->actingAs($this->manager)->post("{$this->url}/performance/{$this->person->id}/reviews", $months);
    $ok ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('to');
})->with([
    'a year' => [['from' => '2026-01', 'to' => '2026-12'], true],
    'one month' => [['from' => '2026-12', 'to' => '2026-12'], true],
    'over a year' => [['from' => '2025-12', 'to' => '2026-12'], false],
    'backwards' => [['from' => '2026-06', 'to' => '2026-05'], false],
    'not started' => [['from' => '2026-06', 'to' => '2027-01'], false],
]);

it('goes back to a draft until it’s answered, and is deleted only as a draft', function () {
    $review = ($this->start)(['to' => '2026-02']);
    $page = "{$this->url}/reviews/{$review->id}";
    // Before they joined: no numbers, and no error.
    $this->get($page)->assertInertia(fn (AssertableInertia $i) => $i->has('review.numbers.periods', 0)->where('review.numbers.total.done', 0));
    $this->post("{$page}/share", [])->assertSessionHasErrors('review');
    $this->post("{$page}/share", ['goals' => 'More tests.'])->assertSessionHasNoErrors();
    $this->put($page, ['goals' => 'Changed'])->assertSessionHasErrors('review');
    $this->delete($page)->assertSessionHasErrors('review');
    $this->post("{$page}/take-back")->assertSessionHasNoErrors();
    expect($review->refresh())->shared_at->toBeNull()->numbers->toBeNull()->goals->toBe('More tests.');
    $this->delete($page)->assertRedirect("{$this->url}/performance/{$this->person->id}");
    expect(PerformanceReview::withoutGlobalScopes()->count())->toBe(0);
});

it('does the same through the API', function () {
    $headers = companyHeaders($this->company);
    Sanctum::actingAs($this->manager);
    $id = $this->postJson("/api/v1/performance/{$this->person->id}/reviews", ['from' => '2026-07', 'to' => '2026-12'], $headers)->assertCreated()->json('data.id');
    $this->putJson("/api/v1/reviews/{$id}", ['level' => 'great'], $headers)->assertUnprocessable();
    $this->putJson("/api/v1/reviews/{$id}", ['strengths' => 'Helps others.'], $headers)->assertOk()->assertJsonPath('data.strengths', 'Helps others.');
    $this->postJson("/api/v1/reviews/{$id}/share", [], $headers)->assertOk()->assertJsonPath('data.can.take_back', true);
    Sanctum::actingAs($this->person);
    $this->getJson("/api/v1/performance/{$this->person->id}/reviews", $headers)->assertOk()->assertJsonCount(1, 'data');
    $this->postJson("/api/v1/reviews/{$id}/acknowledge", [], $headers)->assertOk()->assertJsonPath('data.reply', null);
    Sanctum::actingAs($this->admin);
    $this->getJson("/api/v1/performance/{$this->person->id}/reviews", $headers)->assertNotFound();
});

it('leaves drafts out of the company’s export', function () {
    Storage::fake(config('files.disk', 'local'));
    ($this->start)();
    $shared = ($this->start)(['from' => '2026-06']);
    $shared->forceFill(['shared_at' => now(), 'goals' => 'Shared goals'])->saveQuietly();
    $query = [];
    DB::listen(function ($q) use (&$query) {
        if (str_contains($q->sql, 'performance_reviews')) {
            $query[] = $q->sql;
        }
    });
    app(ExportCompanyData::class)->handle($this->company);
    expect(implode(' ', $query))->toContain('"shared_at" is not null');
});
