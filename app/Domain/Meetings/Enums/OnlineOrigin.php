<?php

namespace App\Domain\Meetings\Enums;

/**
 * How a meeting got its online meeting: Taskora made it, or someone linked
 * one already made in Teams.
 */
enum OnlineOrigin: string
{
    case Created = 'created';
    case Linked = 'linked';
}
