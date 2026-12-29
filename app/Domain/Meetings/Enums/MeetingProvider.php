<?php

namespace App\Domain\Meetings\Enums;

/**
 * Where a meeting happens: a room, a link pasted from Zoom or anything
 * else, or Microsoft Teams or Google Meet once the company connects its
 * own account.
 */
enum MeetingProvider: string
{
    case InPerson = 'in_person';
    case Link = 'link';
    case Teams = 'teams';
    case GoogleMeet = 'google_meet';

    /**
     * Made on a service the company connects with its own account.
     */
    public function isOnline(): bool
    {
        return $this === self::Teams || $this === self::GoogleMeet;
    }

    /**
     * Whether a join link belongs to this service.
     */
    public function ownsLink(string $url): bool
    {
        if (! str_starts_with(mb_strtolower($url), 'https://')) {
            return false;
        }

        $host = mb_strtolower((string) parse_url($url, PHP_URL_HOST));

        return match ($this) {
            self::Teams => $host === 'teams.microsoft.com' || $host === 'teams.live.com' || str_ends_with($host, '.teams.microsoft.com'),
            self::GoogleMeet => $host === 'meet.google.com' && self::meetCode($url) !== null,
            default => false,
        };
    }

    /**
     * The online service a join link belongs to.
     */
    public static function forLink(string $url): ?self
    {
        foreach (self::online() as $provider) {
            if ($provider->ownsLink($url)) {
                return $provider;
            }
        }

        return null;
    }

    /**
     * The code in a Google Meet link (abc-mnop-xyz).
     */
    public static function meetCode(string $url): ?string
    {
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');

        return preg_match('/^[a-z]{3}-[a-z]{4}-[a-z]{3}$/i', $path) === 1 ? mb_strtolower($path) : null;
    }

    /**
     * @return list<self>
     */
    public static function online(): array
    {
        return array_values(array_filter(self::cases(), fn (self $p) => $p->isOnline()));
    }

    /**
     * @return list<string>
     */
    public static function onlineValues(): array
    {
        return array_map(fn (self $p) => $p->value, self::online());
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $p) => $p->value, self::cases());
    }
}
