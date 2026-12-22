import { router } from '@inertiajs/react';
import { AtSign, CalendarClock, Clock, UserPlus } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useShortDate } from '@/components/files/use-short-date';
import { useLocale } from '@/hooks/use-locale';
import { formatMessageTime } from '@/lib/chat';
import { notificationText } from '@/lib/notifications';
import { cn } from '@/lib/utils';
import { open } from '@/routes/notifications';
import type { NotificationItem } from '@/types';

const ICONS: Record<string, typeof AtSign> = {
    'task.assigned': UserPlus,
    'comment.mentioned': AtSign,
    'task.due_soon': Clock,
    'meeting.invited': CalendarClock,
};

/**
 * Notifications as rows that open what they're about and mark it read
 * (T-403). Unread ones stand out.
 */
export function NotificationList({
    items,
    onOpen,
}: {
    items: NotificationItem[];
    onOpen?: () => void;
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const formatDate = useShortDate();

    return (
        <ul className="grid gap-0.5">
            {items.map((item) => {
                const { line, detail } = notificationText(t, item, formatDate);
                const Icon = ICONS[item.type] ?? AtSign;

                return (
                    <li key={item.id}>
                        <button
                            type="button"
                            className={cn(
                                'flex w-full items-start gap-2.5 rounded-md px-2 py-2 text-start hover:bg-muted',
                                !item.read && 'bg-primary/5',
                            )}
                            onClick={() => {
                                onOpen?.();
                                router.post(
                                    open.url({ notification: item.id }),
                                );
                            }}
                        >
                            <Icon className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                            <span className="min-w-0 flex-1">
                                <span
                                    className={cn(
                                        'block text-sm',
                                        !item.read && 'font-medium',
                                    )}
                                >
                                    {line}
                                </span>
                                {detail && (
                                    <span
                                        className="block truncate text-xs text-muted-foreground"
                                        dir="auto"
                                    >
                                        {detail}
                                    </span>
                                )}
                                {item.created_at && (
                                    <time
                                        dateTime={item.created_at}
                                        className="block text-xs text-muted-foreground"
                                    >
                                        {formatMessageTime(
                                            item.created_at,
                                            locale,
                                        )}
                                    </time>
                                )}
                            </span>
                            {!item.read && (
                                <span
                                    aria-hidden="true"
                                    className="mt-1.5 size-2 shrink-0 rounded-full bg-primary"
                                />
                            )}
                        </button>
                    </li>
                );
            })}
        </ul>
    );
}
