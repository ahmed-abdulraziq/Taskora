/**
 * Date helpers for meetings. Meetings are planned in the company's time
 * zone, whatever the browser's is, so forms read and write wall-clock
 * times there ("2026-12-20T10:00").
 */
function partsIn(iso: string, timezone: string): Record<string, string> {
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: timezone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    }).formatToParts(new Date(iso));

    return Object.fromEntries(parts.map((p) => [p.type, p.value]));
}

/** "2026-12-20T10:00" in the company's time zone. */
export function toLocalInput(iso: string, timezone: string): string {
    const p = partsIn(iso, timezone);

    return `${p.year}-${p.month}-${p.day}T${p.hour}:${p.minute}`;
}

/** "2026-12-20" in the company's time zone. */
export function localDay(iso: string, timezone: string): string {
    return toLocalInput(iso, timezone).slice(0, 10);
}

/** A friendly start time, like "Sun 20 Dec, 10:00", in the company's zone. */
export function formatWhen(
    iso: string,
    timezone: string,
    locale: string,
    withDay = true,
): string {
    return new Intl.DateTimeFormat(locale === 'ar' ? 'ar-EG' : 'en-GB', {
        timeZone: timezone,
        ...(withDay
            ? { weekday: 'short', day: 'numeric', month: 'short' }
            : {}),
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(iso));
}

/** Tomorrow at 10:00, as a starting point for a new meeting. */
export function defaultStart(timezone: string): string {
    const tomorrow = new Date(Date.now() + 24 * 60 * 60 * 1000).toISOString();

    return `${localDay(tomorrow, timezone)}T10:00`;
}
