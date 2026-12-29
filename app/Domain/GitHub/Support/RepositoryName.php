<?php

namespace App\Domain\GitHub\Support;

/**
 * A repository as owner/name, from what someone typed or pasted: the name
 * itself, its page's address, or the address it is cloned from.
 */
class RepositoryName
{
    public static function parse(string $input): ?string
    {
        $name = trim($input);
        $name = (string) preg_replace('#^(?:https?://(?:[^/\s@]+@)?[^/\s]+/|ssh://git@[^/\s]+/|git@[^:\s]+:|(?:www\.)?github\.com/)#i', '', $name);
        $name = (string) preg_replace('#[?\#].*$#', '', $name);

        if (! preg_match('#^([A-Za-z0-9](?:[A-Za-z0-9_-]{0,99}))/([A-Za-z0-9._-]{1,100})(?:/.*)?$#', $name, $m)) {
            return null;
        }

        $repository = (string) preg_replace('/\.git$/i', '', $m[2]);

        return in_array($repository, ['', '.', '..'], true) ? null : $m[1].'/'.$repository;
    }

    public static function key(string $name): string
    {
        return mb_strtolower($name);
    }
}
