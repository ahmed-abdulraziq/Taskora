<?php

namespace App\Domain\Handbook\Enums;

enum PageKind: string
{
    case Announcement = 'announcement';
    // A policy, or how something is done.
    case Handbook = 'handbook';
}
