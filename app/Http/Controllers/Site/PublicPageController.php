<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;

/**
 * The public pages (T-601, T-602): the landing page and the terms and
 * privacy policy, in Arabic and English. Each page's language has its own
 * address (?lang=ar, ?lang=en) so search engines list both, and the head
 * carries the description, canonical address and hreflang links before
 * any script runs.
 */
class PublicPageController extends Controller
{
    private const LEGAL = ['terms', 'privacy'];

    public function home(): Response
    {
        return Inertia::render('welcome', [
            'canRegister' => Features::enabled(Features::registration()),
        ])->withViewData(['meta' => $this->meta('/', 'site.home')]);
    }

    public function legal(string $page): Response
    {
        abort_unless(in_array($page, self::LEGAL, true), 404);

        return Inertia::render('legal/show', [
            'page' => $page,
            'html' => $this->legalHtml($page, app()->getLocale()),
            'version' => (string) config('taskora.legal.version'),
        ])->withViewData(['meta' => $this->meta('/'.$page, 'site.'.$page)]);
    }

    public function sitemap(): HttpResponse
    {
        $pages = array_map(fn (string $path) => self::address($path), ['/', '/terms', '/privacy']);

        return response()->view('sitemap', ['pages' => $pages], 200, ['Content-Type' => 'application/xml']);
    }

    /**
     * The page's full address, the home page with its slash.
     */
    private static function address(string $path): string
    {
        return $path === '/' ? url('/').'/' : url($path);
    }

    /**
     * The page's text, from resources/legal, as HTML. These are our own
     * files; raw HTML in them is dropped anyway.
     */
    private function legalHtml(string $page, string $locale): string
    {
        $path = resource_path("legal/{$locale}/{$page}.md");

        if (! File::exists($path)) {
            $path = resource_path("legal/en/{$page}.md");
        }

        $contact = (string) (config('taskora.legal.contact') ?: config('mail.from.address'));
        $text = strtr(File::get($path), [
            '{contact}' => $contact,
            '{updated}' => (string) config('taskora.legal.version'),
        ]);

        return Str::markdown($text, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

    /**
     * @return array{title: string, description: string, canonical: string, alternates: array<string, string>, locale: string}
     */
    private function meta(string $path, string $key): array
    {
        $locale = app()->getLocale();
        $base = self::address($path);
        $address = fn (string $lang) => $base.'?lang='.$lang;

        return [
            'title' => (string) __($key.'.title'),
            'description' => (string) __($key.'.description'),
            'canonical' => $address($locale),
            'alternates' => ['ar' => $address('ar'), 'en' => $address('en'), 'x-default' => $base],
            'locale' => $locale === 'ar' ? 'ar_EG' : 'en_US',
        ];
    }
}
