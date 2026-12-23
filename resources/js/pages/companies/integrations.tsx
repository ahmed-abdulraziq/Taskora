import { Head, router, useForm } from '@inertiajs/react';
import {
    CircleAlert,
    Copy,
    PlugZap,
    RefreshCw,
    Trash2,
    UserRoundCheck,
    Video,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useLocale } from '@/hooks/use-locale';
import { cn } from '@/lib/utils';
import {
    destroy,
    index as integrations,
    test,
    update,
} from '@/routes/integrations';
import { connect, disconnect } from '@/routes/integrations/organizer';
import type { IntegrationService, IntegrationState } from '@/types';

type Props = {
    enabled: boolean;
    services: { teams: IntegrationService };
};

const KEEP = { preserveScroll: true } as const;

// Examples of what goes in each field, the same in every language.
const EXAMPLES = {
    tenant: 'contoso.onmicrosoft.com',
    client: '00000000-0000-0000-0000-000000000000',
    organizer: 'meetings@contoso.com',
};

const STATE_STYLES: Record<IntegrationState, string> = {
    active: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400',
    untested: 'bg-amber-500/10 text-amber-700 dark:text-amber-400',
    credentials_wrong: 'bg-destructive/10 text-destructive',
    off: 'bg-muted text-muted-foreground',
    not_set_up: 'bg-muted text-muted-foreground',
};

/**
 * Settings → Integrations (T-305, T-307): the company's own Microsoft
 * Teams app and the one organizer account meetings are made in. Each
 * company connects its own account; the secret goes in and never comes
 * back out.
 */
export default function Integrations({ enabled, services }: Props) {
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('integrations.title')} />

            <div className="flex max-w-3xl flex-col gap-8 p-4 md:p-6">
                <Heading
                    title={t('integrations.title')}
                    description={t('integrations.description')}
                />

                {!enabled && (
                    <p
                        role="status"
                        className="flex items-start gap-2 rounded-xl border border-amber-500/40 bg-amber-500/10 px-4 py-3 text-sm"
                    >
                        <CircleAlert className="mt-0.5 size-4 shrink-0" />
                        {t('integrations.serverOff')}
                    </p>
                )}

                <TeamsCard service={services.teams} />
            </div>
        </>
    );
}

