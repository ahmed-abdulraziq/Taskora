<?php

namespace App\Domain\Tasks\Enums;

enum TaskType: string
{
    case Feature = 'feature';
    case Bug = 'bug';
    case Chore = 'chore';
    case Spike = 'spike';
}
