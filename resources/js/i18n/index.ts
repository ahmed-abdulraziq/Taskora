import { router } from '@inertiajs/react';
import i18n from 'i18next';
import { initReactI18next } from 'react-i18next';
import ar from './locales/ar.json';
import en from './locales/en.json';

export const locales = ['ar', 'en'] as const;

export type Locale = (typeof locales)[number];

export type Direction = 'rtl' | 'ltr';

export const defaultLocale: Locale = 'ar';

export function isLocale(value: unknown): value is Locale {
    return typeof value === 'string' && locales.includes(value as Locale);
}

export function directionOf(locale: Locale): Direction {
    return locale === 'ar' ? 'rtl' : 'ltr';
}

/**
 * Point <html lang dir> at the locale, so the whole page (Tailwind's
 * logical utilities, Radix, native inputs) flips between RTL and LTR.
 */
export function applyDocumentLocale(locale: Locale): void {
    if (typeof document === 'undefined') {
        return;
    }

    document.documentElement.lang = locale;
    document.documentElement.dir = directionOf(locale);
}

/**
 * Switch the interface language in place, with no page reload.
 */
export async function setLocale(locale: Locale): Promise<void> {
    applyDocumentLocale(locale);

    if (i18n.language !== locale) {
        await i18n.changeLanguage(locale);
    }
}

function initialLocale(): Locale {
    if (typeof document !== 'undefined') {
        const lang = document.documentElement.lang;

        if (isLocale(lang)) {
            return lang;
        }
    }

    return defaultLocale;
}

void i18n.use(initReactI18next).init({
    resources: {
        ar: { translation: ar },
        en: { translation: en },
    },
    lng: initialLocale(),
    fallbackLng: 'en',
    supportedLngs: [...locales],
    // Keys are nested with "." only; ":" stays plain text.
    nsSeparator: false,
    interpolation: {
        // React already escapes rendered values.
        escapeValue: false,
    },
    returnNull: false,
});

// The server decides the locale on each visit (saved choice, cookie or
// browser). Follow it when it changes, e.g. after signing in.
if (typeof window !== 'undefined') {
    router.on('navigate', (event) => {
        const locale = event.detail.page.props.locale;

        if (isLocale(locale)) {
            void setLocale(locale);
        }
    });
}

export default i18n;
