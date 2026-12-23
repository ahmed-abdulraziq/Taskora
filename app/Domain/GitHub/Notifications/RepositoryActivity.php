<?php

namespace App\Domain\GitHub\Notifications;

use App\Domain\Collaboration\Notifications\WorkNotification;
use App\Domain\Collaboration\Support\NotificationPreferences;
use App\Domain\GitHub\Models\GitHubEvent;
use App\Domain\Projects\Models\Project;

/**
 * Something happened in a repository linked to a project you're on.
 */
class RepositoryActivity extends WorkNotification
{
    public function __construct(public GitHubEvent $event, public Project $project) {}

    public function kind(): string
    {
        return NotificationPreferences::REPOSITORY;
    }

    public function data(): array
    {
        return [
            'company_id' => $this->event->company_id,
            'project_key' => $this->project->key,
            'project' => $this->project->name,
            'github_event_id' => $this->event->id,
            'event' => $this->event->kind->value,
            'repository' => $this->event->repository,
            'ref' => $this->event->ref,
            'title' => $this->event->title,
            'count' => $this->event->details['count'] ?? null,
            'by' => $this->event->author,
        ];
    }
}
