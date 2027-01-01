<?php

namespace App\Domain\Market\Enums;

enum ReportSubject: string
{
    case Profile = 'profile';
    case Project = 'project';
    // An offer, with its messages and agreement: only its two sides.
    case Offer = 'offer';
}
