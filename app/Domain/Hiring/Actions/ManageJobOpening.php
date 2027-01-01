<?php

namespace App\Domain\Hiring\Actions;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Department;
use App\Domain\Files\Support\PrivateUploads;
use App\Domain\Hiring\Models\JobOpening;
use App\Domain\Hiring\Support\Hiring;
use App\Domain\Intake\Support\Questions;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Makes, changes and removes the jobs on the company's public page.
 */
class ManageJobOpening
{
    public function __construct(private Hiring $hiring, private PrivateUploads $uploads) {}

    /**
     * @param  array<string, mixed>  $data  validated by HiringRules::job()
     */
    public function create(Company $company, User $actor, array $data): JobOpening
    {
        return JobOpening::query()->create([...$this->checked($data), 'company_id' => $company->id, 'created_by' => $actor->id]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(JobOpening $job, array $data): JobOpening
    {
        $job->fill($this->checked($data))->save();

        return $job;
    }

    /**
     * Who applied goes too, with their CVs.
     */
    public function delete(JobOpening $job): void
    {
        $files = $job->applications()->get(['cv_disk', 'cv_path']);
        $job->delete();

        foreach ($files as $file) {
            $this->uploads->forget($file->cv_disk, $file->cv_path);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function checked(array $data): array
    {
        if (! $this->hiring->people()->contains('id', (int) $data['owner_id'])) {
            throw ValidationException::withMessages(['owner_id' => __('hiring.errors.owner')]);
        }

        if (isset($data['department_id']) && ! Department::query()->whereKey((int) $data['department_id'])->exists()) {
            throw ValidationException::withMessages(['department_id' => __('hiring.errors.department')]);
        }

        return [
            'title' => trim((string) $data['title']),
            'description' => $data['description'],
            'kind' => $data['kind'],
            'place' => $data['place'],
            'city' => $data['city'] ?? null,
            'pay' => $data['pay'] ?? null,
            'department_id' => $data['department_id'] ?? null,
            'owner_id' => (int) $data['owner_id'],
            'questions' => Questions::clean($data['questions'] ?? []),
            'open' => (bool) $data['open'],
            'closes_on' => $data['closes_on'] ?? null,
        ];
    }
}
