<?php

namespace App\Domain\Market\Enums;

enum ReportReason: string
{
    case Scam = 'scam';
    case Abuse = 'abuse';
    case Payment = 'payment';
    case Quality = 'quality';
    case Stolen = 'stolen';
    case Other = 'other';
}
