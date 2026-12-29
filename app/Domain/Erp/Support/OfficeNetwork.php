<?php

namespace App\Domain\Erp\Support;

use App\Domain\Erp\Models\ErpSettings;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * The company's own internet addresses (its office line, or a range of
 * them). When a company lists some, clocking in at the company also has
 * to come from one of them, on top of its place or device check.
 *
 * Unlike a position or a device's cookie, the address isn't something the
 * phone or the browser says: the server sees it. It is only as good as the
 * proxies the server trusts (TRUSTED_PROXIES): trusting every proxy on a
 * server that can be reached without one lets anyone name their address.
 */
class OfficeNetwork
{
    /** Most addresses a company can list. */
    public const MAX = 20;

    /**
     * @return list<string>
     */
    public function addresses(ErpSettings $settings): array
    {
        return array_values(array_filter((array) ($settings->attendance_networks ?? []), 'is_string'));
    }

    public function required(ErpSettings $settings): bool
    {
        return $this->addresses($settings) !== [];
    }

    /** The address this request comes from, as the server sees it. */
    public function current(): ?string
    {
        return app()->bound('request') ? request()->ip() : null;
    }

    /** Whether this request comes from the company, or the company lists none. */
    public function inside(ErpSettings $settings): bool
    {
        $addresses = $this->addresses($settings);
        $ip = $this->current();

        return $addresses === [] || ($ip !== null && IpUtils::checkIp($ip, $addresses));
    }

    /** An address or a range ("41.33.10.0/24") that can be listed. */
    public static function valid(string $value): bool
    {
        [$ip, $bits] = array_pad(explode('/', $value, 2), 2, null);

        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        if ($bits === null) {
            return true;
        }

        $max = str_contains($ip, ':') ? 128 : 32;
        // A range wider than this is not one company's line.
        $min = str_contains($ip, ':') ? 32 : 16;

        return ctype_digit($bits) && (int) $bits >= $min && (int) $bits <= $max;
    }
}
