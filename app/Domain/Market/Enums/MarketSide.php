<?php

namespace App\Domain\Market\Enums;

/**
 * The two sides of an offer, an agreement or a review.
 */
enum MarketSide: string
{
    case Company = 'company';
    case Freelancer = 'freelancer';
}
