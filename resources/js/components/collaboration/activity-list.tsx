import { History } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useShortDate } from '@/components/files/use-short-date';
import { PersonAvatar } from '@/components/projects/bits';
import { useLocale } from '@/hooks/use-locale';
import { activitySentence } from '@/lib/activity';
import { formatMessageTime } from '@/lib/chat';
import type { ActivityItem } from '@/types';

/**
 * The activity log, newest first (T-402): who did what and when. With
 * onOpenTask, entries name their task and open it.
 */
export function ActivityList({
    items,
    onOpenTask,
}: {
    items: ActivityItem[];
    onOpenTask?: (ref: string) => void;
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const formatDate = useShortDate();

    if (items.length === 0) {
        return (
            <p className="flex items-center gap-2 text-sm text-muted-foreground">
                <History className="size-4" />
                {t('collaboration.activity.empty')}
            </p>
        );
    }

    return (
        <ol className="grid gap-2.5">
            {items.map((item) => {
                const sentence = activitySentence(t, item, formatDate, locale);
                const excerpt =
                    item.event === 'comment.created' &&
                    typeof item.properties.excerpt === 'string'
                        ? item.properties.excerpt
                        : null;
                const task = item.task;

                return (
                    <li key={item.id} className="flex gap-2 text-sm">
                        {item.user ? (
                            <PersonAvatar
                                person={item.user}
                                className="mt-0.5 size-5"
                            />
                        ) : (
                            <span className="mt-0.5 size-5 shrink-0 rounded-full bg-muted" />
                        )}
                        <div className="min-w-0 flex-1">
                            <p>
                                <span className="font-medium">
                                    {item.user?.name ??
                                        t('collaboration.activity.someone')}
                                </span>{' '}
                                <span>{sentence}</span>
                                {onOpenTask &&
                                    task &&
                                    item.event !== 'task.deleted' && (
                                        <>
                                            {' · '}
                                            {task.id ? (
                                                <button
                                                    type="button"
                                                    className="font-medium text-primary tabular-nums hover:underline"
                                                    onClick={() =>
                                                        onOpenTask(task.ref)
                                                    }
                                                >
                                                    {task.ref}
                                                </button>
                                            ) : (
                                                <span className="tabular-nums">
                                                    {task.ref}
                                                </span>
                                            )}{' '}
                                            {typeof item.properties.title ===
                                                'string' && (
                                                <span
                                                    className="text-muted-foreground"
                                                    dir="auto"
                                                >
                                                    {item.properties.title}
                                                </span>
                                            )}
                                        </>
                                    )}
                            </p>
                            {excerpt && (
                                <p
                                    className="mt-0.5 line-clamp-2 border-s-2 ps-2 text-muted-foreground"
                                    dir="auto"
                                >
                                    {excerpt}
                                </p>
                            )}
                            {item.created_at && (
                                <time
                                    dateTime={item.created_at}
                                    className="text-xs text-muted-foreground"
                                >
                                    {formatMessageTime(item.created_at, locale)}
                                </time>
                            )}
                        </div>
                    </li>
                );
            })}
        </ol>
    );
}
