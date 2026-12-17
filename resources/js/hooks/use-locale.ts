import { router } from '@inertiajs/react';
import { useCallback } from 'react';
import { useTranslation } from 'react-i18next';
import type { Direction, Locale } from '@/i18n';
import { directionOf, isLocale, setLocale, defaultLocale } from '@/i18n';
import { update } from '@/routes/locale';

export type UseLocaleReturn = {
    readonly locale: Locale;
    readonly direction: Direction;
    readonly switchLocale: (locale: Locale) => void;
    readonly toggleLocale: () => void;
};

export function useLocale(): UseLocaleReturn {
    const { i18n } = useTranslation();
    const locale = isLocale(i18n.language) ? i18n.language : defaultLocale;

    const switchLocale = useCallback((next: Locale) => {
        // Flip the page right away, then save the choice on the server
        // (a cookie for guests, the user's profile when signed in).
        void setLocale(next);

        router.post(
            update.url(),
            { locale: next },
            { preserveScroll: true, preserveState: true },
        );
    }, []);

    const toggleLocale = useCallback(() => {
        switchLocale(locale === 'ar' ? 'en' : 'ar');
    }, [locale, switchLocale]);

    return {
        locale,
        direction: directionOf(locale),
        switchLocale,
        toggleLocale,
    } as const;
}
