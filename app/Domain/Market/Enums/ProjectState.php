<?php

namespace App\Domain\Market\Enums;

enum ProjectState: string
{
    case Open = 'open';
    case Closed = 'closed';
    // Someone was picked: an agreement waits for them, runs or is done.
    case Awarded = 'awarded';
}
