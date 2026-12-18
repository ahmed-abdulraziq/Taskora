<?php

namespace App\Domain\Files\Enums;

/**
 * Roots of the file tree, and the plain folders under them. A root's kind
 * decides who gets in by default (see FileAccess).
 */
enum FolderKind: string
{
    case Company = 'company';
    case Department = 'department';
    case Project = 'project';
    case Personal = 'personal';
    case Folder = 'folder';

    public function isRoot(): bool
    {
        return $this !== self::Folder;
    }
}