function TeamsCard({ service }: { service: IntegrationService }) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const form = useForm({
        tenant_id: service.tenant_id ?? '',
        client_id: service.client_id ?? '',
        client_secret: '',
        secret_expires_on: service.secret_expires_on ?? '',
        organizer_email: service.organizer_email ?? '',
        enabled: service.enabled,
    });
    const [testing, setTesting] = useState(false);

    const save = (event: FormEvent) => {
        event.preventDefault();
        form.put(update.url({ provider: 'teams' }), {
            ...KEEP,
            onSuccess: () => form.setData('client_secret', ''),
        });
    };

    const runTest = () => {
        setTesting(true);
        router.post(
            test.url({ provider: 'teams' }),
            {},
            { ...KEEP, onFinish: () => setTesting(false) },
        );
    };

    const reset = () => {
        if (window.confirm(t('integrations.resetConfirm'))) {
            router.delete(destroy.url({ provider: 'teams' }), {
                ...KEEP,
                onSuccess: () => form.reset(),
            });
        }
    };

    const date = (iso: string) =>
        new Intl.DateTimeFormat(locale === 'ar' ? 'ar-EG' : 'en-GB', {
            dateStyle: 'medium',
        }).format(new Date(iso));

    return (
        <section
            aria-labelledby="teams-title"
            className="flex flex-col gap-6 rounded-2xl border p-5"
        >
            <header className="flex flex-wrap items-start justify-between gap-3">
                <div className="flex items-start gap-3">
                    <span className="flex size-10 items-center justify-center rounded-xl bg-indigo-500/10 text-indigo-600 dark:text-indigo-400">
                        <Video className="size-5" />
                    </span>
                    <div className="space-y-1">
                        <h2 id="teams-title" className="font-semibold">
                            {t('integrations.teams.title')}
                        </h2>
                        <p className="max-w-xl text-sm text-muted-foreground">
                            {t('integrations.teams.intro')}
                        </p>
                    </div>
                </div>
                <span
                    className={cn(
                        'rounded-full px-2.5 py-1 text-xs font-medium',
                        STATE_STYLES[service.state],
                    )}
                >
                    {t(`integrations.states.${service.state}`)}
                </span>
            </header>

            {service.status_reason && (
                <p
                    role="alert"
                    className="rounded-xl bg-destructive/10 px-4 py-3 text-sm text-destructive"
                >
                    {t(`integrations.reasons.${service.status_reason}`)}
                </p>
            )}
            {service.secret_expiring && service.secret_expires_on && (
                <p
                    role="status"
                    className="rounded-xl bg-amber-500/10 px-4 py-3 text-sm text-amber-800 dark:text-amber-300"
                >
                    {t('integrations.secretExpiring', {
                        date: date(service.secret_expires_on),
                    })}
                </p>
            )}

            <form onSubmit={save} className="grid gap-5">
                <div className="grid gap-4 md:grid-cols-2">
                    <div className="grid gap-2">
                        <Label htmlFor="tenant_id">
                            {t('integrations.fields.tenantId')}
                        </Label>
                        <Input
                            id="tenant_id"
                            dir="ltr"
                            autoComplete="off"
                            value={form.data.tenant_id}
                            onChange={(e) =>
                                form.setData('tenant_id', e.target.value)
                            }
                            placeholder={EXAMPLES.tenant}
                        />
                        <InputError message={form.errors.tenant_id} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="client_id">
                            {t('integrations.fields.clientId')}
                        </Label>
                        <Input
                            id="client_id"
                            dir="ltr"
                            autoComplete="off"
                            value={form.data.client_id}
                            onChange={(e) =>
                                form.setData('client_id', e.target.value)
                            }
                            placeholder={EXAMPLES.client}
                        />
                        <InputError message={form.errors.client_id} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="client_secret">
                            {t('integrations.fields.clientSecret')}
                        </Label>
                        <PasswordInput
                            id="client_secret"
                            autoComplete="new-password"
                            value={form.data.client_secret}
                            onChange={(e) =>
                                form.setData('client_secret', e.target.value)
                            }
                            placeholder={
                                service.has_secret
                                    ? t('integrations.fields.secretSaved')
                                    : ''
                            }
                        />
                        <InputError message={form.errors.client_secret} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="secret_expires_on">
                            {t('integrations.fields.secretExpires')}
                        </Label>
                        <Input
                            id="secret_expires_on"
                            type="date"
                            value={form.data.secret_expires_on}
                            onChange={(e) =>
                                form.setData(
                                    'secret_expires_on',
                                    e.target.value,
                                )
                            }
                        />
                        <InputError message={form.errors.secret_expires_on} />
                    </div>
                    <div className="grid gap-2 md:col-span-2">
                        <Label htmlFor="organizer_email">
                            {t('integrations.fields.organizerEmail')}
                        </Label>
                        <Input
                            id="organizer_email"
                            type="email"
                            dir="ltr"
                            value={form.data.organizer_email}
                            onChange={(e) =>
                                form.setData('organizer_email', e.target.value)
                            }
                            placeholder={EXAMPLES.organizer}
                        />
                        <p className="text-xs text-muted-foreground">
                            {t('integrations.fields.organizerHint')}
                        </p>
                        <InputError message={form.errors.organizer_email} />
                    </div>
                </div>

                <label className="flex items-start gap-3 rounded-xl border p-3 text-sm">
                    <Checkbox
                        checked={form.data.enabled}
                        onCheckedChange={(v) =>
                            form.setData('enabled', v === true)
                        }
                        className="mt-0.5"
                    />
                    <span className="space-y-0.5">
                        <span className="block font-medium">
                            {t('integrations.fields.enabled')}
                        </span>
                        <span className="block text-muted-foreground">
                            {t('integrations.fields.enabledHint')}
                        </span>
                    </span>
                </label>

                <div className="flex flex-wrap items-center gap-2">
                    <Button type="submit" disabled={form.processing}>
                        {form.processing && <Spinner />}
                        {t('integrations.save')}
                    </Button>
                    {service.saved && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={runTest}
                            disabled={testing}
                        >
                            {testing ? <Spinner /> : <RefreshCw />}
                            {t('integrations.test')}
                        </Button>
                    )}
                    {service.saved && (
                        <Button
                            type="button"
                            variant="ghost"
                            className="text-destructive"
                            onClick={reset}
                        >
                            <Trash2 />
                            {t('integrations.reset')}
                        </Button>
                    )}
                    {service.tested_at && (
                        <span className="text-xs text-muted-foreground">
                            {t('integrations.testedAt', {
                                date: date(service.tested_at),
                            })}
                        </span>
                    )}
                </div>
            </form>

            <Organizer service={service} date={date} />
            <SetupHelp service={service} />
        </section>
    );
}

