import { useTranslation } from 'react-i18next';
import type { Locale } from '@/api/types';
import { useLocale } from './locale';

const TAG: Record<Locale, string> = { ar: 'ar-EG', en: 'en-GB' };
/** Amounts keep Latin digits in Arabic, like the web app's. */
const NUMBERS: Record<Locale, string> = {
    ar: 'ar-EG-u-nu-latn',
    en: 'en-GB',
};

const SHORT: Intl.DateTimeFormatOptions = { day: 'numeric', month: 'short' };
const LONG: Intl.DateTimeFormatOptions = {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
};
const TIME: Intl.DateTimeFormatOptions = { hour: '2-digit', minute: '2-digit' };

/** Today as Y-m-d on the clock of a time zone (the phone's by default). */
export function todayIn(timeZone?: string, now = new Date()): string {
    const parts = Object.fromEntries(
        new Intl.DateTimeFormat('en-US', {
            timeZone,
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
        })
            .formatToParts(now)
            .map((p) => [p.type, p.value]),
    );

    return `${parts.year}-${parts.month}-${parts.day}`;
}

/** A calendar day (Y-m-d) as a date at noon, safe from time zone shifts. */
export function dayToDate(day: string): Date {
    const [year = 0, month = 1, date = 1] = day.split('-').map(Number);

    return new Date(year, month - 1, date, 12);
}

export function dateToDay(date: Date): string {
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

export function shiftMonth(month: string, by: number): string {
    const [year = 0, m = 1] = month.split('-').map(Number);

    return dateToDay(new Date(year, m - 1 + by, 1, 12)).slice(0, 7);
}

/** Which wording a number of days takes; Arabic has one for 3 to 10. */
export function daysKey(days: number): 'half' | 'one' | 'two' | 'few' | 'many' {
    if (days === 0.5) {
        return 'half';
    }

    if (days === 1) {
        return 'one';
    }

    if (days === 2) {
        return 'two';
    }

    return Number.isInteger(days) && days >= 3 && days <= 10 ? 'few' : 'many';
}

/** "Mona Member" as "MM", "منى علي" as "مع". */
export function initials(name: string): string {
    const words = name.trim().split(/\s+/);
    const first = [...(words[0] ?? '')][0] ?? '';
    const last = words.length > 1 ? ([...words.at(-1)!][0] ?? '') : '';

    return (first + last).toLocaleUpperCase();
}

/** Dates and amounts in the app's language. */
export function useFormat() {
    const { locale } = useLocale();
    const { t } = useTranslation();
    const tag = TAG[locale];
    const numbers = NUMBERS[locale];
    const format = (
        value: Date | string,
        options: Intl.DateTimeFormatOptions,
        timeZone?: string,
    ) =>
        new Intl.DateTimeFormat(tag, { ...options, timeZone }).format(
            typeof value === 'string' ? new Date(value) : value,
        );

    return {
        /** A calendar day: "23 Dec". */
        day: (day: string) => format(dayToDate(day), SHORT),
        /** A calendar day in full: "Wednesday 23 December". */
        longDay: (day: string) => format(dayToDate(day), LONG),
        weekday: (day: string) => format(dayToDate(day), { weekday: 'short' }),
        month: (month: string) =>
            format(dayToDate(`${month}-01`), {
                month: 'long',
                year: 'numeric',
            }),
        time: (iso: string, timeZone?: string) => format(iso, TIME, timeZone),
        /** The time for today, otherwise the day. */
        recent: (iso: string) =>
            todayIn(undefined, new Date(iso)) === todayIn()
                ? format(iso, TIME)
                : format(iso, SHORT),
        /** For values that are sometimes only a day. */
        dateOrTime: (value: string) =>
            value.length > 10
                ? format(value, { ...SHORT, ...TIME })
                : format(dayToDate(value), SHORT),
        dateTime: (iso: string) => format(iso, { ...SHORT, ...TIME }),
        number: (n: number) => new Intl.NumberFormat(numbers).format(n),
        percent: (n: number) =>
            new Intl.NumberFormat(numbers, { style: 'percent' }).format(
                n / 100,
            ),
        money: (amount: string | number, currency: string) =>
            new Intl.NumberFormat(numbers, {
                style: 'currency',
                currency,
            }).format(Number(amount)),
        /** "half a day", "3 days". */
        days: (n: number) =>
            t(`erp.people.days.${daysKey(n)}`, {
                n: new Intl.NumberFormat(numbers).format(n),
            }),
    };
}
