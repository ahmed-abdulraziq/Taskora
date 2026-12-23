import {
    GitCommitHorizontal,
    GitMerge,
    GitPullRequest,
    GitPullRequestClosed,
    GitPullRequestDraft,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useLocale } from '@/hooks/use-locale';
import { formatMessageTime } from '@/lib/chat';
import { cn } from '@/lib/utils';
import type { GitHubLinkItem } from '@/types';

const ICONS: Record<GitHubLinkItem['state'], LucideIcon> = {
    open: GitPullRequest,
    draft: GitPullRequestDraft,
    closed: GitPullRequestClosed,
    merged: GitMerge,
    pushed: GitCommitHorizontal,
};

const STATE_STYLES: Record<GitHubLinkItem['state'], string> = {
    open: 'text-emerald-600 dark:text-emerald-400',
    draft: 'text-muted-foreground',
    closed: 'text-destructive',
    merged: 'text-violet-600 dark:text-violet-400',
    pushed: 'text-muted-foreground',
};

/**
 * Pull requests and commits that name the task, such as "VTX-123: fix
 * the login page" (T-505). Staff only; it shows once there is one.
 */
export function TaskGitHubLinks({ links }: { links: GitHubLinkItem[] }) {
    const { t } = useTranslation();
    const { locale } = useLocale();

    if (links.length === 0) {
        return null;
    }

    return (
        <section className="grid gap-2">
            <h3 className="text-sm font-medium">{t('github.drawer.title')}</h3>
            <ul className="grid gap-1.5">
                {links.map((link) => {
                    const Icon = ICONS[link.state];
                    const ref =
                        link.kind === 'pull_request'
                            ? `#${link.number}`
                            : (link.sha ?? '');

                    return (
                        <li
                            key={link.id}
                            className="flex items-start gap-2 rounded-lg border px-3 py-2 text-sm"
                        >
                            <Icon
                                className={cn(
                                    'mt-0.5 size-4 shrink-0',
                                    STATE_STYLES[link.state],
                                )}
                                aria-label={t(`github.states.${link.state}`)}
                            />
                            <div className="grid min-w-0 flex-1 gap-0.5">
                                <a
                                    href={link.url || undefined}
                                    target="_blank"
                                    rel="noreferrer noopener"
                                    className="truncate font-medium hover:underline"
                                    dir="auto"
                                >
                                    {link.title}
                                </a>
                                <span className="flex flex-wrap items-center gap-x-2 text-xs text-muted-foreground">
                                    <span dir="ltr" className="font-mono">
                                        {link.repository} {ref}
                                    </span>
                                    <span>
                                        {t(`github.states.${link.state}`)}
                                    </span>
                                    {link.author && (
                                        <span dir="ltr">@{link.author}</span>
                                    )}
                                    <time dateTime={link.happened_at}>
                                        {formatMessageTime(
                                            link.happened_at,
                                            locale,
                                        )}
                                    </time>
                                </span>
                            </div>
                        </li>
                    );
                })}
            </ul>
        </section>
    );
}
