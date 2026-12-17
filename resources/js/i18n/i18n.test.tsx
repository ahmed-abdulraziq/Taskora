import { act, render, screen } from '@testing-library/react';
import { useTranslation } from 'react-i18next';
import { beforeEach, describe, expect, it } from 'vitest';
import i18n, { directionOf, isLocale, setLocale } from '@/i18n';
import ar from '@/i18n/locales/ar.json';
import en from '@/i18n/locales/en.json';

type Tree = { [key: string]: string | Tree };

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
