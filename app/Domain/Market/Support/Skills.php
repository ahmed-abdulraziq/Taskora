<?php

namespace App\Domain\Market\Support;

/**
 * The skills of a freelancer or a project: short words, each once.
 */
class Skills
{
    public const MAX = 15;

    /**
     * @param  array<mixed>  $skills
     * @return list<string>
     */
    public static function clean(array $skills): array
    {
        return array_values(collect($skills)
            ->map(fn ($skill) => trim((string) preg_replace('/\s+/u', ' ', (string) $skill)))
            ->filter()
            ->unique(fn (string $skill) => mb_strtolower($skill))
            ->take(self::MAX)
            ->all());
    }
}
