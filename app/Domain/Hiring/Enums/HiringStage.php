<?php

namespace App\Domain\Hiring\Enums;

/**
 * How far an application got. Hired comes from hiring them, never from
 * moving it there.
 */
enum HiringStage: string
{
    case New = 'new';
    case Screening = 'screening';
    case Interview = 'interview';
    case Offer = 'offer';
    case Hired = 'hired';
    case Rejected = 'rejected';

    /**
     * @return list<self>
     */
    public static function movable(): array
    {
        return array_values(array_filter(self::cases(), fn (self $stage) => $stage !== self::Hired));
    }
}
