<?php

namespace App\Domain\Market\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Files\Support\PrivateUploads;
use App\Domain\Market\Enums\ProjectState;
use App\Domain\Market\Models\MarketMessage;
use App\Domain\Market\Models\MarketProject;
use App\Domain\Market\Support\Skills;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Posts, changes, closes and removes a company's work on the marketplace.
 * Runs inside the company.
 */
class ManageMarketProject
{
    public function __construct(private PrivateUploads $uploads) {}

    /**
     * @param  array<string, mixed>  $data  validated by MarketRules::project()
     */
    public function create(Company $company, User $actor, array $data): MarketProject
    {
        $project = MarketProject::query()->create([
            ...$this->values($data), 'company_id' => $company->id, 'status' => ProjectState::Open, 'created_by' => $actor->id,
        ]);
        AuditLog::record($actor, 'market.posted', $project, ['name' => $project->title]);

        return $project;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(MarketProject $project, array $data): MarketProject
    {
        $this->assertNotAwarded($project);
        $project->fill($this->values($data))->save();

        return $project;
    }

    /**
     * Stops taking offers, or takes them again.
     */
    public function open(MarketProject $project, bool $open): void
    {
        $this->assertNotAwarded($project);

        if ($open && $project->closes_on->toDateString() < today()->toDateString()) {
            throw ValidationException::withMessages(['status' => __('market.errors.closes_on_passed')]);
        }

        $project->fill(['status' => $open ? ProjectState::Open : ProjectState::Closed])->save();
    }

    /**
     * With its offers and what was said on them. Once work started it
     * stays, as both sides' record.
     */
    public function delete(MarketProject $project, User $actor): void
    {
        $this->assertNotAwarded($project);

        if ($project->agreements()->whereNotNull('started_at')->exists()) {
            throw ValidationException::withMessages(['project' => __('market.errors.has_work')]);
        }

        $files = MarketMessage::query()->whereIn('market_offer_id', $project->offers()->select('id'))->whereNotNull('file_path')->get(['file_disk', 'file_path']);
        $project->delete();

        foreach ($files as $file) {
            $this->uploads->forget($file->file_disk, $file->file_path);
        }

        AuditLog::record($actor, 'market.deleted', $project, ['name' => $project->title]);
    }

    private function assertNotAwarded(MarketProject $project): void
    {
        if ($project->status === ProjectState::Awarded) {
            throw ValidationException::withMessages(['project' => __('market.errors.awarded')]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function values(array $data): array
    {
        return [
            'title' => trim((string) $data['title']),
            'description' => $data['description'],
            'specialty' => $data['specialty'],
            'skills' => Skills::clean($data['skills'] ?? []),
            'budget_min' => $data['budget_min'],
            'budget_max' => $data['budget_max'],
            'currency' => $data['currency'],
            'days' => (int) $data['days'],
            'closes_on' => $data['closes_on'],
        ];
    }
}
