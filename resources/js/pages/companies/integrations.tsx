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
import { GitHubCard } from '@/components/github/github-card';
import type { GitHubIntegration } from '@/components/github/github-card';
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
import type {
    IntegrationService,
    IntegrationState,
    OnlineProvider,
} from '@/types';

type Props = {
    enabled: boolean;
    services: Record<OnlineProvider, IntegrationService>;
    github: GitHubIntegration;
};

const KEEP = { preserveScroll: true } as const;

const PROVIDERS: OnlineProvider[] = ['teams', 'google_meet'];

// Examples of what goes in each field, the same in every language.
const EXAMPLES: Record<
    OnlineProvider,
    { tenant: string; client: string; organizer: string }
> = {
    teams: {
        tenant: 'contoso.onmicrosoft.com',
        client: '00000000-0000-0000-0000-000000000000',
        organizer: 'meetings@contoso.com',
    },
    google_meet: {
        tenant: '',
        client: '123456789012-abc123.apps.googleusercontent.com',
        organizer: 'meetings@contoso.com',
    },
};

// The Google APIs the company's project has to turn on, as Google names them.
const GOOGLE_APIS = [
    'Google Meet REST API',
    'Google Calendar API',
    'People API',
];

type Shown = 'redirect' | 'permissions' | 'apis' | 'portal';

type Step = { key: string; show?: Shown };

const ENTRA_HOST = 'entra.microsoft.com';

// The setup steps, in order; some show the redirect address or the
// permissions under them. A step with parts has a title, then each part.
const STEPS: Record<OnlineProvider, (Step & { parts?: Step[] })[]> = {
    teams: [
        {
            key: 'register',
            parts: [
                { key: 'open', show: 'portal' },
                { key: 'name' },
                { key: 'accounts' },
                { key: 'redirect', show: 'redirect' },
                { key: 'submit' },
            ],
        },
        {
            key: 'ids',
            parts: [{ key: 'client' }, { key: 'tenant' }, { key: 'object' }],
        },
        {
            key: 'secret',
            parts: [{ key: 'create' }, { key: 'value' }, { key: 'expires' }],
        },
        {
            key: 'permissions',
            parts: [
                { key: 'add' },
                { key: 'choose', show: 'permissions' },
                { key: 'grant' },
                { key: 'optional' },
            ],
        },
        {
            key: 'organizer',
            parts: [{ key: 'account' }, { key: 'test' }, { key: 'connect' }],
        },
    ],
    google_meet: [
        { key: 'project' },
        { key: 'apis', show: 'apis' },
        { key: 'consent', show: 'permissions' },
        { key: 'redirect', show: 'redirect' },
        { key: 'ids' },
        { key: 'organizer' },
    ],
};

const STATE_STYLES: Record<IntegrationState, string> = {
    active: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400',
    untested: 'bg-amber-500/10 text-amber-700 dark:text-amber-400',
    credentials_wrong: 'bg-destructive/10 text-destructive',
    off: 'bg-muted text-muted-foreground',
    not_set_up: 'bg-muted text-muted-foreground',
};

/**
 * Settings → Integrations (T-305, T-307, T-505): the company's own
 * GitHub, and its Microsoft Teams and Google Meet apps, and the one organizer account each makes
 * meetings with. Each company connects its own accounts; the secret goes
 * in and never comes back out.
 */
export default function Integrations({ enabled, services, github }: Props) {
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

                {PROVIDERS.map((provider) => (
                    <ServiceCard
                        key={provider}
                        provider={provider}
                        service={services[provider]}
                    />
                ))}

                <GitHubCard github={github} />
            </div>
        </>
    );
}

