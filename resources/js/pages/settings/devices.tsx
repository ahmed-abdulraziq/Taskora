import { Head, router } from '@inertiajs/react';
import { Smartphone } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useShortDate } from '@/components/files/use-short-date';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { destroy, destroyAll, edit } from '@/routes/devices';

type Device = {
    id: number;
    name: string;
    last_used_at: string | null;
    created_at: string | null;
    expires_at: string | null;
    current: boolean;
};

/**
 * Settings > Devices (H2): the phones and integrations signed in with an
 * API token, when each was last used and when it expires, with a way to
 * sign any of them out.
 */
export default function Devices({ devices }: { devices: Device[] }) {
    const { t } = useTranslation();
    const shortDate = useShortDate(true);

    const signOut = (id: number) =>
        router.delete(destroy.url({ token: id }), { preserveScroll: true });

    const signOutAll = () => {
        if (window.confirm(t('devices.signOutAllConfirm'))) {
            router.delete(destroyAll.url(), { preserveScroll: true });
        }
    };

    return (
        <>
            <Head title={t('devices.title')} />

            <h1 className="sr-only">{t('devices.title')}</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title={t('devices.title')}
                    description={t('devices.description')}
                />

                {devices.length === 0 ? (
                    <p className="rounded-xl border border-dashed px-4 py-6 text-center text-sm text-muted-foreground">
                        {t('devices.empty')}
                    </p>
                ) : (
                    <>
                        <ul className="divide-y rounded-xl border">
                            {devices.map((device) => (
                                <li
                                    key={device.id}
                                    className="flex items-center gap-3 px-4 py-3"
                                >
                                    <Smartphone className="size-5 text-muted-foreground" />
                                    <div className="grid flex-1 leading-tight">
                                        <span
                                            className="text-sm font-medium"
                                            dir="auto"
                                        >
                                            {device.name}
                                        </span>
                                        <span className="text-xs text-muted-foreground">
                                            {device.last_used_at
                                                ? t('devices.lastUsed', {
                                                      date: shortDate(
                                                          device.last_used_at,
                                                      ),
                                                  })
                                                : t('devices.neverUsed')}
                                            {device.expires_at &&
                                                ` · ${t('devices.expires', {
                                                    date: shortDate(
                                                        device.expires_at,
                                                    ),
                                                })}`}
                                        </span>
                                    </div>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => signOut(device.id)}
                                    >
                                        {t('devices.signOut')}
                                    </Button>
                                </li>
                            ))}
                        </ul>
                        <Button variant="destructive" onClick={signOutAll}>
                            {t('devices.signOutAll')}
                        </Button>
                    </>
                )}
            </div>
        </>
    );
}

Devices.layout = {
    breadcrumbs: [
        {
            title: 'devices.title',
            href: edit(),
        },
    ],
};
