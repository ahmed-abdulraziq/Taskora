<?php

namespace App\Domain\Chat\Enums;

enum ConversationType: string
{
    /** Two people. */
    case Direct = 'direct';
    /** A small group, up to 8 people, without a name of its own. */
    case Group = 'group';
    /** A named room, public or private, or a project's or department's room. */
    case Room = 'room';
}
