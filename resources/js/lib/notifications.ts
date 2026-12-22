import type { TFunction } from 'i18next';
import type { NotificationItem } from '@/types';

function str(value: unknown): string {
    return typeof value === 'string' || typeof value === 'number'
        ? String(value)
        : '';
}

/** The task's reference (VTX-12), or the project's key for a project. */
function ref(data: Record<string, unknown>): string {
    const key = str(data.project_key);
    const number = str(data.number);

    return number ? `${key}-${number}` : key;
}

/**
 * What a notification says, in the reader's language (T-403): the line
 * and the detail under it.
 */
export function notificationText(
    t: TFunction,
    item: NotificationItem,
    formatDate: (iso: string) => string,
): { line: string; detail: string } {
    const data = item.data;
    const by = str(data.by) || t('collaboration.notifications.someone');

    switch (item.type) {
        case 'task.assigned':
            return {
                line: t('collaboration.notifications.lines.assigned', {
                    by,
                    ref: ref(data),
                }),
                detail: str(data.title),
            };
        case 'comment.mentioned':
            return {
                line: t('collaboration.notifications.lines.mentioned', {
                    by,
                    ref: ref(data),
                }),
                detail: str(data.excerpt) || str(data.title),
            };
        case 'task.due_soon':
            return {
                line: t('collaboration.notifications.lines.dueSoon', {
                    ref: ref(data),
                    date: data.due_on ? formatDate(str(data.due_on)) : '',
                }),
                detail: str(data.title),
            };
        case 'meeting.invited':
            return {
                line: t('collaboration.notifications.lines.meeting'),
                detail: [
                    str(data.title),
                    data.starts_at ? formatDate(str(data.starts_at)) : '',
                ]
                    .filter(Boolean)
                    .join(' · '),
            };
        default:
            return { line: '', detail: '' };
    }
}
