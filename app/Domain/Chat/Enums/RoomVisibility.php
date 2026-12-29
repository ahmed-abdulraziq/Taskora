<?php

namespace App\Domain\Chat\Enums;

enum RoomVisibility: string
{
    /** Listed in "Browse rooms"; any member of the company can join. */
    case Public = 'public';
    /** Seen only by the people in it. */
    case Private = 'private';
}
