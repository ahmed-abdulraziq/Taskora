/**
 * Day arithmetic for the Calendar and the Timeline (T-302, T-303). Days
 * are "Y-m-d" strings on the company's calendar; nothing here depends on
 * the browser's time zone.
 */

const DAY_MS = 24 * 60 * 60 * 1000;

function toUtc(day: string): number {
    const [y, m, d] = day.split('-').map(Number);

    return Date.UTC(y, m - 1, d);
}

function fromUtc(ms: number): string {
    return new Date(ms).toISOString().slice(0, 10);
}

/** The day `count` days after (or before, when negative) `day`. */
export function addDays(day: string, count: number): string {
    return fromUtc(toUtc(day) + count * DAY_MS);
}

/** Whole days from `a` to `b`: 1 when b is the day after a. */
export function daysBetween(a: string, b: string): number {
    return Math.round((toUtc(b) - toUtc(a)) / DAY_MS);
}

/** 0 = Sunday ... 6 = Saturday. */
export function weekday(day: string): number {
    return new Date(toUtc(day)).getUTCDay();
}

/** ISO weekday: 1 = Monday ... 7 = Sunday, as companies store work days. */
export function isoWeekday(day: string): number {
    return weekday(day) === 0 ? 7 : weekday(day);
}

/** The first day of the week holding `day`, for a week starting on `first`. */
export function weekStart(day: string, first: number): string {
    return addDays(day, -((weekday(day) - first + 7) % 7));
}

/** Every day from `from` to `to`, both included. */
export function daysFrom(from: string, to: string): string[] {
    const count = daysBetween(from, to);

    return Array.from({ length: Math.max(0, count + 1) }, (_, i) =>
        addDays(from, i),
    );
}

/** The same day of the month `count` months away, kept inside the month. */
export function addMonths(day: string, count: number): string {
    const [y, m, d] = day.split('-').map(Number);
    const first = new Date(Date.UTC(y, m - 1 + count, 1));
    const last = new Date(
        Date.UTC(first.getUTCFullYear(), first.getUTCMonth() + 1, 0),
    ).getUTCDate();
    first.setUTCDate(Math.min(d, last));

    return first.toISOString().slice(0, 10);
}

/** Minutes since midnight for "HH:MM". */
export function minutesOf(time: string): number {
    const [h, m] = time.split(':').map(Number);

    return h * 60 + m;
}

/** "HH:MM" for minutes since midnight. */
export function timeOf(minutes: number): string {
    const h = Math.floor(minutes / 60);
    const m = minutes % 60;

    return `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}`;
}

/** Another Arabic, such as one with Latin digits, stays as it is. */
function intlLocale(locale: string): string {
    if (locale.startsWith('ar-')) {
        return locale;
    }

    return locale === 'ar' ? 'ar-EG' : 'en-GB';
}

/** A day written for people: "Tue 22 Dec" or its Arabic. */
export function formatDay(
    day: string,
    locale: string,
    options: Intl.DateTimeFormatOptions = {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
    },
): string {
    return new Intl.DateTimeFormat(intlLocale(locale), {
        timeZone: 'UTC',
        ...options,
    }).format(new Date(toUtc(day)));
}

/** "December 2026" or "ديسمبر ٢٠٢٦". */
export function formatMonth(day: string, locale: string): string {
    return formatDay(day, locale, { month: 'long', year: 'numeric' });
}

/** A time of day, like "09:00", written for people. */
export function formatTime(minutes: number, locale: string): string {
    return new Intl.DateTimeFormat(intlLocale(locale), {
        timeZone: 'UTC',
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(minutes * 60 * 1000));
}

/** The short names of the seven days, starting on `first`. */
export function weekdayNames(first: number, locale: string): string[] {
    // 2023-01-01 was a Sunday.
    return Array.from({ length: 7 }, (_, i) =>
        formatDay(addDays('2023-01-01', (first + i) % 7), locale, {
            weekday: 'short',
        }),
    );
}

export type Span = { start: number; end: number };

/**
 * Puts items that overlap in time on separate lanes, each on the first
 * lane where it fits (T-302). Items are spans with an inclusive start and
 * an exclusive end. Returns each item's lane, in the order given, and how
 * many lanes there are.
 */
export function packLanes(spans: Span[]): { lanes: number[]; count: number } {
    const order = spans
        .map((span, index) => ({ ...span, index }))
        .sort((a, b) => a.start - b.start || b.end - a.end);
    const ends: number[] = [];
    const lanes: number[] = Array.from({ length: spans.length }, () => 0);

    for (const item of order) {
        let lane = ends.findIndex((end) => end <= item.start);

        if (lane === -1) {
            lane = ends.length;
            ends.push(item.end);
        } else {
            ends[lane] = item.end;
        }

        lanes[item.index] = lane;
    }

    return { lanes, count: ends.length };
}

/**
 * A task's days on the calendar: from its start to its due date, or the
 * one day it has.
 */
export function taskDays(task: {
    starts_on: string | null;
    due_on: string | null;
}): { first: string; last: string } | null {
    const first = task.starts_on ?? task.due_on;
    const last = task.due_on ?? task.starts_on;

    if (!first || !last) {
        return null;
    }

    return last < first ? { first: last, last: first } : { first, last };
}

/**
 * Moves a task by whole days, keeping how long it runs: both dates move.
 */
export function shiftTask(
    task: { starts_on: string | null; due_on: string | null },
    days: number,
): { starts_on?: string; due_on?: string } {
    return {
        ...(task.starts_on ? { starts_on: addDays(task.starts_on, days) } : {}),
        ...(task.due_on ? { due_on: addDays(task.due_on, days) } : {}),
    };
}
