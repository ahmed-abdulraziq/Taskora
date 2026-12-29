import { router } from '@inertiajs/react';
import { useCallback } from 'react';
import { useTranslation } from 'react-i18next';
import type { Direction, Locale } from '@/i18n';
import { directionOf, isLocale, setLocale, defaultLocale } from '@/i18n';
import { update } from '@/routes/locale';

const LANG_PARAM = 'lang';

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

        // The public pages carry their language in the address (?lang=):
        // follow the choice there too, or the page would come back as before.
        const url = new URL(window.location.href);

        if (url.searchParams.has(LANG_PARAM)) {
            url.searchParams.set(LANG_PARAM, next);
            window.history.replaceState(window.history.state, '', url);
        }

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
