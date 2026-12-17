<?php

namespace App\Domain\Projects\Actions;

use App\Domain\Companies\Support\UsageLimits;
use App\Domain\Projects\Models\Project;

/**
 * An archived project leaves the sidebar and lists, and its tasks become
 * read-only. It stays on the archive page and can be brought back.
 */
class ArchiveProject
{
    public function __construct(private UsageLimits $limits) {}

    public function handle(Project $project, bool $archive = true): Project
    {
        if (! $archive && $project->isArchived()) {
            $this->limits->ensureCanAddProject($project->company);
        }

        $project->forceFill(['archived_at' => $archive ? now() : null])->save();

        return $project;
    }
}
