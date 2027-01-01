<?php

namespace App\Domain\Projects\Enums;

/**
 * What a project's own field holds.
 */
enum TaskFieldKind: string
{
    case Text = 'text';
    case Number = 'number';
    case Date = 'date';
    case Choice = 'choice';
    case Check = 'check';
}
