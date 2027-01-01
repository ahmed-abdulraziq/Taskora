<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * What a public page's head says to search engines: its title, its
 * description and its address in each language (?lang=ar, ?lang=en).
 */
class PageMeta
{
    /**
     * @return array{title: string, description: string, canonical: string, alternates: array<string, string>, locale: string, index: bool}
     */
    public static function of(string $path, string $title, string $description, bool $index = true): array
    {
        $locale = app()->getLocale();
        $base = self::address($path);
        $address = fn (string $lang) => $base.'?lang='.$lang;

        return [
            'title' => $title,
            'description' => Str::limit((string) Str::of($description)->squish(), 300, '…'),
            'canonical' => $address($locale),
            'alternates' => ['ar' => $address('ar'), 'en' => $address('en'), 'x-default' => $base],
            'locale' => $locale === 'ar' ? 'ar_EG' : 'en_US',
            'index' => $index,
        ];
    }

    /**
     * The page's full address, the home page with its slash.
     */
    public static function address(string $path): string
    {
        return $path === '/' ? url('/').'/' : url($path);
    }
}