function Organizer({
    service,
    date,
}: {
    service: IntegrationService;
    date: (iso: string) => string;
}) {
    const { t } = useTranslation();
    const { status, name, connected_at } = service.organizer;
    const ready = service.state === 'active';

    return (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-muted/50 p-4">
            <div className="flex items-start gap-3">
                <UserRoundCheck className="mt-0.5 size-5 text-muted-foreground" />
                <div className="space-y-0.5 text-sm">
                    <p className="font-medium">
                        {t('integrations.organizer.title')}
                    </p>
                    <p
                        className={cn(
                            'text-muted-foreground',
                            status === 'needs_reconnect' && 'text-destructive',
                        )}
                    >
                        {status === 'connected' && connected_at
                            ? t('integrations.organizer.connected', {
                                  name: name ?? service.organizer_email,
                                  email: service.organizer_email,
                                  date: date(connected_at),
                              })
                            : status === 'needs_reconnect'
                              ? t('integrations.organizer.needsReconnect', {
                                    email: service.organizer_email,
                                })
                              : ready
                                ? t('integrations.organizer.none')
                                : t('integrations.organizer.testFirst')}
                    </p>
                </div>
            </div>
            <div className="flex gap-2">
                {status !== 'connected' && (
                    <Button
                        variant={
                            status === 'needs_reconnect' ? 'default' : 'outline'
                        }
                        disabled={!ready}
                        onClick={() =>
                            router.post(connect.url({ provider: 'teams' }))
                        }
                    >
                        <PlugZap />
                        {status === 'needs_reconnect'
                            ? t('integrations.organizer.reconnect')
                            : t('integrations.organizer.connect')}
                    </Button>
                )}
                {status !== null && (
                    <Button
                        variant="ghost"
                        onClick={() => {
                            if (
                                window.confirm(
                                    t(
                                        'integrations.organizer.disconnectConfirm',
                                    ),
                                )
                            ) {
                                router.delete(
                                    disconnect.url({ provider: 'teams' }),
                                    KEEP,
                                );
                            }
                        }}
                    >
                        {t('integrations.organizer.disconnect')}
                    </Button>
                )}
            </div>
        </div>
    );
}

function SetupHelp({ service }: { service: IntegrationService }) {
    const { t } = useTranslation();
    const [copied, setCopied] = useState(false);

    const copy = () => {
        void navigator.clipboard?.writeText(service.redirect_uri).then(() => {
            setCopied(true);
            window.setTimeout(() => setCopied(false), 2000);
        });
    };

    return (
        <details className="group rounded-xl border p-4 text-sm">
            <summary className="cursor-pointer font-medium">
                {t('integrations.help.title')}
            </summary>
            <ol className="mt-3 list-decimal space-y-3 ps-5 text-muted-foreground">
                <li>{t('integrations.help.register')}</li>
                <li className="space-y-2">
                    <span>{t('integrations.help.redirect')}</span>
                    <span className="flex items-center gap-2">
                        <code
                            dir="ltr"
                            className="min-w-0 flex-1 truncate rounded-md bg-muted px-2 py-1 text-xs text-foreground"
                        >
                            {service.redirect_uri}
                        </code>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={copy}
                        >
                            <Copy />
                            {copied
                                ? t('integrations.help.copied')
                                : t('integrations.help.copy')}
                        </Button>
                    </span>
                </li>
                <li className="space-y-2">
                    <span>{t('integrations.help.permissions')}</span>
                    <span className="flex flex-wrap gap-1.5" dir="ltr">
                        {service.permissions.map((permission) => (
                            <code
                                key={permission}
                                className="rounded-md bg-muted px-1.5 py-0.5 text-xs text-foreground"
                            >
                                {permission}
                            </code>
                        ))}
                    </span>
                    <span className="block">
                        {t('integrations.help.optional')}
                    </span>
                </li>
                <li>{t('integrations.help.secret')}</li>
                <li>{t('integrations.help.ids')}</li>
                <li>{t('integrations.help.organizer')}</li>
            </ol>
        </details>
    );
}

Integrations.layout = {
    breadcrumbs: [{ title: 'nav.integrations', href: integrations() }],
};
