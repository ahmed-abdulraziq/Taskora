import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { destroy, edit } from '@/routes/connected-accounts';
import { redirect } from '@/routes/social';

type Provider = {
    key: 'google' | 'microsoft';
    label: string;
    enabled: boolean;
    linked: boolean;
    email: string | null;
};

type Props = {
    providers: Provider[];
    hasPassword: boolean;
};

export default function ConnectedAccounts({ providers, hasPassword }: Props) {
    const { t } = useTranslation();
    const { errors } = usePage<{ errors: Record<string, string> }>().props;

    return (
        <>
            <Head title={t('connected.title')} />

            <h1 className="sr-only">{t('connected.title')}</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title={t('connected.title')}
                    description={t('connected.description')}
                />

                {!hasPassword && (
                    <p className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">
                        {t('connected.noPassword')}
                    </p>
                )}

                <ul className="divide-y rounded-xl border">
                    {providers.map((provider) => (
                        <li
                            key={provider.key}
                            className="flex items-center gap-3 px-4 py-3"
                        >
                            <div className="grid flex-1 leading-tight">
                                <span className="text-sm font-medium">
                                    {provider.label}
                                </span>
                                <span
                                    className="text-xs text-muted-foreground"
                                    dir="auto"
                                >
                                    {provider.linked
                                        ? t('connected.connectedAs', {
                                              email: provider.email ?? '',
                                          })
                                        : provider.enabled
                                          ? t('connected.notConnected')
                                          : t('connected.notConfigured')}
                                </span>
                            </div>
                            {provider.linked ? (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        router.delete(
                                            destroy.url(provider.key),
                                            {
                                                preserveScroll: true,
                                            },
                                        )
                                    }
                                    data-test={`disconnect-${provider.key}`}
                                >
                                    {t('connected.disconnect')}
                                </Button>
                            ) : (
                                provider.enabled && (
                                    <Button size="sm" asChild>
                                        <a
                                            href={redirect.url(provider.key)}
                                            data-test={`connect-${provider.key}`}
                                        >
                                            {t('connected.connect')}
                                        </a>
                                    </Button>
                                )
                            )}
                        </li>
                    ))}
                </ul>

                <InputError message={errors.social} />
            </div>
        </>
    );
}

ConnectedAccounts.layout = {
    breadcrumbs: [
        {
            title: 'connected.title',
            href: edit(),
        },
    ],
};
