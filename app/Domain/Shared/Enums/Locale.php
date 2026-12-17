<?php

namespace App\Domain\Shared\Enums;

/**
 * The interface languages Taskora supports.
 */
enum Locale: string
{
    case Arabic = 'ar';
    case English = 'en';

    /**
     * The writing direction of the locale.
     */
    public function direction(): string
    {
        return match ($this) {
            self::Arabic => 'rtl',
            self::English => 'ltr',
        };
    }

    /**
     * The locale used when nothing else applies.
     */
    public static function default(): self
    {
        return self::tryFrom((string) config('app.locale')) ?? self::Arabic;
    }

    /**
     * Every supported locale code.
     *
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_map(fn (self $locale) => $locale->value, self::cases());
    }
}
