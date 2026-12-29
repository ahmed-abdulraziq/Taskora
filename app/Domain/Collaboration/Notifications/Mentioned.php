<?php

namespace App\Domain\Collaboration\Notifications;

use App\Domain\Collaboration\Models\Comment;
use App\Domain\Collaboration\Support\NotificationPreferences;
use Illuminate\Support\Str;

/**
 * Someone mentioned you in a comment on a task or a project.
 */
class Mentioned extends WorkNotification
{
    /**
     * @param  array{project_key: string, number: int|null, title: string}  $where  the task (or the project) the comment is on
     */
    public function __construct(public Comment $comment, public array $where, public ?string $by) {}

    public function kind(): string
    {
        return NotificationPreferences::MENTIONED;
    }

    public function data(): array
    {
        return [
            'company_id' => $this->comment->company_id,
            'comment_id' => $this->comment->id,
            'task_id' => $this->comment->task_id,
            ...$this->where,
            'by' => $this->by,
            'excerpt' => Str::limit($this->comment->body, 140),
        ];
    }
}
