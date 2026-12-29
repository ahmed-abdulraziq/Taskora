<?php

namespace App\Domain\Meetings\Enums;

/**
 * What the last test of a company's online meeting app found: not tested
 * since the details changed, working, or refused.
 */
enum ConnectionStatus: string
{
    case Untested = 'untested';
    case Active = 'active';
    case Failed = 'failed';
}
