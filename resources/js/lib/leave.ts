import { daysFrom, isoWeekday } from '@/lib/calendar';
import type { LeavePart } from '@/types';

/**
 * How many days a leave would take while someone picks its dates, the way
 * the server counts: public holidays never, and the week's days off only
 * for a type that counts them. The server counts again when it's sent.
 */
export function leaveDays({
    from,
    to,
    part,
    countsWeekends,
    workWeek,
    holidays,
}: {
    from: string;
    to: string;
    part: LeavePart;
    countsWeekends: boolean;
    workWeek: number[];
    holidays: Record<string, string>;
}): number {
    // Half a day is one day's.
    const last = part === 'full' ? to : from;

    if (!from || !last || last < from) {
        return 0;
    }

    const days = daysFrom(from, last).filter(
        (day) =>
            !holidays[day] &&
            (countsWeekends || workWeek.includes(isoWeekday(day))),
    ).length;

    return part === 'full' ? days : days / 2;
}

/** Which wording a number of days takes; Arabic has one for 3 to 10. */
export function daysKey(days: number): 'half' | 'one' | 'two' | 'few' | 'many' {
    switch (days) {
        case 0.5:
            return 'half';
        case 1:
            return 'one';
        case 2:
            return 'two';
        default:
            return Number.isInteger(days) && days >= 3 && days <= 10
                ? 'few'
                : 'many';
    }
}
