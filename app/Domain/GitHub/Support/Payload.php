<?php

namespace App\Domain\GitHub\Support;

/**
 * Reads values out of what GitHub sends, never trusting their type or size.
 */
class Payload
{
    public static function text(mixed $value, int $max): string
    {
        return is_string($value) ? mb_substr(trim($value), 0, $max) : '';
    }

    /**
     * Only https links are kept: github.com, or the company's own GitHub
     * Enterprise server.
     */
    public static function url(mixed $value): string
    {
        $url = self::text($value, 500);

        return preg_match('#^https://[^\s/]+/#', $url) ? $url : '';
    }

    /**
     * The first line of a commit message or comment.
     */
    public static function firstLine(mixed $value, int $max): string
    {
        $text = self::text($value, 20000);

        return self::text(strtok($text, "\r\n") ?: '', $max);
    }
}
