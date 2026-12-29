import { Head, router, useForm, usePoll } from '@inertiajs/react';
import {
    CircleAlert,
    Cloud,
    HardDrive,
    LogIn,
    RefreshCw,
    Trash2,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatBytes } from '@/lib/files';
import { cn } from '@/lib/utils';
import {
    connect,
    destroy,
    move,
    show,
    signIn,
    test,
    use as pick,
} from '@/routes/company/storage';
import type {
    PlatformStorage,
    StorageConnection,
    StorageField,
    StorageProvider,
} from '@/types';

type Props = {
    connections: StorageConnection[];
    platform: PlatformStorage;
    /** Files that aren't where new ones go. */
    elsewhere: number;
    moving: boolean;
    providers: StorageProvider[];
};

const KEEP = { preserveScroll: true } as const;
const NOTES = ['count', 'direct', 'open', 'backup'] as const;
const POLL_MS = 4000;
const MEGABYTE = 1024 * 1024;

// Examples of what goes in each field, the same in every language.
const EXAMPLES: Record<string, Partial<Record<StorageField, string>>> = {
    s3: { bucket: 'acme-files', region: 'eu-central-1' },
    google_cloud: { bucket: 'acme-files', key: 'GOOG…' },
    azure: { bucket: 'files', account: 'acmestorage' },
    r2: { bucket: 'acme-files', account: '0123456789abcdef0123456789abcdef' },
    backblaze: { bucket: 'acme-files', region: 'us-west-004' },
    wasabi: { bucket: 'acme-files', region: 'eu-central-1' },
    onedrive: { site: 'https://contoso.sharepoint.com/sites/files' },
};

/**
 * Settings → File storage: where the company's files are kept. Owners and
 * Admins connect storage of their own, pick where new files go, and move
 * the rest there. Keys go in and never come back out.
 */
