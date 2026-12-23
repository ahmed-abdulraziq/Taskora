<?php

namespace App\Domain\Companies\Support;

/**
 * Reads a domain's DNS TXT records (T-119). Tests swap it for a fake.
 */
class DnsTxtLookup
{
    /**
     * @return list<string>
     */
    public function records(string $domain): array
    {
        $records = @dns_get_record($domain, DNS_TXT);

        if (! is_array($records)) {
            return [];
        }

        $out = [];

        foreach ($records as $record) {
            $text = $record['txt'] ?? (isset($record['entries']) && is_array($record['entries']) ? implode('', $record['entries']) : null);

            if (is_string($text)) {
                $out[] = trim($text);
            }
        }

        return $out;
    }
}
