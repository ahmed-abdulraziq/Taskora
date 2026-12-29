/**
 * Brings the web app's words into the phone app, so both say the same:
 * the sections its code asks for, plus words/*.json under "mobile". Run it
 * from the repository's root after changing either:
 *
 *     npm run mobile:words
 */
import { readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const app = join(dirname(fileURLToPath(import.meta.url)), '..');
const web = join(app, '../resources/js/i18n/locales');
const read = (path) => JSON.parse(readFileSync(path, 'utf8'));

const code = readdirSync(join(app, 'lib'), { recursive: true })
    .filter((name) => name.endsWith('.dart'))
    .map((name) => readFileSync(join(app, 'lib', name), 'utf8'))
    .join('\n');
const asked = new Set(
    [...code.matchAll(/'([a-zA-Z]+)\.[\w.$]/g)].map((match) => match[1]),
);

for (const locale of ['ar', 'en']) {
    const words = Object.fromEntries(
        Object.entries(read(join(web, `${locale}.json`))).filter(
            ([section]) => asked.has(section),
        ),
    );
    words.mobile = read(join(app, `words/${locale}.json`));
    writeFileSync(
        join(app, `assets/words/${locale}.json`),
        `${JSON.stringify(words, null, 1)}\n`,
    );
}
