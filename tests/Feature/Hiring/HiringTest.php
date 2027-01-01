<?php

use App\Domain\Companies\Actions\AcceptInvitation;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Invitation;
use App\Domain\Companies\Notifications\CompanyInvitation;
use App\Domain\Companies\Support\UsageLimits;
use App\Domain\Hiring\Actions\ApplyToJob;
use App\Domain\Hiring\Models\JobApplication;
use App\Domain\Hiring\Models\JobOpening;
use App\Domain\Hiring\Notifications\ApplicationReceived;
use App\Domain\Hiring\Notifications\JobApplied;
use App\Domain\Shared\Support\SpamGuard;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Notification::fake();
    Storage::fake(config('taskora.files.disk'));
    [$this->owner, $this->company] = memberOf();
});

function jobData(User $owner, array $with = []): array
{
    return ['title' => 'Designer', 'description' => 'Draw things.', 'kind' => 'full_time', 'place' => 'hybrid', 'owner_id' => $owner->id, 'open' => true, 'questions' => [], ...$with];
}

function openJob(Company $company, User $owner, array $with = []): JobOpening
{
    test()->actingAs($owner)->post(route('hiring.store', $company), jobData($owner, $with))->assertSessionHasNoErrors();
    auth()->logout();

    return JobOpening::withoutGlobalScopes()->latest('id')->firstOrFail();
}

function applyTo(Company $company, JobOpening $job, array $with = [])
{
    $opened = SpamGuard::stamp();
    test()->travel(10)->seconds();

    return test()->post(route('public-jobs.store', ['slug' => $company->slug, 'job' => $job->id]), [
        'name' => 'Mona', 'email' => 'Mona@Example.test', 'phone' => '0100 000 0000',
        'cv' => UploadedFile::fake()->createWithContent('cv.pdf', "%PDF-1.4\n%%EOF"), 'opened' => $opened, ...$with,
    ], ['Accept' => 'application/json']);
}

it('shows the open jobs of a company to anyone', function () {
    $this->get(route('public-jobs.index', ['slug' => $this->company->slug]))->assertNotFound();
    $open = openJob($this->company, $this->owner);
    $draft = openJob($this->company, $this->owner, ['title' => 'Draft', 'open' => false]);
    $late = openJob($this->company, $this->owner, ['title' => 'Late', 'closes_on' => now()->subDays(2)->toDateString()]);

    $this->get(route('public-jobs.index', ['slug' => $this->company->slug]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('hiring/public')->has('jobs', 1)->where('jobs.0.title', 'Designer')->missing('jobs.0.owner'));
    $this->get(route('public-jobs.show', ['slug' => $this->company->slug, 'job' => $open->id]))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('job.description', 'Draw things.')->missing('job.owner')->missing('job.stages'));

    applyTo($this->company, $late)->assertStatus(410);
    // A draft isn't public, not even from its link.
    $this->get(route('public-jobs.show', ['slug' => $this->company->slug, 'job' => $draft->id]))->assertNotFound();
    applyTo($this->company, $draft)->assertNotFound();
    // One whose last day passed still opens, to say it closed.
    $this->get(route('public-jobs.show', ['slug' => $this->company->slug, 'job' => $late->id]))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('job.takes_applications', false));

    // Through the whole of its last day.
    $today = now()->setTimezone($this->company->timezone ?? 'UTC')->toDateString();
    $last = openJob($this->company, $this->owner, ['closes_on' => $today]);
    applyTo($this->company, $last)->assertCreated();

    [, $other] = memberOf();
    inCompany($other, fn () => JobOpening::query()->create([...jobData($this->owner), 'company_id' => $other->id]));
    $this->get(route('public-jobs.show', ['slug' => $other->slug, 'job' => $open->id]))->assertNotFound();
});

it('takes an application with a CV, and tells both sides', function () {
    $job = openJob($this->company, $this->owner, ['questions' => [['label' => 'Years', 'type' => 'text', 'required' => true]]]);

    applyTo($this->company, $job)->assertUnprocessable()->assertJsonValidationErrors('answers.q1');
    // A page that says it's a PDF.
    $fake = (string) tempnam(sys_get_temp_dir(), 'cv');
    file_put_contents($fake, '<!DOCTYPE html><html><script>x</script></html>');
    applyTo($this->company, $job, ['answers' => ['q1' => '3'], 'cv' => new UploadedFile($fake, 'cv.pdf', 'application/pdf', null, true)])->assertJsonValidationErrors('cv');
    applyTo($this->company, $job, ['answers' => ['q1' => '3']])->assertCreated();

    $application = JobApplication::withoutGlobalScopes()->sole();
    expect($application->email)->toBe('mona@example.test')->and($application->answers)->toBe([['label' => 'Years', 'answer' => '3']])
        ->and($application->stage->value)->toBe('new')
        ->and(app(UsageLimits::class)->storageBytesUsed($this->company))->toBe($application->cv_size);
    Storage::disk($application->cv_disk)->assertExists($application->cv_path);
    Notification::assertSentTo($this->owner, JobApplied::class, fn ($n) => str_contains((string) $n->toMail($this->owner)->render(), 'Mona'));
    Notification::assertSentOnDemandTimes(ApplicationReceived::class, 1);

    applyTo($this->company, $job, ['answers' => ['q1' => '4']])->assertCreated();
    Notification::assertSentOnDemandTimes(ApplicationReceived::class, 1);
});

