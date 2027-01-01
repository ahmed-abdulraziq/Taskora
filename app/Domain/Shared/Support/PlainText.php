<?php

namespace App\Domain\Shared\Support;

/**
 * Words written by people outside the company, for a line of an email:
 * emails are Markdown, where such words could make a link.
 */
class PlainText
{
    public static function line(?string $text, int $limit = 150): string
    {
        $text = (string) preg_replace(['~\b(?:https?://|www\.)\S*~iu', '/[\[\]()<>*_`#!|\\\\~]+/u', '/\s+/u'], ['', ' ', ' '], (string) $text);

        return mb_strimwidth(trim($text), 0, $limit, '…');
    }
}
