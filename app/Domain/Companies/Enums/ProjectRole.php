<?php

namespace App\Domain\Companies\Enums;

/**
 * A member's role inside one project, on top of their company role.
 * Projects arrive in Phase 2; the roles are fixed here so the policies
 * there can rely on them.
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
