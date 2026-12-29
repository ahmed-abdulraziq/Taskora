import { act, render, screen } from '@testing-library/react';
import { useTranslation } from 'react-i18next';
import { beforeEach, describe, expect, it } from 'vitest';
import i18n, { directionOf, isLocale, setLocale } from '@/i18n';
import ar from '@/i18n/locales/ar.json';
import en from '@/i18n/locales/en.json';

type Tree = { [key: string]: string | Tree };

// The app's own code, to find the keys it asks for by name (T-607).
const sources = import.meta.glob<string>(
    [
        '../**/*.{ts,tsx}',
        '!../**/*.d.ts',
        '!../routes/**',
        '!../actions/**',
        '!../wayfinder/**',
    ],
    { query: '?raw', import: 'default', eager: true },
);

function keysOf(tree: Tree, prefix = ''): string[] {
    return Object.entries(tree).flatMap(([key, value]) =>
        typeof value === 'string'
            ? [`${prefix}${key}`]
            : keysOf(value, `${prefix}${key}.`),
    );
}

function Greeting() {
    const { t } = useTranslation();

    return <p>{t('nav.dashboard')}</p>;
}

describe('i18n', () => {
    beforeEach(async () => {
        await act(() => setLocale('ar'));
    });

    it('has the same keys in Arabic and English', () => {
        expect(keysOf(ar as Tree).sort()).toEqual(keysOf(en as Tree).sort());
    });

    it('has every key the code asks for by name', () => {
        const known = new Set(keysOf(en as Tree));
        const exists = (key: string) =>
            known.has(key) ||
            known.has(`${key}_one`) ||
            known.has(`${key}_other`);
        const asked = /\bt\(\s*['"]([a-zA-Z][\w-]*(?:\.[\w-]+)+)['"]/g;
        const missing: string[] = [];

        const files = Object.entries(sources);
        expect(files.length).toBeGreaterThan(100);

        for (const [file, source] of files) {
            for (const match of source.matchAll(asked)) {
                if (!exists(match[1])) {
                    missing.push(`${match[1]} (${file})`);
                }
            }
        }

        expect(missing).toEqual([]);
    });

    it('knows which way each language reads', () => {
        expect(directionOf('ar')).toBe('rtl');
        expect(directionOf('en')).toBe('ltr');
        expect(isLocale('ar')).toBe(true);
        expect(isLocale('fr')).toBe(false);
    });

    it('switches the page between RTL and LTR without a reload', async () => {
        render(<Greeting />);

        expect(screen.getByText('لوحة التحكم')).toBeInTheDocument();
        expect(document.documentElement.dir).toBe('rtl');
        expect(document.documentElement.lang).toBe('ar');

        await act(() => setLocale('en'));

        expect(screen.getByText('Dashboard')).toBeInTheDocument();
        expect(document.documentElement.dir).toBe('ltr');
        expect(document.documentElement.lang).toBe('en');
        expect(i18n.language).toBe('en');
    });
});
