import { Link, router, usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { NotificationList } from '@/components/collaboration/notification-list';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { useNotificationChanges } from '@/hooks/use-live-updates';
import { index, readAll } from '@/routes/notifications';

/**
 * The bell at the top of every company page (T-403): the unread count,
 * and the latest notifications when it opens. It refreshes live.
 */
export function NotificationBell() {
    const { t } = useTranslation();
    const { currentCompany, notificationsUnread, notificationFeed } =
        usePage().props;
    const [open, setOpen] = useState(false);
    const [loading, setLoading] = useState(false);

    const load = () => {
        setLoading(true);
        router.reload({
            only: ['notificationFeed', 'notificationsUnread'],
            onFinish: () => setLoading(false),
        });
    };

    useNotificationChanges(() =>
        router.reload({
            only: open
                ? ['notificationsUnread', 'notificationFeed']
                : ['notificationsUnread'],
        }),
    );

    if (!currentCompany) {
        return null;
    }

    const unread = notificationsUnread ?? 0;
    const label =
        unread > 0
            ? t('collaboration.notifications.openUnread', { count: unread })
            : t('collaboration.notifications.open');

    return (
        <DropdownMenu
            open={open}
            onOpenChange={(next) => {
                setOpen(next);

                if (next) {
                    load();
                }
            }}
        >
            <DropdownMenuTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    className="relative"
                    aria-label={label}
                    title={label}
                >
                    <Bell className="size-5" />
                    {unread > 0 && (
                        <span className="absolute -end-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-primary px-1 text-[10px] font-semibold text-primary-foreground tabular-nums">
                            {unread > 99 ? '99+' : unread}
                        </span>
                    )}
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-80 p-0">
                <div className="flex items-center gap-2 border-b px-3 py-2">
                    <span className="me-auto text-sm font-semibold">
                        {t('collaboration.notifications.title')}
                    </span>
                    {unread > 0 && (
                        <button
                            type="button"
                            className="text-xs text-primary hover:underline"
                            onClick={() =>
                                router.post(
                                    readAll.url(),
                                    {},
                                    {
                                        preserveScroll: true,
                                        preserveState: true,
                                        onSuccess: load,
                                    },
                                )
                            }
                        >
                            {t('collaboration.notifications.markAllRead')}
                        </button>
                    )}
                </div>
                <div className="max-h-96 overflow-y-auto p-1">
                    {notificationFeed === undefined && loading ? (
                        <div className="flex justify-center p-4">
                            <Spinner />
                        </div>
                    ) : (notificationFeed ?? []).length === 0 ? (
                        <p className="p-4 text-center text-sm text-muted-foreground">
                            {t('collaboration.notifications.empty')}
                        </p>
                    ) : (
                        <NotificationList
                            items={notificationFeed ?? []}
                            onOpen={() => setOpen(false)}
                        />
                    )}
                </div>
                <div className="border-t p-1">
                    <Link
                        href={index()}
                        className="block rounded-md px-2 py-1.5 text-center text-sm text-primary hover:bg-muted"
                        onClick={() => setOpen(false)}
                    >
                        {t('collaboration.notifications.seeAll')}
                    </Link>
                </div>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
