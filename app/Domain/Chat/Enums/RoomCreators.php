<?php

namespace App\Domain\Chat\Enums;

/**
 * Who may create rooms in a company (T-414).
 */
enum RoomCreators: string
{
    case Everyone = 'everyone';
    case Managers = 'managers';
}
