<?php

/*
| T-607: every backend line exists in Arabic and English, so nothing falls
| back to the other language. (The interface's own texts are checked in
| resources/js/i18n/i18n.test.tsx.)
*/

/**
 * Every line of a language's files, as file.key.subkey.
 *
 * @return list<string>
 */
function translationKeys(string $locale): array
{
    $keys = [];
    $flatten = function (array $lines, string $prefix) use (&$flatten, &$keys): void {
        foreach ($lines as $key => $line) {
            is_array($line) ? $flatten($line, $prefix.$key.'.') : $keys[] = $prefix.$key;
        }
    };

    foreach (glob(lang_path($locale.'/*.php')) ?: [] as $file) {
        $flatten(require $file, basename($file, '.php').'.');
    }

    // Field names and per-field messages are optional in each language.
    $keys = array_filter($keys, fn (string $key) => ! str_starts_with($key, 'validation.attributes.') && ! str_starts_with($key, 'validation.custom.'));
    sort($keys);

    return array_values($keys);
}

it('has every backend line in both languages', function () {
    expect(translationKeys('ar'))->toBe(translationKeys('en'));
});