export default function CompanyStorage({
    connections,
    platform,
    elsewhere,
    moving,
    providers,
}: Props) {
    const { t } = useTranslation();
    const [open, setOpen] = useState<string | null>(null);
    const active = connections.find((c) => c.active);
    const here = active?.label ?? t('companyStorage.platform');
    const { start, stop } = usePoll(POLL_MS, {}, { autoStart: false });

    useEffect(() => {
        if (moving) {
            start();
        } else {
            stop();
        }

        return stop;
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [moving]);

    const choose = (id: number | null, service: string) => {
        if (window.confirm(t('companyStorage.useConfirm', { service }))) {
            router.post(pick.url(), { connection: id }, KEEP);
        }
    };

    const moveAll = () => {
        if (
            window.confirm(
                t('companyStorage.moveConfirm', {
                    files: elsewhere,
                    service: here,
                }),
            )
        ) {
            router.post(move.url(), {}, KEEP);
        }
    };

    const chosen = providers.find((p) => p.value === open);

    return (
        <>
            <Head title={t('companyStorage.title')} />

            <div className="flex max-w-3xl flex-col gap-8 p-4 md:p-6">
                <Heading
                    title={t('companyStorage.title')}
                    description={t('companyStorage.description')}
                />

                <section className="grid gap-3">
                    <Heading variant="small" title={t('companyStorage.now')} />

                    <Place
                        icon={<HardDrive className="size-5" />}
                        name={t('companyStorage.platform')}
                        detail={t('companyStorage.platformUse', {
                            used: formatBytes(platform.bytes),
                            limit: formatBytes(platform.limit_mb * MEGABYTE),
                        })}
                        active={platform.active}
                    >
                        {!platform.active && (
                            <Button
                                size="sm"
                                variant="outline"
                                disabled={moving}
                                onClick={() =>
                                    choose(null, t('companyStorage.platform'))
                                }
                            >
                                {t('companyStorage.use')}
                            </Button>
                        )}
                    </Place>

                    {connections.map((connection) => (
                        <Connection
                            key={connection.id}
                            connection={connection}
                            moving={moving}
                            onUse={() =>
                                choose(connection.id, connection.label)
                            }
                            onReconnect={() => setOpen(connection.provider)}
                        />
                    ))}

                    {moving ? (
                        <p
                            role="status"
                            className="flex items-center gap-2 rounded-xl bg-muted px-4 py-3 text-sm"
                        >
                            <Spinner />
                            {t('companyStorage.moving', {
                                service: here,
                                files: elsewhere,
                            })}
                        </p>
                    ) : (
                        elsewhere > 0 && (
                            <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-500/40 bg-amber-500/10 px-4 py-3 text-sm">
                                <span className="min-w-0 flex-1 basis-64">
                                    {t('companyStorage.elsewhere', {
                                        files: elsewhere,
                                        service: here,
                                    })}
                                </span>
                                <Button size="sm" onClick={moveAll}>
                                    {t('companyStorage.move')}
                                </Button>
                            </div>
                        )
                    )}
                </section>

                <section className="grid gap-3">
                    <Heading
                        variant="small"
                        title={t('companyStorage.choose')}
                        description={t('companyStorage.chooseHint')}
                    />
                    <div className="grid gap-2 sm:grid-cols-2">
                        {providers.map((provider) => (
                            <button
                                key={provider.value}
                                type="button"
                                disabled={!provider.ready}
                                aria-pressed={open === provider.value}
                                onClick={() => setOpen(provider.value)}
                                className={cn(
                                    'flex min-h-12 items-center justify-between gap-2 rounded-xl border px-4 py-2 text-start text-sm font-medium',
                                    provider.ready
                                        ? 'hover:bg-muted'
                                        : 'cursor-not-allowed text-muted-foreground',
                                    open === provider.value &&
                                        'border-primary ring-1 ring-primary',
                                )}
                            >
                                <span className="flex min-w-0 items-center gap-3">
                                    <Cloud className="size-4 shrink-0" />
                                    <bdi>{provider.label}</bdi>
                                </span>
                                {!provider.ready && (
                                    <Badge variant="secondary">
                                        {t('companyStorage.soon')}
                                    </Badge>
                                )}
                            </button>
                        ))}
                    </div>

                    {chosen?.ready && (
                        <ConnectForm
                            key={chosen.value}
                            provider={chosen}
                            onDone={() => setOpen(null)}
                        />
                    )}
                </section>

                <section className="rounded-xl border p-4 text-sm">
                    <h2 className="font-medium">{t('companyStorage.note')}</h2>
                    <ul className="mt-2 list-disc space-y-1.5 ps-5 text-muted-foreground">
                        {NOTES.map((note) => (
                            <li key={note}>
                                {t(`companyStorage.notes.${note}`)}
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
        </>
    );
}

function Place({
    icon,
    name,
    detail,
    active,
    problem,
    children,
}: {
    icon: ReactNode;
    name: string;
    detail: ReactNode;
    active: boolean;
    problem?: string;
    children?: ReactNode;
}) {
    const { t } = useTranslation();

    return (
        <div
            className={cn(
                'flex flex-col gap-3 rounded-2xl border p-4',
                active && 'border-primary',
            )}
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex min-w-0 items-center gap-3">
                    <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-muted">
                        {icon}
                    </span>
                    <div className="min-w-0 text-sm">
                        <p className="flex flex-wrap items-center gap-2 font-medium">
                            <bdi>{name}</bdi>
                            {active && (
                                <Badge>{t('companyStorage.inUse')}</Badge>
                            )}
                        </p>
                        <p className="text-muted-foreground">{detail}</p>
                    </div>
                </div>
                <div className="flex flex-wrap gap-2">{children}</div>
            </div>
            {problem && (
                <p
                    role="alert"
                    className="flex items-start gap-2 rounded-xl bg-destructive/10 px-4 py-3 text-sm text-destructive"
                >
                    <CircleAlert className="mt-0.5 size-4 shrink-0" />
                    {problem}
                </p>
            )}
        </div>
    );
}

function Connection({
    connection,
    moving,
    onUse,
    onReconnect,
}: {
    connection: StorageConnection;
    moving: boolean;
    onUse: () => void;
    onReconnect: () => void;
}) {
    const { t } = useTranslation();
    const [testing, setTesting] = useState(false);
    const { id, label, account, active, files, bytes, problem } = connection;

    const runTest = () => {
        setTesting(true);
        router.post(
            test.url({ storageConnection: id }),
            {},
            { ...KEEP, onFinish: () => setTesting(false) },
        );
    };

    const remove = () => {
        if (
            window.confirm(
                t('companyStorage.removeConfirm', { service: label, account }),
            )
        ) {
            router.delete(destroy.url({ storageConnection: id }), KEEP);
        }
    };

    return (
        <Place
            icon={<Cloud className="size-5" />}
            name={label}
            detail={
                <>
                    <bdi className="break-all">{account}</bdi>
                    <span className="block">
                        {t('companyStorage.count', {
                            files,
                            size: formatBytes(bytes),
                        })}
                    </span>
                    {!active && files > 0 && (
                        <span className="block">
                            {t('companyStorage.hasFiles')}
                        </span>
                    )}
                </>
            }
            active={active}
            problem={
                problem ? t(`companyStorage.problems.${problem}`) : undefined
            }
        >
            {problem && (
                <Button size="sm" onClick={onReconnect}>
                    {t('companyStorage.reconnect')}
                </Button>
            )}
            {!active && (
                <Button
                    size="sm"
                    variant="outline"
                    disabled={moving}
                    onClick={onUse}
                >
                    {t('companyStorage.use')}
                </Button>
            )}
            <Button
                size="sm"
                variant="outline"
                disabled={testing}
                onClick={runTest}
            >
                {testing ? <Spinner /> : <RefreshCw />}
                {t('companyStorage.test')}
            </Button>
            {!active && files === 0 && (
                <Button
                    size="sm"
                    variant="ghost"
                    className="text-destructive"
                    onClick={remove}
                >
                    <Trash2 />
                    {t('companyStorage.remove')}
                </Button>
            )}
        </Place>
    );
}

/**
 * The keys of a service, or the way to sign in to it.
 */
function ConnectForm({
    provider,
    onDone,
}: {
    provider: StorageProvider;
    onDone: () => void;
}) {
    const { t } = useTranslation();
    const { value, label, signs_in: signsIn, fields } = provider;
    const form = useForm<Record<StorageField | 'connection', string>>({
        bucket: '',
        region: '',
        account: '',
        key: '',
        secret: '',
        site: '',
        connection: '',
    });
    const isAzure = value === 'azure';

    const name = (field: StorageField) => {
        if (isAzure) {
            const azure: Partial<Record<StorageField, string>> = {
                bucket: 'container',
                account: 'storageAccount',
                secret: 'accountKey',
            };

            return t(`companyStorage.fields.${azure[field] ?? field}`);
        }

        return t(`companyStorage.fields.${field}`);
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (signsIn) {
            form.post(signIn.url({ provider: value }), KEEP);

            return;
        }

        form.transform((data) =>
            Object.fromEntries(
                fields.map((field) => [field, data[field].trim()]),
            ),
        );
        form.post(connect.url({ provider: value }), {
            ...KEEP,
            onSuccess: onDone,
        });
    };

    return (
        <form onSubmit={submit} className="grid gap-4 rounded-2xl border p-5">
            <h3 className="font-semibold">
                <bdi>{label}</bdi>
            </h3>
            <p className="text-sm text-muted-foreground">
                {signsIn
                    ? t('companyStorage.signInHint', { service: label })
                    : t(`companyStorage.help.${value}`)}
            </p>

            <div className="grid gap-4 md:grid-cols-2">
                {fields.map((field) => {
                    const id = `storage-${field}`;
                    const shared = {
                        id,
                        value: form.data[field],
                        required: field !== 'site',
                        placeholder: EXAMPLES[value]?.[field] ?? '',
                        onChange: (e: { target: { value: string } }) =>
                            form.setData(field, e.target.value),
                    };

                    return (
                        <div
                            key={field}
                            className={cn(
                                'grid content-start gap-2',
                                field === 'site' && 'md:col-span-2',
                            )}
                        >
                            <Label htmlFor={id}>{name(field)}</Label>
                            {field === 'secret' ? (
                                <PasswordInput
                                    {...shared}
                                    dir="ltr"
                                    autoComplete="new-password"
                                />
                            ) : (
                                <Input
                                    {...shared}
                                    dir="ltr"
                                    autoComplete="off"
                                    spellCheck={false}
                                />
                            )}
                            {field === 'site' && (
                                <p className="text-xs text-muted-foreground">
                                    {t('companyStorage.siteHint')}
                                </p>
                            )}
                            <InputError message={form.errors[field]} />
                        </div>
                    );
                })}
            </div>

            <InputError message={form.errors.connection} />

            <div className="flex flex-wrap gap-2">
                <Button type="submit" disabled={form.processing}>
                    {form.processing ? <Spinner /> : signsIn && <LogIn />}
                    {form.processing && !signsIn
                        ? t('companyStorage.testing')
                        : signsIn
                          ? t('companyStorage.signIn', { service: label })
                          : t('companyStorage.connect')}
                </Button>
                <Button type="button" variant="ghost" onClick={onDone}>
                    {t('companyStorage.cancel')}
                </Button>
            </div>
        </form>
    );
}

CompanyStorage.layout = {
    breadcrumbs: [{ title: 'nav.storage', href: show() }],
};
