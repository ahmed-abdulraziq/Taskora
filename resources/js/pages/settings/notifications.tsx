import { Head, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Spinner } from '@/components/ui/spinner';
import { edit, update } from '@/routes/notification-settings';
import type { NotificationKind, NotificationPreferences } from '@/types';

const KINDS: NotificationKind[] = [
    'assigned',
    'mentioned',
    'due_soon',
    'meeting',
    'repository',
];

/**
 * Settings > Notifications (T-403): each kind in the app and by email.
 * Email needs the in-app one, since it's a digest of what stays unread.
 */
export default function NotificationSettings({
    preferences,
    withEmail,
}: {
    preferences: NotificationPreferences;
    withEmail: NotificationKind[];
}) {
    const { t } = useTranslation();
    const form = useForm<NotificationPreferences>(preferences);

    const set = (
        kind: NotificationKind,
        channel: 'app' | 'mail',
        on: boolean,
    ) =>
        form.setData(kind, {
            app: channel === 'app' ? on : form.data[kind].app,
            mail: channel === 'mail' ? on : on ? form.data[kind].mail : false,
        });

    return (
        <>
            <Head title={t('collaboration.notifications.settings.title')} />

            <h1 className="sr-only">
                {t('collaboration.notifications.settings.title')}
            </h1>

            <form
                className="space-y-6"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put(update.url(), { preserveScroll: true });
                }}
            >
                <Heading
                    variant="small"
                    title={t('collaboration.notifications.settings.title')}
                    description={t(
                        'collaboration.notifications.settings.description',
                    )}
                />

                <table className="w-full text-sm">
                    <thead>
                        <tr className="text-xs text-muted-foreground">
                            <th className="pb-2 text-start font-medium">
                                <span className="sr-only">
                                    {t(
                                        'collaboration.notifications.settings.title',
                                    )}
                                </span>
                            </th>
                            <th className="w-24 pb-2 text-center font-medium">
                                {t(
                                    'collaboration.notifications.settings.inApp',
                                )}
                            </th>
                            <th className="w-24 pb-2 text-center font-medium">
                                {t(
                                    'collaboration.notifications.settings.email',
                                )}
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-y border-y">
                        {KINDS.map((kind) => {
                            const label = t(
                                `collaboration.notifications.settings.kinds.${kind}`,
                            );
                            const emailable = withEmail.includes(kind);

                            return (
                                <tr key={kind}>
                                    <td className="py-3 pe-3">
                                        {label}
                                        {!emailable && (
                                            <p className="text-xs text-muted-foreground">
                                                {t(
                                                    'collaboration.notifications.settings.meetingEmail',
                                                )}
                                            </p>
                                        )}
                                    </td>
                                    <td className="py-3 text-center">
                                        <Checkbox
                                            aria-label={`${label}: ${t('collaboration.notifications.settings.inApp')}`}
                                            checked={form.data[kind].app}
                                            onCheckedChange={(on) =>
                                                set(kind, 'app', on === true)
                                            }
                                        />
                                    </td>
                                    <td className="py-3 text-center">
                                        {emailable && (
                                            <Checkbox
                                                aria-label={`${label}: ${t('collaboration.notifications.settings.email')}`}
                                                checked={form.data[kind].mail}
                                                disabled={!form.data[kind].app}
                                                onCheckedChange={(on) =>
                                                    set(
                                                        kind,
                                                        'mail',
                                                        on === true,
                                                    )
                                                }
                                            />
                                        )}
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>

                <p className="text-xs text-muted-foreground">
                    {t('collaboration.notifications.settings.emailHint')}
                </p>

                <Button type="submit" disabled={form.processing}>
                    {form.processing && <Spinner />}
                    {t('common.save')}
                </Button>
            </form>
        </>
    );
}

NotificationSettings.layout = {
    breadcrumbs: [
        {
            title: 'collaboration.notifications.settings.title',
            href: edit(),
        },
    ],
};
