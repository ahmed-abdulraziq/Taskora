<?php

namespace App\Domain\Chat\Enums;

enum ChatRole: string
{
    case Member = 'member';
    /** Can rename the room, add and remove people, pin and archive. */
    case Moderator = 'moderator';
}
