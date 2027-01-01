<?php

namespace App\Domain\Market\Enums;

enum OfferStatus: string
{
    case Sent = 'sent';
    case Withdrawn = 'withdrawn';
    case Declined = 'declined';
    case Accepted = 'accepted';
}
