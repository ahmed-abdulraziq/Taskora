<?php

namespace App\Domain\Import\Support;

use Carbon\CarbonImmutable;

/**
 * What people type in a cell, as the app keeps it. Something that can't
 * be understood is given back as it was, for the check to refuse.
 */
class CellText
{
    /**
     * "١٬٢٥٠٫٥" and "1,250.50" are 1250.5.
     */
    public static function number(string $text): string
    {
        $plain = str_replace(['٫', '٬', ' '], ['.', ',', ''], self::digits($text));

        // Commas between groups of three; "12,5" could mean either, so no.
        if (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $plain) === 1) {
            $plain = str_replace(',', '', $plain);
        }

        return is_numeric($plain) ? $plain : $text;
    }

    /**
     * Y-m-d, from that, from day/month/year, or from Excel's own number
     * for a day.
     */
    public static function date(string $text): string
    {
        $plain = self::digits($text);

        if (preg_match('/^\d{5}(\.\d+)?$/', $plain) === 1) {
            return CarbonImmutable::create(1899, 12, 30)?->addDays((int) $plain)->toDateString() ?? $text;
        }

        $parts = match (true) {
            preg_match('~^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})(?:[T ].*)?$~', $plain, $m) === 1 => [$m[1], $m[2], $m[3]],
            preg_match('~^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})$~', $plain, $m) === 1 => [$m[3], $m[2], $m[1]],
            default => null,
        };

        if ($parts === null || ! checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0])) {
            return $text;
        }

        return sprintf('%04d-%02d-%02d', $parts[0], $parts[1], $parts[2]);
    }

    /**
     * For comparing words: case, spaces, and the letters Arabic is often
     * typed with either way.
     */
    public static function key(string $text): string
    {
        $text = mb_strtolower(trim((string) preg_replace('/[\s_]+/u', ' ', $text)));
        $text = (string) preg_replace('/[\x{064B}-\x{0652}\x{0640}*:]/u', '', $text);

        return trim(str_replace(['أ', 'إ', 'آ', 'ة', 'ى'], ['ا', 'ا', 'ا', 'ه', 'ي'], $text));
    }

    private static function digits(string $text): string
    {
        return trim(strtr($text, array_combine(
            ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩', '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'],
            array_map(strval(...), [...range(0, 9), ...range(0, 9)]),
        )));
    }
}
