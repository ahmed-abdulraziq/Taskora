<?php

namespace App\Domain\Files\Enums;

/**
 * How far someone can go with a folder or file. Each level includes the
 * ones below it: Manage > Edit > Comment > View.
 *
 * - View: see it, open and download it (unless a share forbids downloads).
 * - Comment: View, plus comment on it.
 * - Edit: upload, new versions, rename, move, make folders.
 * - Manage: Edit, plus delete, share, restrict and change access.
 */
enum AccessLevel: string
{
    case View = 'view';
    case Comment = 'comment';
    case Edit = 'edit';
    case Manage = 'manage';

    public function rank(): int
    {
        return match ($this) {
            self::View => 1,
            self::Comment => 2,
            self::Edit => 3,
            self::Manage => 4,
        };
    }

    public function includes(self $other): bool
    {
        return $this->rank() >= $other->rank();
    }

    public static function max(?self $a, ?self $b): ?self
    {
        if (! $a || ! $b) {
            return $a ?? $b;
        }

        return $a->rank() >= $b->rank() ? $a : $b;
    }

    public static function min(?self $a, self $cap): ?self
    {
        return $a && $a->rank() > $cap->rank() ? $cap : $a;
    }

    /**
     * Levels that can be given to a Guest or an outside email.
     *
     * @return list<self>
     */
    public static function forGuests(): array
    {
        return [self::View, self::Comment];
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $l) => $l->value, self::cases());
    }
}
