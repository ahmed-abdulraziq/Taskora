<?php

namespace App\Domain\Collaboration\Support;

/**
 * A stored notification as one sentence, for the digest email and for
 * pushes to the phone. The language is the app's own unless one is given.
 */
class NotificationText
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function line(string $type, array $data, ?string $locale = null): string
    {
        $ref = isset($data['project_key'], $data['number'])
            ? $data['project_key'].'-'.$data['number']
            : ($data['project_key'] ?? '');

        return (string) __('collaboration.mail.lines.'.$type, [
            'by' => $data['by'] ?? __('collaboration.someone', [], $locale),
            'ref' => $ref,
            'title' => $data['title'] ?? $data['ref'] ?? '',
            'date' => $data['due_on'] ?? '',
            'repository' => $data['repository'] ?? '',
        ], $locale);
    }
}
