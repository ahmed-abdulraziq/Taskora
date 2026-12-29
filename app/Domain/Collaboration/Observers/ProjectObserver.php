<?php

namespace App\Domain\Collaboration\Observers;

use App\Domain\Collaboration\Support\ActivityLog;
use App\Domain\Collaboration\Support\LiveUpdates;
use App\Domain\Projects\Models\Project;
use BackedEnum;
use DateTimeInterface;

/**
 * Logs changes to a project's name, status and dates, and its archiving
 * (T-402), and tells open project pages (T-404).
 */
class ProjectObserver
{
    private const FIELDS = ['name', 'status', 'starts_on', 'due_on'];

    public function __construct(private ActivityLog $log, private LiveUpdates $live) {}

    public function updated(Project $project): void
    {
        $changes = $project->getChanges();

        foreach (self::FIELDS as $field) {
            if (array_key_exists($field, $changes)) {
                $this->log->project($project, ActivityLog::PROJECT_FIELD, [
                    'field' => $field,
                    'from' => $this->plain($project->getOriginal($field)),
                    'to' => $this->plain($project->getAttribute($field)),
                ]);
            }
        }

        if (array_key_exists('archived_at', $changes)) {
            $this->log->project($project, ActivityLog::PROJECT_FIELD, ['field' => 'archived', 'to' => $project->archived_at !== null]);
        }

        if (array_intersect_key($changes, array_flip(['name', 'description', 'icon', 'color', 'status', 'starts_on', 'due_on', 'archived_at', 'progress'])) !== []) {
            $this->live->project($project->company_id, $project->id, 'project');
        }
    }

    private function plain(mixed $value): string|int|null
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_int($value), is_string($value) => $value,
            default => null,
        };
    }
}
