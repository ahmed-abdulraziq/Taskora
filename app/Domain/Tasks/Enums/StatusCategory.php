<?php

namespace App\Domain\Tasks\Enums;

/**
 * Every task status, whatever a project names it, falls in one of these.
 * The dashboard counts by category, and "done" decides completed_at and
 * project progress.
 */
enum StatusCategory: string
{
    case Todo = 'todo';
    case InProgress = 'in_progress';
    case Review = 'review';
    case Done = 'done';

    public function isDone(): bool
    {
        return $this === self::Done;
    }
}
