import { describe, expect, it } from 'vitest';
import { blocksOf } from './page-blocks';

describe('blocksOf', () => {
    it('groups headings, lists and paragraphs', () => {
        expect(
            blocksOf(
                '# Leave\nAsk early.\nTwo weeks is best.\n\n- Send it\n- Wait\n\n١. أولًا\n2) ثانيًا\n## Later\n- Again',
            ),
        ).toEqual([
            { kind: 'heading', lines: ['Leave'] },
            { kind: 'text', lines: ['Ask early.', 'Two weeks is best.'] },
            { kind: 'bullets', lines: ['Send it', 'Wait'] },
            { kind: 'numbers', lines: ['أولًا', 'ثانيًا'] },
            { kind: 'small', lines: ['Later'] },
            { kind: 'bullets', lines: ['Again'] },
        ]);
    });
});
