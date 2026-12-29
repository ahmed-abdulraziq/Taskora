import { describe, expect, it } from 'vitest';
import {
    addDays,
    addMonths,
    daysBetween,
    daysFrom,
    isoWeekday,
    packLanes,
    shiftTask,
    taskDays,
    weekStart,
} from '@/lib/calendar';
import { movedStart } from '@/lib/schedule-moves';

describe('day arithmetic', () => {
    it('adds days across months and years', () => {
        expect(addDays('2026-12-31', 1)).toBe('2027-01-01');
        expect(addDays('2027-03-01', -1)).toBe('2027-02-28');
        expect(daysBetween('2026-12-22', '2027-01-05')).toBe(14);
    });

    it('finds the start of the week for each company setting', () => {
        // 2026-12-22 is a Tuesday.
        expect(weekStart('2026-12-22', 0)).toBe('2026-12-20');
        expect(weekStart('2026-12-22', 1)).toBe('2026-12-21');
        expect(weekStart('2026-12-22', 6)).toBe('2026-12-19');
        expect(weekStart('2026-12-19', 6)).toBe('2026-12-19');
        expect(isoWeekday('2026-12-20')).toBe(7);
    });

    it('keeps month steps inside the month', () => {
        expect(addMonths('2027-01-31', 1)).toBe('2027-02-28');
        expect(addMonths('2026-12-15', 1)).toBe('2027-01-15');
        expect(daysFrom('2026-12-30', '2027-01-02')).toEqual([
            '2026-12-30',
            '2026-12-31',
            '2027-01-01',
            '2027-01-02',
        ]);
    });
});

describe('lanes', () => {
    it('puts overlapping items on separate lanes and reuses free ones', () => {
        const { lanes, count } = packLanes([
            { start: 0, end: 3 },
            { start: 1, end: 2 },
            { start: 3, end: 5 },
            { start: 2, end: 4 },
        ]);

        expect(count).toBe(2);
        expect(lanes).toEqual([0, 1, 0, 1]);
    });

    it('needs no lanes for nothing', () => {
        expect(packLanes([])).toEqual({ lanes: [], count: 0 });
    });
});

describe('task dates', () => {
    it('spans a task from its start to its due date', () => {
        expect(
            taskDays({ starts_on: '2026-12-20', due_on: '2026-12-24' }),
        ).toEqual({
            first: '2026-12-20',
            last: '2026-12-24',
        });
        expect(taskDays({ starts_on: null, due_on: '2026-12-24' })).toEqual({
            first: '2026-12-24',
            last: '2026-12-24',
        });
        expect(taskDays({ starts_on: null, due_on: null })).toBeNull();
    });

    it('moves both dates together', () => {
        expect(
            shiftTask({ starts_on: '2026-12-20', due_on: '2026-12-24' }, 2),
        ).toEqual({
            starts_on: '2026-12-22',
            due_on: '2026-12-26',
        });
        expect(
            shiftTask({ starts_on: null, due_on: '2026-12-24' }, -1),
        ).toEqual({
            due_on: '2026-12-23',
        });
    });
});

describe('moving meetings', () => {
    it('moves the wall-clock start in the company’s zone, across days', () => {
        // 08:00 UTC is 10:00 in Cairo.
        expect(
            movedStart('2026-12-20T08:00:00+00:00', 'Africa/Cairo', 90),
        ).toBe('2026-12-20T11:30');
        expect(
            movedStart('2026-12-20T08:00:00+00:00', 'Africa/Cairo', 15 * 60),
        ).toBe('2026-12-21T01:00');
        expect(
            movedStart('2026-12-20T08:00:00+00:00', 'Africa/Cairo', -2 * 1440),
        ).toBe('2026-12-18T10:00');
    });
});
