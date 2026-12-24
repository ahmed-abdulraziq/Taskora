<?php

namespace App\Domain\Companies\Queries;

use App\Domain\Clients\Models\Client;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Invitation;
use App\Domain\Erp\Support\Erp;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Models\Task;

/**
 * A new company's first steps, on its dashboard until they're all done
 * or an Owner or Admin hides them. What's done is worked out from the
 * company's own data; only the hiding is kept, in companies.settings.
 */
class GettingStarted
{
    public const HIDDEN = 'getting_started_hidden';

    public function __construct(private Erp $erp) {}

    /**
     * Each step and whether it's done, or null when there's nothing to show.
     *
     * @return array{steps: list<array{key: string, done: bool}>, project: string|null}|null
     */
    public function for(Company $company): ?array
    {
        if ($company->settings[self::HIDDEN] ?? false) {
            return null;
        }

        $project = Project::query()->active()->oldest('id')->value('key');
        $steps = [
            'project' => $project !== null || Project::query()->exists(),
            'tasks' => Task::query()->exists(),
            'people' => $company->memberships()->count() > 1 || Invitation::query()->pending()->exists(),
            'client' => Client::query()->exists(),
            'logo' => $company->logo_path !== null,
            'erp' => $this->erp->enabled($company),
        ];

        if (! in_array(false, $steps, true)) {
            return null;
        }

        return [
            'steps' => array_map(fn (string $key, bool $done) => ['key' => $key, 'done' => $done], array_keys($steps), $steps),
            'project' => $project,
        ];
    }

    public function hide(Company $company): void
    {
        $company->settings = [...($company->settings ?? []), self::HIDDEN => true];
        $company->save();
    }
}
