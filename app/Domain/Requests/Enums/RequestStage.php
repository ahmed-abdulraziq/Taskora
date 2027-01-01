<?php

namespace App\Domain\Requests\Enums;

/**
 * Who a request waits for.
 */
enum RequestStage: string
{
    case Manager = 'manager';
    case Person = 'person';
}
