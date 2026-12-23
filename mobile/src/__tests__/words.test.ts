import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { resources } from '@/i18n';

type Words = { [key: string]: string | Words };

function flat(words: Words, prefix = ''): Map<string, string> {
    return new Map(
        Object.entries(words).flatMap(([key, value]) =>
            typeof value === 'string'
                ? [[prefix + key, value] as const]
                : [...flat(value, `${prefix}${key}.`)],
        ),
    );
}

function sources(folder: string): string[] {
    return readdirSync(folder, { withFileTypes: true }).flatMap((entry) => {
        const path = join(folder, entry.name);

        if (entry.isDirectory()) {
            return entry.name === '__tests__' ? [] : sources(path);
        }

        return /\.tsx?$/.test(entry.name) ? [path] : [];
    });
}

/** Live events that read like a key. */
const EVENTS = ['chat.updated'];

const ar = flat(resources.ar.translation);
const en = flat(resources.en.translation);
const slots = (text = '') => [...text.matchAll(/{{(\w+)}}/g)].map((m) => m[1]);

test('the phone’s own words are in both languages', () => {
    const own = (words: Map<string, string>) =>
        [...words.keys()].filter((key) => key.startsWith('mobile.')).sort();

    expect(own(ar)).toEqual(own(en));

    for (const key of own(en)) {
        expect([key, slots(ar.get(key)).sort()]).toEqual([
            key,
            slots(en.get(key)).sort(),
        ]);
    }
});

test('every word a screen asks for exists', () => {
    const missing: string[] = [];

    for (const path of sources(join(__dirname, '..'))) {
        const code = readFileSync(path, 'utf8');

        // Quoted dotted keys ('time.title') whose first part is a section.
        for (const [, key = ''] of code.matchAll(/'([a-zA-Z]+(?:\.\w+)+)'/g)) {
            const section = key.split('.')[0] ?? '';

            if (
                section in resources.en.translation &&
                !en.has(key) &&
                !EVENTS.includes(key)
            ) {
                missing.push(`${path}: ${key}`);
            }
        }

        // Keys built from a value: `tasks.priorities.${priority}`.
        for (const [, prefix = ''] of code.matchAll(
            /`([a-zA-Z]+(?:\.\w+)*\.)\$\{[^}]+\}`/g,
        )) {
            const known = [...en.keys()].some((key) => key.startsWith(prefix));
            const section = prefix.split('.')[0] ?? '';

            if (section in resources.en.translation && !known) {
                missing.push(`${path}: ${prefix}*`);
            }
        }
    }

    expect(missing).toEqual([]);
});
