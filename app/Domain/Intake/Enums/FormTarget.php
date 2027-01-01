<?php

namespace App\Domain\Intake\Enums;

/**
 * What an answered form becomes.
 */
enum FormTarget: string
{
    case Lead = 'lead';
    case Task = 'task';
}
