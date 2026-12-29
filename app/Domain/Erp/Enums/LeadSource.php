<?php

namespace App\Domain\Erp\Enums;

/**
 * How a possible client found the company.
 */
enum LeadSource: string
{
    case Referral = 'referral';
    case Website = 'website';
    case Social = 'social';
    case Ad = 'ad';
    case Call = 'call';
    case Event = 'event';
    case Other = 'other';
}
