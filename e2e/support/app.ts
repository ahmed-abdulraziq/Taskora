import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { expect, type Page } from '@playwright/test';
import { mailLog, root } from './server';

type Messages = { [key: string]: string | Messages };

const catalogs: Record<string, Messages> = {};

function catalog(language: string): Messages {
    catalogs[language] ??= JSON.parse(
        readFileSync(
            resolve(root, `resources/js/i18n/locales/${language}.json`),
            'utf8',
        ),
    ) as Messages;

    return catalogs[language];
}

/**
 * The interface text for a key, as the app shows it in that language, so
 * the tests find buttons by what a person reads.
 */
export function translator(language: string) {
    return (key: string, values: Record<string, string> = {}): string => {
        let node: string | Messages = catalog(language);

        for (const part of key.split('.')) {
            if (typeof node === 'string' || !(part in node)) {
                throw new Error(`No "${key}" in ${language}.json`);
            }

            node = node[part];
        }

        if (typeof node !== 'string') {
            throw new Error(`"${key}" in ${language}.json is not text`);
        }

        return node.replace(/\{\{\s*(\w+)\s*\}\}/g, (_, name: string) =>
            name in values ? values[name] : `{{${name}}}`,
        );
    };
}

/**
 * The newest email-verification link sent to an address. Mail goes to the
 * log in these tests, encoded as quoted-printable.
 */
export async function verificationLink(email: string): Promise<string> {
    let link: string | undefined;

    await expect
        .poll(
            () => {
                const log = readFileSync(mailLog, 'utf8')
                    .replace(/=\r?\n/g, '')
                    .replace(/=3D/g, '=')
                    .replace(/&amp;/g, '&');
                const sent = log.lastIndexOf(email);
                link =
                    sent === -1
                        ? undefined
                        : /https?:\/\/[^\s"'<>]+\/email\/verify\/[^\s"'<>]+/.exec(
                              log.slice(sent),
                          )?.[0];

                return link;
            },
            { message: `a verification email to ${email}` },
        )
        .toBeTruthy();

    return link as string;
}

/**
 * Waits for Inertia to finish the visit or form post in flight.
 */
export async function settled(page: Page): Promise<void> {
    await page.waitForLoadState('networkidle');
}
