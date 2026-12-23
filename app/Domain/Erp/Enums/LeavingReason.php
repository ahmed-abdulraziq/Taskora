<?php

namespace App\Domain\Erp\Enums;

/**
 * Why someone's service ended, as far as it changes what they're owed.
 */
enum LeavingReason: string
{
    /** The company ended it, both agreed, or its term ran out. */
    case Ended = 'ended';
    case Resigned = 'resigned';
    /** Resigned for a reason that keeps the whole award (article 87). */
    case ResignedFull = 'resigned_full';
    /** Dismissed for a cause that leaves nothing (article 80). */
    case Dismissed = 'dismissed';
    /** Egypt: the company ended a fixed-term contract past its fifth year. */
    case LongTerm = 'long_term';
    /** Egypt: worked past sixty, with no pension for that time. */
    case AfterSixty = 'after_sixty';

    public function isResignation(): bool
    {
        return $this === self::Resigned || $this === self::ResignedFull;
    }

    /**
     * @return list<self>
     */
    public static function of(?string $country): array
    {
        return match ($country) {
            'SA' => [self::Ended, self::Resigned, self::ResignedFull, self::Dismissed],
            'EG' => [self::Ended, self::Resigned, self::Dismissed, self::LongTerm, self::AfterSixty],
            default => [self::Ended, self::Resigned, self::Dismissed],
        };
    }
}
