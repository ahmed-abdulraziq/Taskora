import { describe, expect, it } from 'vitest';
import { byStage, isOpenStage, totalValue } from '@/lib/leads';
import type { Lead } from '@/types';

const lead = (id: number, stage: Lead['stage'], value: string | null) =>
    ({ id, stage, value }) as Lead;

describe('leads', () => {
    it('puts each in its column and keeps the order', () => {
        const columns = byStage([
            lead(3, 'new', null),
            lead(1, 'won', '5'),
            lead(2, 'new', '1'),
        ]);

        expect(columns.new.map((it) => it.id)).toEqual([3, 2]);
        expect(columns.won).toHaveLength(1);
        expect(columns.lost).toEqual([]);
    });

    it('adds up what they are worth', () => {
        expect(
            totalValue([{ value: '0.10' }, { value: '0.20' }, { value: null }]),
        ).toBe(0.3);
    });

    it('knows a closed one', () => {
        expect(isOpenStage('quoted')).toBe(true);
        expect(isOpenStage('lost')).toBe(false);
    });
});
