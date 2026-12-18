<?php

namespace App\Domain\Chat\Enums;

/**
 * Rooms that come with a project or a department; who is in them follows
 * the project's members or the department's people.
 */
enum RoomSource: string
{
    case Project = 'project';
    case Department = 'department';
}
