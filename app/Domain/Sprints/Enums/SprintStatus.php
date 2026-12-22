<?php

namespace App\Domain\Sprints\Enums;

/**
 * Where a sprint is in its life (T-501): planned, then running (only one
 * per project), then completed for good.
 */
enum SprintStatus: string
{
    case Planned = 'planned';
    case Active = 'active';
    case Completed = 'completed';
}
