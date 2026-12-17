<?php

namespace App\Domain\Companies\Enums;

/**
 * A member's role inside one project, on top of their company role.
 * Lead manages the project (settings, members, statuses), Member edits
 * tasks, Viewer only reads. Guests are always Viewers.
 */
enum ProjectRole: string
{
    case Lead = 'lead';
    case Member = 'member';
    case Viewer = 'viewer';

    public function canEdit(): bool
    {
        return $this !== self::Viewer;
    }

    public function canManage(): bool
    {
        return $this === self::Lead;
    }
}
