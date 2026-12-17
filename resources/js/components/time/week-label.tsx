import { useLocale } from '@/hooks/use-locale';

function toDate(day: string): Date {
    const [y, m, d] = day.split('-').map(Number);

    return new Date(y, m - 1, d);
}

/** Formats days in the interface language. */
export function useDayFormat() {
    const { locale } = useLocale();
    const tag = locale === 'ar' ? 'ar-EG' : 'en-GB';

    return {
        weekday: (day: string) =>
            new Intl.DateTimeFormat(tag, { weekday: 'short' }).format(
                toDate(day),
            ),
        dayNumber: (day: string) =>
            new Intl.DateTimeFormat(tag, { day: 'numeric' }).format(
                toDate(day),
            ),
        short: (day: string) =>
            new Intl.DateTimeFormat(tag, {
                day: 'numeric',
                month: 'short',
            }).format(toDate(day)),
        long: (day: string) =>
            new Intl.DateTimeFormat(tag, {
                weekday: 'short',
                day: 'numeric',
                month: 'short',
            }).format(toDate(day)),
        month: (month: string) =>
            new Intl.DateTimeFormat(tag, { month: 'short' }).format(
                toDate(`${month}-01`),
            ),
        range: (from: string, to: string) =>
            new Intl.DateTimeFormat(tag, {
                day: 'numeric',
                month: 'short',
                year: 'numeric',
            }).formatRange(toDate(from), toDate(to)),
    };
}