it('mails one address only a few times a day, whatever jobs it is sent from', function () {
    $jobs = collect(range(1, ApplyToJob::MAILS_A_DAY + 2))->map(fn ($i) => openJob($this->company, $this->owner, ['title' => "Job {$i}"]));

    foreach ($jobs as $job) {
        applyTo($this->company, $job)->assertCreated();
        $this->travel(1)->minutes();
    }

    expect(JobApplication::withoutGlobalScopes()->count())->toBe($jobs->count());
    Notification::assertSentOnDemandTimes(ApplicationReceived::class, ApplyToJob::MAILS_A_DAY);

    $this->travel(1)->days();
    applyTo($this->company, openJob($this->company, $this->owner, ['title' => 'Tomorrow']))->assertCreated();
    Notification::assertSentOnDemandTimes(ApplicationReceived::class, ApplyToJob::MAILS_A_DAY + 1);
});

it('drops what a robot sends, without saying so', function () {
    $job = openJob($this->company, $this->owner);
    applyTo($this->company, $job, ['website' => 'https://spam.test'])->assertCreated();

    expect(JobApplication::withoutGlobalScopes()->count())->toBe(0);
    Notification::assertNothingSent();
});

it('takes an applicant to being an employee', function () {
    $job = openJob($this->company, $this->owner);
    applyTo($this->company, $job)->assertCreated();
    $application = JobApplication::withoutGlobalScopes()->sole();
    $ids = ['company' => $this->company, 'jobOpening' => $job->id, 'application' => $application->id];

    $this->actingAs($this->owner)->post(route('hiring.applications.move', $ids), ['stage' => 'interview'])->assertSessionHasNoErrors();
    $this->post(route('hiring.applications.move', $ids), ['stage' => 'hired'])->assertSessionHasErrors('stage');
    $this->post(route('hiring.applications.note', $ids), ['body' => 'Good call'])->assertSessionHasNoErrors();
    $this->get(route('hiring.applications.cv', $ids))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

    // Changing one's mind takes the invitation back.
    $this->post(route('hiring.applications.hire', $ids))->assertSessionHasNoErrors();
    expect(Invitation::withoutGlobalScopes()->sole()->job_title)->toBe('Designer');
    $this->post(route('hiring.applications.move', $ids), ['stage' => 'offer'])->assertSessionHasNoErrors();
    expect(Invitation::withoutGlobalScopes()->count())->toBe(0);

    $this->post(route('hiring.applications.hire', $ids))->assertSessionHasNoErrors();
    $this->post(route('hiring.applications.hire', $ids))->assertSessionHasErrors('stage');
    Notification::assertSentOnDemandTimes(CompanyInvitation::class, 2);

    $mona = User::factory()->create(['email' => 'mona@example.test']);
    app(AcceptInvitation::class)->handle(Invitation::withoutGlobalScopes()->sole(), $mona);
    expect($this->company->memberships()->where('user_id', $mona->id)->sole())->role->toBe(CompanyRole::Member)->job_title->toBe('Designer');
    $this->post(route('hiring.applications.move', $ids), ['stage' => 'rejected'])->assertSessionHasErrors('stage');
    $this->get(route('hiring.applications.show', $ids))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('application.joined', true)->has('application.notes', 5));
});

it('is only for whoever manages hiring', function () {
    $job = openJob($this->company, $this->owner);
    applyTo($this->company, $job)->assertCreated();
    $application = JobApplication::withoutGlobalScopes()->sole();
    [$manager] = memberOf($this->company, CompanyRole::Manager);
    $ids = ['company' => $this->company, 'jobOpening' => $job->id, 'application' => $application->id];

    $this->actingAs($manager)->get(route('hiring.show', ['company' => $this->company, 'jobOpening' => $job->id]))->assertForbidden();
    $this->get(route('hiring.applications.cv', $ids))->assertForbidden();
    $this->post(route('hiring.applications.hire', $ids))->assertForbidden();
    $this->actingAs($this->owner)->post(route('hiring.store', $this->company), jobData($manager))->assertSessionHasErrors('owner_id');
});

it('works through the API, and deletes CVs with the job', function () {
    Sanctum::actingAs($this->owner);
    $h = companyHeaders($this->company);
    $id = $this->postJson('/api/v1/jobs', jobData($this->owner), $h)->assertCreated()->json('data.id');
    $this->putJson("/api/v1/jobs/{$id}", jobData($this->owner, ['title' => 'Senior']), $h)->assertOk()->assertJsonPath('data.title', 'Senior');
    applyTo($this->company, JobOpening::withoutGlobalScopes()->findOrFail($id))->assertCreated();
    $application = JobApplication::withoutGlobalScopes()->sole();
    $base = "/api/v1/jobs/{$id}/applications";

    $this->getJson('/api/v1/jobs', $h)->assertJsonPath('data.0.stages.new', 1);
    $this->getJson("{$base}?stage=new", $h)->assertJsonCount(1, 'data');
    $this->getJson("{$base}?stage=offer", $h)->assertJsonCount(0, 'data');
    $this->getJson("{$base}/{$application->id}", $h)->assertOk()->assertJsonPath('data.cv.name', 'cv.pdf');
    $this->get("{$base}/{$application->id}/cv", $h)->assertOk();
    $this->postJson("{$base}/{$application->id}/stage", ['stage' => 'offer'], $h)->assertOk()->assertJsonPath('data.stage', 'offer');
    $this->postJson("{$base}/{$application->id}/notes", ['body' => 'Hi'], $h)->assertCreated();
    $this->postJson("{$base}/{$application->id}/hire", [], $h)->assertOk()->assertJsonPath('data.stage', 'hired')->assertJsonPath('data.joined', false);
    $this->deleteJson("/api/v1/jobs/{$id}", [], $h)->assertNoContent();

    Storage::disk($application->cv_disk)->assertMissing($application->cv_path);
    expect(JobApplication::withoutGlobalScopes()->count())->toBe(0);
});
