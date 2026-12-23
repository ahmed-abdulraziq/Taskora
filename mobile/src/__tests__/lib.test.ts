import {
    dateToDay,
    daysKey,
    dayToDate,
    initials,
    shiftMonth,
    todayIn,
} from '@/lib/format';
import { screenFor } from '@/lib/push';
import { normalizeServer } from '@/lib/server';
import { canJoin } from '@/features/meetings';
import type { Meeting } from '@/api/types';

test('a typed server address', () => {
    expect(normalizeServer(' taskora.example.com/ ')).toBe(
        'https://taskora.example.com',
    );
    expect(normalizeServer('https://a.example.com/')).toBe(
        'https://a.example.com',
    );
    expect(normalizeServer('192.168.1.5:8000')).toBe('http://192.168.1.5:8000');
    expect(normalizeServer('taskora.test')).toBe('http://taskora.test');
    // Only addresses on the local network go without HTTPS.
    expect(normalizeServer('172.32.0.1')).toBe('https://172.32.0.1');
    expect(normalizeServer('10.example.com')).toBe('https://10.example.com');
    expect(normalizeServer('  ')).toBe('');
});

test('calendar days', () => {
    const late = new Date('2026-12-23T22:30:00Z');

    expect(todayIn('Africa/Cairo', late)).toBe('2026-12-24');
    expect(todayIn('UTC', late)).toBe('2026-12-23');
    expect(dateToDay(dayToDate('2026-03-01'))).toBe('2026-03-01');
    expect(shiftMonth('2026-01', -1)).toBe('2025-12');
    expect(shiftMonth('2026-12', 1)).toBe('2027-01');
});

test('how days are counted in words', () => {
    expect([0.5, 1, 2, 3, 10, 11, 2.5].map(daysKey)).toEqual([
        'half',
        'one',
        'two',
        'few',
        'few',
        'many',
        'many',
    ]);
});

test('initials', () => {
    expect(initials('Mona Member')).toBe('MM');
    expect(initials('منى علي')).toBe('مع');
    expect(initials(' cher ')).toBe('C');
    expect(initials('')).toBe('');
});

test('the screen a notification opens', () => {
    expect(screenFor({ project_key: 'WEB', number: 7 })).toBe('/task/WEB-7');
    expect(screenFor({ project_key: 'WEB' })).toBe('/project/WEB');
    expect(screenFor({ meeting_id: 3 })).toBe('/meeting/3');
    expect(screenFor({ conversation_id: 9 })).toBe('/chat/9');
    expect(screenFor({ type: 'timer' })).toBe('/time');
    expect(screenFor({})).toBe('/notifications');
});

test('when a meeting can be joined', () => {
    const meeting = {
        starts_at: '2026-12-23T10:00:00Z',
        ends_at: '2026-12-23T11:00:00Z',
        join_url: 'https://teams.example.com/1',
        status: 'scheduled',
    } as Meeting;
    const at = (time: string) => new Date(`2026-12-23T${time}:00Z`).getTime();

    expect(canJoin(meeting, at('09:44'))).toBe(false);
    expect(canJoin(meeting, at('09:46'))).toBe(true);
    expect(canJoin(meeting, at('11:01'))).toBe(false);
    expect(canJoin({ ...meeting, join_url: null }, at('10:00'))).toBe(false);
    expect(canJoin({ ...meeting, status: 'cancelled' }, at('10:00'))).toBe(
        false,
    );
});
