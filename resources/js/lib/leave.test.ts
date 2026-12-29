import { describe, expect, it } from 'vitest';
import { daysKey, leaveDays } from '@/lib/leave';

describe('leave days', () => {
    // The same leave as ErpLeaveTest on the server: Thursday to Tuesday,
    // over a weekend and a holiday.
    const leave = {
        from: '2027-02-18',
        to: '2027-02-23',
        part: 'full' as const,
        countsWeekends: false,
        workWeek: [7, 1, 2, 3, 4],
        holidays: { '2027-02-22': 'Founding day' },
    };

    it('leaves out holidays, and days off unless the type counts them', () => {
        expect(leaveDays(leave)).toBe(3);
        expect(leaveDays({ ...leave, countsWeekends: true })).toBe(5);
    });

    it('takes half a day from the first day only', () => {
        expect(leaveDays({ ...leave, part: 'morning' })).toBe(0.5);
        expect(
            leaveDays({ ...leave, part: 'morning', from: '2027-02-19' }),
        ).toBe(0);
    });

    it('is nothing while the dates are missing or the wrong way round', () => {
        expect(leaveDays({ ...leave, to: '' })).toBe(0);
        expect(leaveDays({ ...leave, to: '2027-02-17' })).toBe(0);
    });

    it('picks the wording for a number of days', () => {
        expect([0.5, 1, 2, 3, 10, 11, 2.5, 0].map(daysKey)).toEqual([
            'half',
            'one',
            'two',
            'few',
            'few',
            'many',
            'many',
            'many',
        ]);
    });
});
