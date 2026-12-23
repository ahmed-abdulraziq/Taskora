import { router } from '@inertiajs/react';
import { Copy, Github, KeyRound, Pause, Play, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/hooks/use-locale';
import { cn } from '@/lib/utils';
import { destroy, enable, pause, rotate } from '@/routes/integrations/github';

export type GitHubIntegration = {
    saved: boolean;
    enabled: boolean;
    webhook_url: string | null;
    last_delivery_at: string | null;
    last_event: string | null;
    last_repository: string | null;
};

const KEEP = { preserveScroll: true } as const;

// What the company's GitHub App needs, as GitHub names it.
const PERMISSIONS = [
    'Contents: Read-only',
    'Pull requests: Read-only',
    'Issues: Read-only',
    'Actions: Read-only',
    'Metadata: Read-only',
];
const EVENTS = [
    'Push',
    'Pull request',
    'Pull request review',
    'Issues',
    'Issue comment',
    'Commit comment',
    'Create',
    'Delete',
    'Release',
    'Workflow run',
];
// What a webhook, rather than an app, picks to get all of these.
const WEBHOOK_EVENTS = 'Send me everything';
const CONTENT_TYPE = 'Content type: application/json';
const EXAMPLES = ['WEB-12: Fix the sign-in page', 'feature/web-12-sign-in'];

const STEPS: {
    key: string;
    show?: 'url' | 'secret' | 'permissions' | 'examples';
}[] = [
    { key: 'app' },
    { key: 'url', show: 'url' },
    { key: 'secret', show: 'secret' },
    { key: 'permissions', show: 'permissions' },
    { key: 'install' },
    { key: 'use', show: 'examples' },
];

/**
 * Settings → Integrations → GitHub (T-505): the company's own GitHub App,
 * or an organization or repository webhook, sends pushes and pull
 * requests here, signed with a secret shown once.
 */
export function GitHubCard({ github }: { github: GitHubIntegration }) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const [secret, setSecret] = useState<string | null>(null);
    const [copied, setCopied] = useState<'url' | 'secret' | null>(null);
    const state = !github.saved
        ? 'not_set_up'
        : github.enabled
          ? 'active'
          : 'off';

    // The secret comes once, right after it is made.
    useEffect(
        () =>
            router.on('flash', (event) => {
                const flash = (event as CustomEvent).detail?.flash as
                    | { githubSecret?: string }
                    | undefined;

                if (flash?.githubSecret) {
                    setSecret(flash.githubSecret);
                }
            }),
        [],
    );

    const copy = (what: 'url' | 'secret', text: string) => {
        void navigator.clipboard?.writeText(text).then(() => {
            setCopied(what);
            window.setTimeout(() => setCopied(null), 2000);
        });
    };

    const remove = () => {
        if (window.confirm(t('integrations.github.removeConfirm'))) {
            router.delete(destroy.url(), {
                ...KEEP,
                onSuccess: () => setSecret(null),
            });
        }
    };

    const newSecret = () => {
        if (
            !secret &&
            !window.confirm(t('integrations.github.rotateConfirm'))
        ) {
            return;
        }

        router.post(rotate.url(), {}, KEEP);
    };

    const when = (iso: string) =>
        new Intl.DateTimeFormat(locale === 'ar' ? 'ar-EG' : 'en-GB', {
            dateStyle: 'medium',
            timeStyle: 'short',
        }).format(new Date(iso));

    return (
        <section
            aria-labelledby="github-title"
            className="flex flex-col gap-6 rounded-2xl border p-5"
        >
            <header className="flex flex-wrap items-start justify-between gap-3">
                <div className="flex items-start gap-3">
                    <span className="flex size-10 items-center justify-center rounded-xl bg-foreground/5">
                        <Github className="size-5" />
                    </span>
                    <div className="space-y-1">
                        <h2 id="github-title" className="font-semibold">
                            {t('integrations.github.title')}
                        </h2>
                        <p className="max-w-xl text-sm text-muted-foreground">
                            {t('integrations.github.intro')}
                        </p>
                    </div>
                </div>
                <span
                    className={cn(
                        'rounded-full px-2.5 py-1 text-xs font-medium',
                        state === 'active'
                            ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400'
                            : 'bg-muted text-muted-foreground',
                    )}
                >
                    {t(`integrations.github.states.${state}`)}
                </span>
            </header>

            {!github.saved ? (
                <div>
                    <Button onClick={() => router.post(enable.url(), {}, KEEP)}>
                        <Github />
                        {t('integrations.github.turnOn')}
                    </Button>
                </div>
            ) : (
                <>
                    <div className="grid gap-4">
                        <Field
                            label={t('integrations.github.webhookUrl')}
                            value={github.webhook_url ?? ''}
                            copied={copied === 'url'}
                            onCopy={() => copy('url', github.webhook_url ?? '')}
                        />
                        {secret ? (
                            <div className="grid gap-2">
                                <Field
                                    label={t('integrations.github.secret')}
                                    value={secret}
                                    copied={copied === 'secret'}
                                    onCopy={() => copy('secret', secret)}
                                />
                                <p
                                    role="status"
                                    className="rounded-xl bg-amber-500/10 px-4 py-3 text-sm text-amber-800 dark:text-amber-300"
                                >
                                    {t('integrations.github.secretOnce')}
                                </p>
                            </div>
                        ) : (
                            <div className="grid gap-1 text-sm">
                                <span className="font-medium">
                                    {t('integrations.github.secret')}
                                </span>
                                <span className="text-muted-foreground">
                                    {t('integrations.github.secretHidden')}
                                </span>
                            </div>
                        )}
                        <p className="text-sm text-muted-foreground">
                            {github.last_delivery_at
                                ? t('integrations.github.lastDelivery', {
                                      event: github.last_event ?? '',
                                      repository: github.last_repository ?? '—',
                                      when: when(github.last_delivery_at),
                                  })
                                : t('integrations.github.noDelivery')}
                        </p>
                    </div>

                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" onClick={newSecret}>
                            <KeyRound />
                            {t('integrations.github.newSecret')}
                        </Button>
                        {github.enabled ? (
                            <Button
                                variant="outline"
                                onClick={() =>
                                    router.post(pause.url(), {}, KEEP)
                                }
                            >
                                <Pause />
                                {t('integrations.github.pause')}
                            </Button>
                        ) : (
                            <Button
                                variant="outline"
                                onClick={() =>
                                    router.post(enable.url(), {}, KEEP)
                                }
                            >
                                <Play />
                                {t('integrations.github.resume')}
                            </Button>
                        )}
                        <Button
                            variant="ghost"
                            className="text-destructive"
                            onClick={remove}
                        >
                            <Trash2 />
                            {t('integrations.github.remove')}
                        </Button>
                    </div>
                </>
            )}

            <details className="group rounded-xl border p-4 text-sm">
                <summary className="cursor-pointer font-medium">
                    {t('integrations.github.help.title')}
                </summary>
                <ol className="mt-3 list-decimal space-y-3 ps-5 text-muted-foreground">
                    {STEPS.map((step) => (
                        <li key={step.key} className="space-y-2">
                            <span className="block">
                                {t(`integrations.github.help.${step.key}`)}
                            </span>
                            {step.show === 'url' && (
                                <Chips
                                    items={[
                                        ...(github.webhook_url
                                            ? [github.webhook_url]
                                            : []),
                                        CONTENT_TYPE,
                                    ]}
                                />
                            )}
                            {step.show === 'permissions' && (
                                <>
                                    <Chips items={PERMISSIONS} />
                                    <Chips items={EVENTS} />
                                    <span className="block">
                                        {t(
                                            'integrations.github.help.everything',
                                        )}
                                    </span>
                                    <Chips items={[WEBHOOK_EVENTS]} />
                                </>
                            )}
                            {step.show === 'examples' && (
                                <Chips items={EXAMPLES} />
                            )}
                        </li>
                    ))}
                </ol>
            </details>
        </section>
    );
}

function Field({
    label,
    value,
    copied,
    onCopy,
}: {
    label: string;
    value: string;
    copied: boolean;
    onCopy: () => void;
}) {
    const { t } = useTranslation();

    return (
        <div className="grid gap-2">
            <span className="text-sm font-medium">{label}</span>
            <span className="flex items-center gap-2">
                <code
                    dir="ltr"
                    className="min-w-0 flex-1 truncate rounded-md bg-muted px-2 py-1.5 text-xs"
                >
                    {value}
                </code>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={onCopy}
                >
                    <Copy />
                    {copied
                        ? t('integrations.help.copied')
                        : t('integrations.help.copy')}
                </Button>
            </span>
        </div>
    );
}

function Chips({ items }: { items: string[] }) {
    return (
        <span className="flex flex-wrap gap-1.5" dir="ltr">
            {items.map((item) => (
                <code
                    key={item}
                    className="max-w-full truncate rounded-md bg-muted px-1.5 py-0.5 text-xs text-foreground"
                >
                    {item}
                </code>
            ))}
        </span>
    );
}
