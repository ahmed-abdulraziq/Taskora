import { describe, expect, it } from 'vitest';
import {
    formatDay,
    matchPeople,
    mentionQuery,
    mentionedIds,
    mentionsRoom,
    placeMessage,
    splitMentions,
} from './chat';

const people = [
    { id: 1, name: 'Mona Ali' },
    { id: 2, name: 'Omar Hassan' },
    { id: 3, name: 'منى سمير' },
];

describe('mentionQuery', () => {
    it('finds the mention being typed before the caret', () => {
        expect(mentionQuery('hi @mo', 6)).toEqual({ start: 3, query: 'mo' });
        expect(mentionQuery('@', 1)).toEqual({ start: 0, query: '' });
    });

    it('ignores emails and finished words', () => {
        expect(mentionQuery('mail a@b', 8)).toBeNull();
        expect(mentionQuery('hi @mo there', 12)).toBeNull();
    });
});

describe('matchPeople', () => {
    it('puts names that start with the query first', () => {
        expect(matchPeople(people, 'o').map((p) => p.id)).toEqual([2, 1]);
        expect(matchPeople(people, 'من').map((p) => p.id)).toEqual([3]);
    });
});

describe('mentions', () => {
    it('keeps only the people still named in the text', () => {
        expect(mentionedIds('thanks @Mona Ali and @منى سمير', people)).toEqual([
            1, 3,
        ]);
        expect(mentionedIds('thanks Mona', people)).toEqual([]);
    });

    it('spots @room as a word', () => {
        expect(mentionsRoom('@room please look')).toBe(true);
        expect(mentionsRoom('see @roomba')).toBe(false);
    });

    it('splits text around mentions', () => {
        expect(splitMentions('hey @Mona Ali, ok', ['Mona Ali'])).toEqual([
            { kind: 'text', text: 'hey ' },
            { kind: 'mention', text: '@Mona Ali' },
            { kind: 'text', text: ', ok' },
        ]);
    });
});

describe('formatDay', () => {
    const now = new Date(2026, 11, 23, 9);
    const day = (d: number, h = 23) => new Date(2026, 11, d, h).toISOString();

    it('names recent days and dates older ones', () => {
        expect(formatDay(day(23, 1), 'en', now)).toBe('Today');
        expect(formatDay(day(22), 'en', now)).toBe('Yesterday');
        expect(formatDay(day(20), 'en', now)).toBe('Sunday');
        expect(formatDay(day(3), 'en', now)).toMatch(/Thursday.* 3 December/);
        expect(formatDay(day(23, 1), 'ar', now)).toBe('اليوم');
    });
});

describe('placeMessage', () => {
    const at = (id: number | null, d: number, h: number) => ({
        user: id === null ? null : { id, name: 'x', avatar_url: null },
        created_at: new Date(2026, 11, d, h).toISOString(),
    });

    it('groups what one person sends in a row on the same day', () => {
        expect(placeMessage(at(1, 3, 9), undefined)).toEqual({
            newDay: true,
            grouped: false,
        });
        expect(placeMessage(at(1, 3, 10), at(1, 3, 9)).grouped).toBe(true);
        expect(placeMessage(at(2, 3, 10), at(1, 3, 9)).grouped).toBe(false);
        expect(placeMessage(at(1, 4, 10), at(1, 3, 9))).toEqual({
            newDay: true,
            grouped: false,
        });
        expect(placeMessage(at(null, 3, 10), at(null, 3, 9)).grouped).toBe(
            false,
        );
    });
});
