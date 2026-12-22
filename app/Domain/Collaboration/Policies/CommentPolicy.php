<?php

namespace App\Domain\Collaboration\Policies;

use App\Domain\Collaboration\Models\Comment;
use App\Domain\Projects\Support\ProjectAccess;
use App\Models\User;

/**
 * People edit their own comments. They, and whoever manages the project,
 * can delete them (T-401).
 */
class CommentPolicy
{
    public function __construct(private ProjectAccess $access) {}

    public function view(User $user, Comment $comment): bool
    {
        return $this->access->canView($user, $comment->project);
    }

    public function update(User $user, Comment $comment): bool
    {
        return $comment->user_id === $user->id
            && $this->access->canView($user, $comment->project)
            && ! $comment->project->isArchived();
    }

    public function delete(User $user, Comment $comment): bool
    {
        return $this->update($user, $comment) || $this->access->canManage($user, $comment->project);
    }
}
