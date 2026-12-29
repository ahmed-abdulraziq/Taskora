import { Link, usePage } from '@inertiajs/react';
import {
    CircleCheck,
    CircleDot,
    CircleX,
    GitBranch,
    GitCommitHorizontal,
    GitMerge,
    GitPullRequest,
    GitPullRequestClosed,
    Github,
    MessageSquare,
    Settings,
    Tag,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/hooks/use-locale';
import { formatMessageTime } from '@/lib/chat';
import { repositoryEventSentence } from '@/lib/github';
import { cn } from '@/lib/utils';
import { github as githubTab, settings } from '@/routes/projects';
import type { RepositoryEventKind, RepositoryFeed } from '@/types';

const GREEN = 'text-emerald-600 dark:text-emerald-400';
const VIOLET = 'text-violet-600 dark:text-violet-400';
const RED = 'text-destructive';
const GRAY = 'text-muted-foreground';

const LOOKS: Record<RepositoryEventKind, [LucideIcon, string]> = {
    pushed: [GitCommitHorizontal, GRAY],
    force_pushed: [GitCommitHorizontal, RED],
    branch_created: [GitBranch, GRAY],
    branch_deleted: [GitBranch, GRAY],
    tag_created: [Tag, GRAY],
    tag_deleted: [Tag, GRAY],
    pull_request_opened: [GitPullRequest, GREEN],
    pull_request_ready: [GitPullRequest, GREEN],
    pull_request_merged: [GitMerge, VIOLET],
    pull_request_closed: [GitPullRequestClosed, RED],
    pull_request_reopened: [GitPullRequest, GREEN],
    pull_request_approved: [CircleCheck, GREEN],
    changes_requested: [CircleX, RED],
    pull_request_reviewed: [MessageSquare, GRAY],
    pull_request_commented: [MessageSquare, GRAY],
    issue_opened: [CircleDot, GREEN],
    issue_closed: [CircleCheck, VIOLET],
    issue_reopened: [CircleDot, GREEN],
    issue_commented: [MessageSquare, GRAY],
    commit_commented: [MessageSquare, GRAY],
    released: [Tag, GREEN],
    workflow_passed: [CircleCheck, GREEN],
    workflow_failed: [CircleX, RED],
};

/**
 * The GitHub tab: the repositories linked to the project and everything
 * that happened in them, newest first, with or without a task number.
 * Staff only.
 */
export function ProjectGitHubTab({
    projectKey,
    feed,
    canManage,
}: {
    projectKey: string;
    feed: RepositoryFeed;
    canManage: boolean;
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const { url } = usePage();
    const older = url.includes('before=');

    return (
        <div className="grid gap-3">
            <div className="flex flex-wrap items-center gap-2">
                <ul className="me-auto flex min-w-0 flex-wrap gap-2">
                    {feed.repositories.map((repository) => (
                        <li
                            key={repository.id}
                            className="flex min-w-0 items-center gap-1.5 rounded-full border px-3 py-1 text-xs"
                        >
                            <Github className="size-3.5 shrink-0" />
                            <span dir="ltr" className="truncate font-mono">
                                {repository.repository}
                            </span>
                        </li>
                    ))}
                </ul>
                {canManage && (
                    <Button variant="outline" size="sm" asChild>
                        <Link href={settings({ project: projectKey })}>
                            <Settings className="size-4" />
                            {t('github.tab.manage')}
                        </Link>
                    </Button>
                )}
            </div>

            {feed.items.length === 0 ? (
                <p className="rounded-xl border border-dashed px-4 py-10 text-center text-sm text-muted-foreground">
                    {feed.repositories.length === 0
                        ? t('github.tab.noRepositories')
                        : t('github.tab.empty')}
                </p>
            ) : (
                <ol className="divide-y rounded-2xl border bg-card">
                    {feed.items.map((item) => {
                        const [Icon, style] = LOOKS[item.kind];

                        return (
                            <li
                                key={item.id}
                                className="flex items-start gap-3 px-4 py-3 text-sm"
                            >
                                <Icon
                                    aria-hidden="true"
                                    className={cn(
                                        'mt-0.5 size-4 shrink-0',
                                        style,
                                    )}
                                />
                                <div className="grid min-w-0 flex-1 gap-1">
                                    <p className="font-medium break-words">
                                        {item.url ? (
                                            <a
                                                href={item.url}
                                                target="_blank"
                                                rel="noreferrer noopener"
                                                className="hover:underline"
                                            >
                                                {repositoryEventSentence(
                                                    t,
                                                    item,
                                                )}
                                            </a>
                                        ) : (
                                            repositoryEventSentence(t, item)
                                        )}
                                    </p>
                                    {item.title &&
                                        item.commits.length === 0 && (
                                            <p className="truncate">
                                                <bdi>{item.title}</bdi>
                                            </p>
                                        )}
                                    {item.excerpt && (
                                        <p
                                            className="border-s-2 ps-2 break-words text-muted-foreground"
                                            dir="auto"
                                        >
                                            {item.excerpt}
                                        </p>
                                    )}
                                    {item.commits.length > 0 && (
                                        <ul className="grid gap-0.5">
                                            {item.commits.map((commit) => (
                                                <li
                                                    key={commit.sha}
                                                    className="flex min-w-0 items-baseline gap-2"
                                                >
                                                    <a
                                                        href={
                                                            commit.url ||
                                                            undefined
                                                        }
                                                        target="_blank"
                                                        rel="noreferrer noopener"
                                                        dir="ltr"
                                                        className="shrink-0 font-mono text-xs text-primary hover:underline"
                                                    >
                                                        {commit.sha}
                                                    </a>
                                                    <span className="truncate">
                                                        <bdi>
                                                            {commit.title}
                                                        </bdi>
                                                    </span>
                                                </li>
                                            ))}
                                            {(item.count ?? 0) >
                                                item.commits.length && (
                                                <li className="text-xs text-muted-foreground">
                                                    {t(
                                                        'github.tab.moreCommits',
                                                        {
                                                            count:
                                                                (item.count ??
                                                                    0) -
                                                                item.commits
                                                                    .length,
                                                        },
                                                    )}
                                                </li>
                                            )}
                                        </ul>
                                    )}
                                    <p className="flex flex-wrap gap-x-2 text-xs text-muted-foreground">
                                        <span dir="ltr" className="font-mono">
                                            {item.repository}
                                        </span>
                                        {item.created_at && (
                                            <time dateTime={item.created_at}>
                                                {formatMessageTime(
                                                    item.created_at,
                                                    locale,
                                                )}
                                            </time>
                                        )}
                                    </p>
                                </div>
                            </li>
                        );
                    })}
                </ol>
            )}

            <div className="flex gap-2">
                {older && (
                    <Button variant="ghost" size="sm" asChild>
                        <Link
                            href={githubTab({ project: projectKey })}
                            preserveScroll
                        >
                            {t('collaboration.activity.newest')}
                        </Link>
                    </Button>
                )}
                {feed.next && (
                    <Button variant="outline" size="sm" asChild>
                        <Link
                            href={githubTab(
                                { project: projectKey },
                                { query: { before: feed.next } },
                            )}
                            preserveScroll
                        >
                            {t('collaboration.activity.older')}
                        </Link>
                    </Button>
                )}
            </div>
        </div>
    );
}
