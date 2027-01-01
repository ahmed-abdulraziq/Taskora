<?php

namespace App\Domain\Hiring\Queries;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Department;
use App\Domain\Hiring\Enums\HiringStage;
use App\Domain\Hiring\Models\JobApplication;
use App\Domain\Hiring\Models\JobApplicationNote;
use App\Domain\Hiring\Models\JobOpening;
use App\Domain\Hiring\Support\Hiring;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Jobs and who applied, for the web app, the API and the public page.
 */
class HiringPresenter
{
    public function __construct(private Hiring $hiring) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function list(Company $company): array
    {
        $jobs = JobOpening::query()->with(['department', 'owner'])->orderByDesc('open')->orderByDesc('id')->get();
        $counts = $this->counts();

        return array_values($jobs->map(fn (JobOpening $job) => $this->job($company, $job, $counts[$job->id] ?? []))->all());
    }

    /**
     * @param  array<string, int>|null  $counts
     * @return array<string, mixed>
     */
    public function job(Company $company, JobOpening $job, ?array $counts = null): array
    {
        $counts ??= $this->counts($job->id)[$job->id] ?? [];

        return [
            ...$this->publicJob($job),
            'owner' => $job->owner?->only(['id', 'name']),
            'open' => $job->open,
            'stages' => collect(HiringStage::cases())->mapWithKeys(fn (HiringStage $stage) => [$stage->value => $counts[$stage->value] ?? 0])->all(),
            'url' => route('public-jobs.show', ['slug' => $company->slug, 'job' => $job->id]),
        ];
    }

    /**
     * What anyone sees of it.
     *
     * @return array<string, mixed>
     */
    public function publicJob(JobOpening $job): array
    {
        return [
            'id' => $job->id,
            'title' => $job->title,
            'description' => $job->description,
            'kind' => $job->kind->value,
            'place' => $job->place->value,
            'city' => $job->city,
            'pay' => $job->pay,
            'department' => $job->department?->only(['id', 'name']),
            'questions' => $job->questions,
            'closes_on' => $job->closes_on?->toDateString(),
            // False once it's closed or its last day has passed.
            'takes_applications' => $this->hiring->takesApplications($job),
            'posted_on' => $job->created_at?->toDateString(),
        ];
    }

    /**
     * The jobs on the company's public page.
     *
     * @return list<array<string, mixed>>
     */
    public function publicList(): array
    {
        return array_values(JobOpening::query()->with('department')->where('open', true)->orderByDesc('id')->get()
            ->filter(fn (JobOpening $job) => $this->hiring->takesApplications($job))
            ->map(fn (JobOpening $job) => collect($this->publicJob($job))->except(['description', 'questions'])->all())->all());
    }

    /**
     * Who applied, newest first.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function applications(JobOpening $job, ?HiringStage $stage): LengthAwarePaginator
    {
        $page = $job->applications()->when($stage, fn ($q) => $q->where('stage', $stage))->with('invitation')
            ->orderByDesc('id')->paginate(25)->withQueryString();

        /** @var LengthAwarePaginator<int, array<string, mixed>> $rows */
        $rows = $page->through(fn (JobApplication $application) => $this->row($application));

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    public function application(JobApplication $application): array
    {
        $application->load(['invitation', 'job']);

        return [
            ...$this->row($application),
            'job' => $application->job->only(['id', 'title']),
            'message' => $application->message,
            'answers' => $application->answers,
            'cv' => ['name' => $application->cv_name, 'mime_type' => $application->cv_mime, 'size' => $application->cv_size],
            // Other times the same address applied here.
            'others' => JobApplication::query()->where('email', $application->email)->whereKeyNot($application->id)->with('job')->orderByDesc('id')->limit(10)->get()
                ->map(fn (JobApplication $other) => ['id' => $other->id, 'job' => $other->job->only(['id', 'title']), 'stage' => $other->stage->value, 'created_at' => $other->created_at?->toIso8601String()])->all(),
            'notes' => $application->notes()->with('user')->orderByDesc('id')->get()->map(fn (JobApplicationNote $note) => [
                'id' => $note->id,
                'user' => $note->user?->only(['id', 'name', 'avatar_url']),
                'stage' => $note->stage?->value,
                'body' => $note->body,
                'created_at' => $note->created_at?->toIso8601String(),
            ])->all(),
            'can_hire' => $this->hiring->canHire(),
        ];
    }

    /**
     * What a job can be set to.
     *
     * @return array<string, mixed>
     */
    public function options(): array
    {
        return [
            'people' => $this->hiring->people()->map(fn (User $user) => $user->only(['id', 'name']))->all(),
            'departments' => Department::query()->orderBy('name')->get(['id', 'name'])->toArray(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(JobApplication $application): array
    {
        return [
            ...$application->only(['id', 'name', 'email', 'phone', 'link']),
            'stage' => $application->stage->value,
            // Hired, and opened the invitation since.
            'joined' => $application->stage === HiringStage::Hired && ($application->invitation === null || $application->invitation->accepted_at !== null),
            'created_at' => $application->created_at?->toIso8601String(),
        ];
    }

    /**
     * How many are at each stage of each job.
     *
     * @return array<int, array<string, int>>
     */
    private function counts(?int $jobId = null): array
    {
        $counts = [];
        $rows = JobApplication::query()->when($jobId, fn ($q) => $q->where('job_opening_id', $jobId))
            ->selectRaw('job_opening_id, stage, COUNT(*) as n')->groupBy('job_opening_id', 'stage')->toBase()->get();

        foreach ($rows as $row) {
            $counts[(int) $row->job_opening_id][(string) $row->stage] = (int) $row->n;
        }

        return $counts;
    }
}
