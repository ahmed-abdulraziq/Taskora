import { describe, expect, it } from 'vitest';
import { moveReceipts, reachOf } from './chat-receipts';

const message = { id: 10, created_at: '2026-12-24T10:00:00+00:00' };
const before = '2026-12-01T10:00:00+00:00';
const receipt = (
    user_id: number,
    delivered_id: number,
    read_id: number,
    joined_at: string | null = before,
) => ({ user_id, delivered_id, read_id, joined_at });

describe('reachOf', () => {
    it('goes from sent to delivered to seen', () => {
        expect(reachOf(message, [receipt(1, 9, 9)]).status).toBe('sent');
        expect(reachOf(message, [receipt(1, 10, 9)]).status).toBe('delivered');
        expect(reachOf(message, [receipt(1, 12, 12)]).status).toBe('seen');
    });

    it('waits for everyone, and tells who saw it meanwhile', () => {
        expect(
            reachOf(message, [receipt(1, 10, 10), receipt(2, 10, 3)]),
        ).toEqual({
            status: 'delivered',
            total: 2,
            delivered: [1, 2],
            seen: [1],
        });
        expect(
            reachOf(message, [receipt(1, 10, 10), receipt(2, 0, 0, null)])
                .status,
        ).toBe('sent');
    });

    it('leaves out people who joined after the message', () => {
        const late = receipt(2, 10, 10, '2026-12-24T11:00:00+00:00');

        expect(reachOf(message, [receipt(1, 10, 3), late])).toMatchObject({
            status: 'delivered',
            total: 1,
            seen: [],
        });
        expect(reachOf(message, [late]).status).toBe('sent');
    });
});

describe('moveReceipts', () => {
    it('moves people on, never back', () => {
        const list = [receipt(1, 8, 5), receipt(2, 8, 8)];

        expect(
            moveReceipts(list, [
                { user_id: 1, delivered_id: 10, read_id: 5 },
                { user_id: 2, delivered_id: 7, read_id: 7 },
                { user_id: 3, delivered_id: 9, read_id: 9 },
            ]),
        ).toEqual([receipt(1, 10, 5), receipt(2, 8, 8)]);
    });
});
