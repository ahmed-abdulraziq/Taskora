<?php

namespace App\Domain\Meetings\Summaries;

/**
 * A meeting's text without what captions files (.vtt, .srt) add to it:
 * times, numbers and tags. Who is speaking stays.
 */
class Transcript
{
    /** About three hours of talk. */
    public const MAX = 200_000;

    public static function clean(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\u{FEFF}"], ["\n", "\n", ''], $text);

        if (! str_contains($text, '-->')) {
            return trim($text);
        }

        $text = (string) preg_replace('/<v(?:\.[^\s>]*)?\s+([^>]+)>/u', '$1: ', $text);
        $text = (string) preg_replace('/<\/?[a-z][^>]*>/iu', '', $text);
        $lines = explode("\n", $text);
        $kept = [];

        foreach ($lines as $i => $line) {
            $line = trim($line);
            $next = $lines[$i + 1] ?? '';

            // A line right before a time is that caption's number or id.
            if ($line === '' || str_starts_with($line, 'WEBVTT') || str_contains($line, '-->') || str_contains($next, '-->')) {
                continue;
            }

            $kept[] = $line;
        }

        return implode("\n", $kept);
    }
}
