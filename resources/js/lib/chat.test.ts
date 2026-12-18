import { describe, expect, it } from 'vitest';
import {
    matchPeople,
    mentionQuery,
    mentionedIds,
    mentionsRoom,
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
