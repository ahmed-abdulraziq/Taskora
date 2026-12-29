import { beforeEach, describe, expect, it } from 'vitest';
import i18n, { setLocale } from '@/i18n';
import en from '@/i18n/locales/en.json';
import { repositoryEventSentence } from '@/lib/github';
import { notificationText } from '@/lib/notifications';
import type { RepositoryEventKind } from '@/types';

const plain = (text: string) => text.replace(/[\u2066\u2069]/g, '');

describe('repositoryEventSentence', () => {
    beforeEach(async () => {
        await setLocale('en');
    });

    it('says who did what', () => {
        expect(
            plain(
                repositoryEventSentence(i18n.t, {
                    kind: 'pull_request_merged',
                    author: 'mona',
                    ref: '#12',
                    count: null,
                }),
            ),
        ).toBe('mona merged pull request #12');
    });

    it('has a sentence for every event, in both languages', async () => {
        for (const locale of ['en', 'ar'] as const) {
            await setLocale(locale);

            for (const kind of Object.keys(en.github.events)) {
                const text = repositoryEventSentence(i18n.t, {
                    kind: kind as RepositoryEventKind,
                    author: 'mona',
                    ref: 'main',
                    count: 3,
                });
                expect(text, kind).toContain('main');
                expect(text, kind).not.toContain('{{');
            }
        }
    });

    it('reads in the bell with its repository', () => {
        const { line, detail } = notificationText(
            i18n.t,
            {
                id: '1',
                type: 'github.activity',
                data: {
                    event: 'pushed',
                    repository: 'acme/website',
                    ref: 'main',
                    count: 2,
                    title: 'Fix the footer',
                    by: 'mona',
                },
                read: false,
                created_at: null,
                url: '/',
            },
            (iso) => iso,
        );

        expect(plain(line)).toBe('mona pushed to main (commits: 2)');
        expect(detail).toBe('acme/website · Fix the footer');
    });
});
