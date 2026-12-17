import { describe, expect, it } from 'vitest';
import {
    formatClock,
    formatDuration,
    formatMinutes,
    parseDuration,
} from '@/lib/duration';

describe('durations', () => {
    it('formats seconds for people', () => {
        expect(formatDuration(0)).toBe('0m');
        expect(formatDuration(45 * 60)).toBe('45m');
        expect(formatDuration(5 * 3600 + 20 * 60)).toBe('5h 20m');
        expect(formatDuration(2 * 3600)).toBe('2h');
        expect(formatClock(5045)).toBe('01:24:05');
        expect(formatMinutes(90)).toBe('1:30');
        expect(formatMinutes(0)).toBe('');
    });

    it('reads what people type', () => {
        expect(parseDuration('1:30')).toBe(90);
        expect(parseDuration('1.5')).toBe(90);
        expect(parseDuration('1,5')).toBe(90);
        expect(parseDuration('2')).toBe(120);
        expect(parseDuration('90m')).toBe(90);
        expect(parseDuration('2h')).toBe(120);
        expect(parseDuration('1h 15m')).toBe(75);
        expect(parseDuration('١:٣٠')).toBe(90);
        expect(parseDuration('')).toBe(0);
        expect(parseDuration('soon')).toBeNull();
    });
});
