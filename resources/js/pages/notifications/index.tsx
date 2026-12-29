import { Head, Link, router } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { NotificationList } from '@/components/collaboration/notification-list';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { useNotificationChanges } from '@/hooks/use-live-updates';
import { dashboard as companyDashboard } from '@/routes/company';
import { index, readAll } from '@/routes/notifications';
import type { NotificationPage } from '@/types';

/**
 * All of someone's notifications in the company (T-403), newest first,
 * thirty at a time.
 */
export default function Notifications({
    notifications,
}: {
    notifications: NotificationPage;
}) {
    const { t } = useTranslation();
    const unread = notifications.items.some((item) => !item.read);

    useNotificationChanges(() =>
        router.reload({ only: ['notifications', 'notificationsUnread'] }),
    );

    return (
        <>
            <Head title={t('collaboration.notifications.title')} />
            <div className="mx-auto flex w-full max-w-3xl flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-wrap items-start gap-3">
                    <div className="me-auto">
                        <Heading
                            title={t('collaboration.notifications.title')}
                            description={t(
                                'collaboration.notifications.description',
                            )}
                        />
                    </div>
                    {unread && (
                        <Button
                            variant="outline"
                            onClick={() =>
                                router.post(
                                    readAll.url(),
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            {t('collaboration.notifications.markAllRead')}
                        </Button>
                    )}
                </div>

                {notifications.items.length === 0 ? (
                    <p className="flex items-center justify-center gap-2 rounded-xl border border-dashed px-4 py-10 text-sm text-muted-foreground">
                        <Bell className="size-4" />
                        {t('collaboration.notifications.empty')}
                    </p>
                ) : (
                    <div className="rounded-xl border p-1">
                        <NotificationList items={notifications.items} />
                    </div>
                )}

                {notifications.next && (
                    <Button variant="outline" className="self-center" asChild>
                        <Link
                            href={index(
                                {},
                                { query: { before: notifications.next } },
                            )}
                        >
                            {t('collaboration.notifications.older')}
                        </Link>
                    </Button>
                )}
            </div>
        </>
    );
}

Notifications.layout = {
    breadcrumbs: [
        { title: 'nav.dashboard', href: companyDashboard() },
        { title: 'collaboration.notifications.title', href: index() },
    ],
};
