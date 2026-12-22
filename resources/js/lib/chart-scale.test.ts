import { describe, expect, it } from 'vitest';
import { labelled, ticks } from './chart-scale';

describe('ticks', () => {
    it('rounds the axis up to clean steps from zero', () => {
        expect(ticks(21)).toEqual([0, 10, 20, 30]);
        expect(ticks(8)).toEqual([0, 5, 10]);
        expect(ticks(3)).toEqual([0, 1, 2, 3]);
        expect(ticks(0)).toEqual([0, 1]);
    });
});

describe('labelled', () => {
    it('labels at most about six points, always the first and last', () => {
        const fourteen = labelled(14);

        expect(fourteen.has(0)).toBe(true);
        expect(fourteen.has(13)).toBe(true);
        expect(fourteen.size).toBeLessThanOrEqual(7);
        // No label right next to the last one.
        expect(fourteen.has(12)).toBe(false);
        expect([...labelled(3)].sort((a, b) => a - b)).toEqual([0, 1, 2]);
    });
});
