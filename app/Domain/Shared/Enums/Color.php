<?php

namespace App\Domain\Shared\Enums;

/**
 * The named colours projects, statuses, labels and teams can take. The UI
 * maps each name to its own light and dark shades, so a stored colour
 * never fights the theme.
 */
enum Color: string
{
    case Gray = 'gray';
    case Red = 'red';
    case Orange = 'orange';
    case Amber = 'amber';
    case Green = 'green';
    case Teal = 'teal';
    case Blue = 'blue';
    case Indigo = 'indigo';
    case Purple = 'purple';
    case Pink = 'pink';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
