<?php

namespace App\Domain\Erp\Support;

/**
 * The registered details of a company or a client: what an official
 * document has to carry about each side.
 */
class LegalDetails
{
    /**
     * Known fields only, trimmed, empty ones dropped.
     *
     * @param  array<mixed>  $legal
     * @return array<string, string>|null
     */
    public static function clean(array $legal): ?array
    {
        $clean = [];

        foreach (Erp::LEGAL_FIELDS as $field) {
            $value = $legal[$field] ?? null;

            if (is_string($value) && trim($value) !== '') {
                $clean[$field] = $field === 'country' ? strtoupper(trim($value)) : trim($value);
            }
        }

        return $clean ?: null;
    }

    /**
     * The address on one line: "3821 King Fahd Rd, Olaya, Riyadh 12211".
     *
     * @param  array<string, mixed>|null  $legal
     */
    public static function address(?array $legal, string $separator = ', '): ?string
    {
        $legal ??= [];
        $join = fn (string ...$keys) => trim(implode(' ', array_filter(array_map(fn ($k) => (string) ($legal[$k] ?? ''), $keys), fn ($v) => $v !== '')));
        $parts = array_filter([$join('building', 'street'), $join('district'), $join('city', 'postal_code')], fn ($v) => $v !== '');

        return $parts === [] ? null : implode($separator, $parts);
    }
}
