import type { ChatMessage, ChatReceipt } from '@/types';

/** What the live updates tell when someone got further in the chat. */
export type ReceiptMove = Pick<
    ChatReceipt,
    'user_id' | 'delivered_id' | 'read_id'
>;

/** How far a message got: who it reached, and who saw it. */
export type Reach = {
    status: 'sent' | 'delivered' | 'seen';
    /** How many people it is for. */
    total: number;
    delivered: number[];
    seen: number[];
};

/**
 * How far one of the viewer's messages got. It is delivered, and seen,
 * once that goes for everyone it was sent to. People who joined after it
 * was sent don't count: their marks start past it without them seeing it.
 */
export function reachOf(
    message: Pick<ChatMessage, 'id' | 'created_at'>,
    receipts: ChatReceipt[],
): Reach {
    const sent = Date.parse(message.created_at);
    const people = receipts.filter(
        (r) => r.joined_at === null || Date.parse(r.joined_at) <= sent,
    );
    const ids = (list: ChatReceipt[]) => list.map((r) => r.user_id);
    const delivered = ids(people.filter((r) => r.delivered_id >= message.id));
    const seen = ids(people.filter((r) => r.read_id >= message.id));
    const all = (list: number[]) =>
        people.length > 0 && list.length === people.length;

    return {
        status: all(seen) ? 'seen' : all(delivered) ? 'delivered' : 'sent',
        total: people.length,
        delivered,
        seen,
    };
}

/** The receipts the page came with, moved on by what happened since. */
export function moveReceipts(
    receipts: ChatReceipt[],
    moves: ReceiptMove[],
): ChatReceipt[] {
    return receipts.map((receipt) => {
        const move = moves.find((m) => m.user_id === receipt.user_id);

        return move
            ? {
                  ...receipt,
                  delivered_id: Math.max(
                      receipt.delivered_id,
                      move.delivered_id,
                  ),
                  read_id: Math.max(receipt.read_id, move.read_id),
              }
            : receipt;
    });
}
