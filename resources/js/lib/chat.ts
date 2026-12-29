import type { ChatMessage, ColorName } from '@/types';

/**
 * Helpers for chat messages: finding the @mention being typed, which
 * people a message mentions, splitting text so mentions and task
 * references can be shown apart, and laying messages out by day and
 * sender.
 */

/** Typed as "@room" to notify everyone in a room or group. */
export const ROOM_MENTION = 'room';

type Named = { id: number; name: string };

export type Segment =
    | { kind: 'text'; text: string }
    | { kind: 'mention'; text: string };

/** The "@na" being typed just before the caret, if any. */
export function mentionQuery(
    text: string,
    caret: number,
): { start: number; query: string } | null {
    const before = text.slice(0, caret);
    const match = /(^|\s)@([^\s@]{0,30})$/u.exec(before);

    if (!match) {
        return null;
    }

    const query = match[2] ?? '';

    return { start: caret - query.length - 1, query };
}

/** People whose name matches the query, best matches first. */
export function matchPeople<T extends Named>(
    people: T[],
    query: string,
    limit = 6,
): T[] {
    const q = query.toLocaleLowerCase();

    if (q === '') {
        return people.slice(0, limit);
    }

    const starts = people.filter((p) =>
        p.name.toLocaleLowerCase().startsWith(q),
    );
    const contains = people.filter(
        (p) => !starts.includes(p) && p.name.toLocaleLowerCase().includes(q),
    );

    return [...starts, ...contains].slice(0, limit);
}

/** The people still mentioned by name ("@Mona Ali") in the text. */
export function mentionedIds(text: string, people: Named[]): number[] {
    return people.filter((p) => text.includes(`@${p.name}`)).map((p) => p.id);
}

/** Whether the text mentions the whole room. */
export function mentionsRoom(text: string): boolean {
    return new RegExp(`(^|\\s)@${ROOM_MENTION}(?![\\p{L}\\p{N}_])`, 'u').test(
        text,
    );
}

function escape(text: string): string {
    return text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

/** Splits a message so mentions of the given names stand out. */
export function splitMentions(text: string, names: string[]): Segment[] {
    const tokens = [...names, ROOM_MENTION]
        .filter(Boolean)
        .sort((a, b) => b.length - a.length)
        .map((name) => `@${escape(name)}`);
    const pattern = new RegExp(`(${tokens.join('|')})`, 'gu');
    const segments: Segment[] = [];
    let last = 0;

    for (const match of text.matchAll(pattern)) {
        const index = match.index ?? 0;

        if (index > last) {
            segments.push({ kind: 'text', text: text.slice(last, index) });
        }

        segments.push({ kind: 'mention', text: match[0] });
        last = index + match[0].length;
    }

    if (last < text.length) {
        segments.push({ kind: 'text', text: text.slice(last) });
    }

    return segments;
}

/** "10:42", or "Mon 10:42" / "3 Dec" for older messages. */
export function formatMessageTime(
    iso: string,
    locale: string,
    now: Date = new Date(),
): string {
    const date = new Date(iso);
    const tag = locale === 'ar' ? 'ar-EG' : 'en-GB';
    const sameDay = date.toDateString() === now.toDateString();
    const days = (now.getTime() - date.getTime()) / 86_400_000;

    if (sameDay) {
        return new Intl.DateTimeFormat(tag, {
            hour: '2-digit',
            minute: '2-digit',
        }).format(date);
    }

    if (days < 6) {
        return new Intl.DateTimeFormat(tag, {
            weekday: 'short',
            hour: '2-digit',
            minute: '2-digit',
        }).format(date);
    }

    return new Intl.DateTimeFormat(tag, {
        day: 'numeric',
        month: 'short',
    }).format(date);
}

const DAY_MS = 86_400_000;

function localeTag(locale: string): string {
    return locale === 'ar' ? 'ar-EG' : 'en-GB';
}

/** "10:42": the day is on the separator above the messages. */
export function formatClock(iso: string, locale: string): string {
    return new Intl.DateTimeFormat(localeTag(locale), {
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(iso));
}

/** "Today", "Yesterday", "Monday", or "Monday 3 December" further back. */
export function formatDay(
    iso: string,
    locale: string,
    now: Date = new Date(),
): string {
    const date = new Date(iso);
    const midnight = (d: Date) =>
        Date.UTC(d.getFullYear(), d.getMonth(), d.getDate());
    const days = (midnight(now) - midnight(date)) / DAY_MS;
    const tag = localeTag(locale);

    if (days === 0 || days === 1) {
        const text = new Intl.RelativeTimeFormat(tag, {
            numeric: 'auto',
        }).format(-days, 'day');

        return text.charAt(0).toLocaleUpperCase(tag) + text.slice(1);
    }

    return new Intl.DateTimeFormat(tag, {
        weekday: 'long',
        ...(days > 0 && days < 7 ? {} : { day: 'numeric', month: 'long' }),
        ...(date.getFullYear() === now.getFullYear()
            ? {}
            : { year: 'numeric' }),
    }).format(date);
}

type Placed = Pick<ChatMessage, 'user' | 'created_at'>;

/**
 * Where a message sits after the one before it: whether it opens a new
 * day, and whether it carries on the same person's run of messages.
 */
export function placeMessage(
    message: Placed,
    previous: Placed | undefined,
): { newDay: boolean; grouped: boolean } {
    const newDay =
        !previous ||
        new Date(previous.created_at).toDateString() !==
            new Date(message.created_at).toDateString();

    return {
        newDay,
        grouped:
            !newDay &&
            message.user !== null &&
            message.user.id === previous?.user?.id,
    };
}

const PERSON_COLORS: ColorName[] = [
    'blue',
    'orange',
    'green',
    'purple',
    'pink',
    'teal',
    'amber',
];

/** The same colour for a person everywhere in chat. */
export function personColor(id: number): ColorName {
    return PERSON_COLORS[id % PERSON_COLORS.length] ?? 'blue';
}
