import { Link, router } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    Briefcase,
    Check,
    FolderPlus,
    ImageIcon,
    Landmark,
    ListChecks,
    UserPlus,
    X,
} from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { index as clients } from '@/routes/clients';
import { edit as companySettings } from '@/routes/company';
import { hide } from '@/routes/company/getting-started';
import { settings as erpSettings } from '@/routes/erp';
import { index as members } from '@/routes/members';
import { show as project } from '@/routes/projects';
import type { GettingStartedData, GettingStartedStep } from '@/types';

const ICONS: Record<GettingStartedStep, LucideIcon> = {
    project: FolderPlus,
    tasks: ListChecks,
    people: UserPlus,
    client: Briefcase,
    logo: ImageIcon,
    erp: Landmark,
};

/**
 * A new company's first steps, for its Owners and Admins: what's done,
 * and a way straight to each of the rest.
 */
export function GettingStarted({
    data,
    onNewProject,
}: {
    data: GettingStartedData;
    onNewProject: () => void;
}) {
    const { t } = useTranslation();
    const done = data.steps.filter((step) => step.done).length;
    const next = data.steps.find((step) => !step.done)?.key;

    const links: Record<GettingStartedStep, string | null> = {
        project: null,
        // Tasks live in a project: without one, making it comes first.
        tasks: data.project ? project.url({ project: data.project }) : null,
        people: members.url(),
        client: clients.url(),
        logo: companySettings.url(),
        erp: erpSettings.url(),
    };

    return (
        <section
            className="rounded-2xl border bg-card p-4 md:p-5"
            aria-label={t('gettingStarted.title')}
        >
            <div className="flex items-start gap-3">
                <div className="me-auto space-y-1">
                    <h2 className="font-semibold">
                        {t('gettingStarted.title')}
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        {t('gettingStarted.progress', {
                            done,
                            total: data.steps.length,
                        })}
                    </p>
                </div>
                <Button
                    variant="ghost"
                    size="sm"
                    className="text-muted-foreground"
                    onClick={() =>
                        router.post(hide.url(), {}, { preserveScroll: true })
                    }
                >
                    <X />
                    {t('gettingStarted.hide')}
                </Button>
            </div>
            <div
                className="mt-3 h-1.5 overflow-hidden rounded-full bg-muted"
                aria-hidden="true"
            >
                <div
                    className="h-full rounded-full bg-primary transition-[width]"
                    style={{ width: `${(done / data.steps.length) * 100}%` }}
                />
            </div>

            <ol className="mt-4 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                {data.steps.map((step) => {
                    const Icon = step.done ? Check : ICONS[step.key];
                    const href = links[step.key];
                    const button = t(`gettingStarted.steps.${step.key}.action`);

                    return (
                        <li
                            key={step.key}
                            className={cn(
                                'flex gap-3 rounded-xl border p-3',
                                step.done && 'bg-muted/40',
                            )}
                        >
                            <span
                                className={cn(
                                    'flex size-9 shrink-0 items-center justify-center rounded-lg bg-accent text-accent-foreground',
                                    step.done &&
                                        'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400',
                                )}
                            >
                                <Icon className="size-4" />
                            </span>
                            <div className="flex min-w-0 flex-1 flex-col items-start gap-1">
                                <h3
                                    className={cn(
                                        'text-sm font-medium',
                                        step.done && 'text-muted-foreground',
                                    )}
                                >
                                    {t(
                                        `gettingStarted.steps.${step.key}.title`,
                                    )}
                                    {step.done && (
                                        <span className="sr-only">
                                            {t('gettingStarted.done')}
                                        </span>
                                    )}
                                </h3>
                                {!step.done && (
                                    <>
                                        <p className="mb-2 text-xs text-muted-foreground">
                                            {t(
                                                `gettingStarted.steps.${step.key}.text`,
                                            )}
                                        </p>
                                        {href ? (
                                            <Button
                                                variant={
                                                    step.key === next
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                                size="sm"
                                                className="mt-auto"
                                                asChild
                                            >
                                                <Link href={href}>
                                                    {button}
                                                </Link>
                                            </Button>
                                        ) : (
                                            <Button
                                                variant={
                                                    step.key === next
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                                size="sm"
                                                className="mt-auto"
                                                disabled={step.key === 'tasks'}
                                                onClick={onNewProject}
                                            >
                                                {button}
                                            </Button>
                                        )}
                                    </>
                                )}
                            </div>
                        </li>
                    );
                })}
            </ol>
        </section>
    );
}
