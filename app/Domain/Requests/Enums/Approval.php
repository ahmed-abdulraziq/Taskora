<?php

namespace App\Domain\Requests\Enums;

/**
 * Who approves a kind of request.
 */
enum Approval: string
{
    case Manager = 'manager';
    case Person = 'person';
    // The manager, then the person.
    case Both = 'both';
}
