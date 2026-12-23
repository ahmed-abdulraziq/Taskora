import '@/lib/intl';
import i18n from 'i18next';
import { initReactI18next } from 'react-i18next';
import webAr from '@web/i18n/locales/ar.json';
import webEn from '@web/i18n/locales/en.json';
import ar from './ar.json';
import en from './en.json';

/**
 * The web app's words, plus what only the phone says under "mobile". Add a
 * key here only when the web app has no words for it.
 */
export const resources = {
    ar: { translation: { ...webAr, mobile: ar } },
    en: { translation: { ...webEn, mobile: en } },
};

// eslint-disable-next-line import/no-named-as-default-member
void i18n.use(initReactI18next).init({
    resources,
    lng: 'ar',
    fallbackLng: 'en',
    interpolation: { escapeValue: false },
    returnNull: false,
});

export default i18n;