function ServiceCard({
    provider,
    service,
}: {
    provider: OnlineProvider;
    service: IntegrationService;
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const name = t(`integrations.${provider}.title`);
    const isTeams = provider === 'teams';
    const id = (field: string) => `${provider}-${field}`;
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
        form.put(update.url({ provider }), {
            ...KEEP,
            onSuccess: () => form.setData('client_secret', ''),
        });
    };

    const runTest = () => {
        setTesting(true);
        router.post(
            test.url({ provider }),
            {},
            { ...KEEP, onFinish: () => setTesting(false) },
        );
    };

    const reset = () => {
        if (window.confirm(t('integrations.resetConfirm', { service: name }))) {
            router.delete(destroy.url({ provider }), {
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
            aria-labelledby={id('title')}
            className="flex flex-col gap-6 rounded-2xl border p-5"
        >
            <header className="flex flex-wrap items-start justify-between gap-3">
                <div className="flex items-start gap-3">
                    <span className="flex size-10 items-center justify-center rounded-xl bg-indigo-500/10 text-indigo-600 dark:text-indigo-400">
                        <Video className="size-5" />
                    </span>
                    <div className="space-y-1">
                        <h2 id={id('title')} className="font-semibold">
                            {name}
                        </h2>
                        <p className="max-w-xl text-sm text-muted-foreground">
                            {t(`integrations.${provider}.intro`)}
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
                    {t(
                        `integrations.reasons.${provider}.${service.status_reason}`,
                    )}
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
                    {isTeams && (
                        <div className="grid gap-2">
                            <Label htmlFor={id('tenant_id')}>
                                {t('integrations.fields.tenantId')}
                            </Label>
                            <Input
                                id={id('tenant_id')}
                                dir="ltr"
                                autoComplete="off"
                                value={form.data.tenant_id}
                                onChange={(e) =>
                                    form.setData('tenant_id', e.target.value)
                                }
                                placeholder={EXAMPLES[provider].tenant}
                            />
                            <InputError message={form.errors.tenant_id} />
                        </div>
                    )}
                    <div className="grid gap-2">
                        <Label htmlFor={id('client_id')}>
                            {t(`integrations.fields.clientId.${provider}`)}
                        </Label>
                        <Input
                            id={id('client_id')}
                            dir="ltr"
                            autoComplete="off"
                            value={form.data.client_id}
                            onChange={(e) =>
                                form.setData('client_id', e.target.value)
                            }
                            placeholder={EXAMPLES[provider].client}
                        />
                        <InputError message={form.errors.client_id} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor={id('client_secret')}>
                            {t(`integrations.fields.clientSecret.${provider}`)}
                        </Label>
                        <PasswordInput
                            id={id('client_secret')}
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
                    {isTeams && (
                        <div className="grid gap-2">
                            <Label htmlFor={id('secret_expires_on')}>
                                {t('integrations.fields.secretExpires')}
                            </Label>
                            <Input
                                id={id('secret_expires_on')}
                                type="date"
                                value={form.data.secret_expires_on}
                                onChange={(e) =>
                                    form.setData(
                                        'secret_expires_on',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={form.errors.secret_expires_on}
                            />
                        </div>
                    )}
                    <div className="grid gap-2 md:col-span-2">
                        <Label htmlFor={id('organizer_email')}>
                            {t('integrations.fields.organizerEmail')}
                        </Label>
                        <Input
                            id={id('organizer_email')}
                            type="email"
                            dir="ltr"
                            value={form.data.organizer_email}
                            onChange={(e) =>
                                form.setData('organizer_email', e.target.value)
                            }
                            placeholder={EXAMPLES[provider].organizer}
                        />
                        <p className="text-xs text-muted-foreground">
                            {t(`integrations.${provider}.organizerHint`)}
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
                            {t('integrations.fields.enabled', {
                                service: name,
                            })}
                        </span>
                        <span className="block text-muted-foreground">
                            {t('integrations.fields.enabledHint', {
                                service: name,
                            })}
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

            <Organizer
                provider={provider}
                service={service}
                date={date}
                serviceName={name}
            />
            <SetupHelp provider={provider} service={service} name={name} />
        </section>
    );
}

function Organizer({
    provider,
    service,
    date,
    serviceName,
}: {
    provider: OnlineProvider;
    service: IntegrationService;
    date: (iso: string) => string;
    serviceName: string;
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
                        onClick={() => router.post(connect.url({ provider }))}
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
                                        { service: serviceName },
                                    ),
                                )
                            ) {
                                router.delete(
                                    disconnect.url({ provider }),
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

function SetupHelp({
    provider,
    service,
    name,
}: {
    provider: OnlineProvider;
    service: IntegrationService;
    name: string;
}) {
    const { t } = useTranslation();
    const help = `integrations.${provider}.help`;

    return (
        <details className="group rounded-xl border p-4 text-sm">
            <summary className="cursor-pointer font-medium">
                {t('integrations.help.title', { service: name })}
            </summary>
            <ol className="mt-3 list-decimal space-y-3 ps-5 text-muted-foreground">
                {STEPS[provider].map((step) => (
                    <li key={step.key} className="space-y-2">
                        {step.parts ? (
                            <>
                                <span className="block font-medium text-foreground">
                                    {t(`${help}.${step.key}.title`)}
                                </span>
                                <ul className="list-disc space-y-2 ps-5">
                                    {step.parts.map((part) => (
                                        <li
                                            key={part.key}
                                            className="space-y-2"
                                        >
                                            <span className="block">
                                                {t(
                                                    `${help}.${step.key}.${part.key}`,
                                                )}
                                            </span>
                                            {part.show && (
                                                <StepDetail
                                                    show={part.show}
                                                    service={service}
                                                />
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            </>
                        ) : (
                            <>
                                <span className="block">
                                    {t(`${help}.${step.key}`)}
                                </span>
                                {step.show && (
                                    <StepDetail
                                        show={step.show}
                                        service={service}
                                    />
                                )}
                            </>
                        )}
                    </li>
                ))}
            </ol>
        </details>
    );
}

/**
 * What a setup step needs at hand: the redirect address to copy, the
 * permissions or APIs to pick, or the way to Microsoft's console.
 */
function StepDetail({
    show,
    service,
}: {
    show: Shown;
    service: IntegrationService;
}) {
    const { t } = useTranslation();
    const [copied, setCopied] = useState(false);

    const copy = () => {
        void navigator.clipboard?.writeText(service.redirect_uri).then(() => {
            setCopied(true);
            window.setTimeout(() => setCopied(false), 2000);
        });
    };

    if (show === 'portal') {
        return (
            <a
                href={`https://${ENTRA_HOST}`}
                target="_blank"
                rel="noreferrer"
                dir="ltr"
                className="inline-block text-primary underline underline-offset-4"
            >
                {ENTRA_HOST}
            </a>
        );
    }

    if (show === 'redirect') {
        return (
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
        );
    }

    return (
        <span className="flex flex-wrap gap-1.5" dir="ltr">
            {(show === 'apis' ? GOOGLE_APIS : service.permissions).map(
                (name) => (
                    <code
                        key={name}
                        className="rounded-md bg-muted px-1.5 py-0.5 text-xs text-foreground"
                    >
                        {name}
                    </code>
                ),
            )}
        </span>
    );
}

Integrations.layout = {
    breadcrumbs: [{ title: 'nav.integrations', href: integrations() }],
};
