import { Flag, Plus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    MilestoneDialog,
    type MilestoneProject,
} from '@/components/calendar/milestone-dialog';
import { ProgressBar } from '@/components/projects/bits';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/hooks/use-locale';
import { formatDay } from '@/lib/calendar';
import { cn } from '@/lib/utils';
import type { ColorName, Milestone } from '@/types';

const FULL_DATE: Intl.DateTimeFormatOptions = {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
};

/**
 * A project's milestones (T-304), soonest first, each with how many of
 * its tasks are done. People who edit the project's tasks add and change
 * them.
 */
export function MilestonesPanel({
    project,
    milestones,
    canEdit,
    date,
}: {
    project: MilestoneProject & { color: ColorName };
    milestones: Milestone[];
    canEdit: boolean;
    /** The date a new milestone starts on: the day being looked at. */
    date?: string;
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const [editing, setEditing] = useState<Milestone | null>(null);
    const [adding, setAdding] = useState(false);

    return (
        <section className="grid gap-3 rounded-2xl border bg-card p-4">
            <div className="flex items-center gap-2">
                <h2 className="me-auto flex items-center gap-1.5 font-semibold">
                    <Flag className="size-4" />
                    {t('milestones.title')}
                </h2>
                {canEdit && (
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => setAdding(true)}
                    >
                        <Plus className="size-4" />
                        {t('milestones.add')}
                    </Button>
                )}
            </div>

            {milestones.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('milestones.empty')}
                </p>
            ) : (
                <ul className="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                    {milestones.map((m) => (
                        <li key={m.id}>
                            <button
                                type="button"
                                disabled={!canEdit}
                                className="grid w-full gap-1.5 rounded-xl border p-3 text-start enabled:hover:bg-muted"
                                onClick={() => setEditing(m)}
                            >
                                <span className="flex items-center gap-2">
                                    <span
                                        className="min-w-0 flex-1 truncate text-sm font-medium"
                                        dir="auto"
                                    >
                                        {m.name}
                                    </span>
                                    <span
                                        className={cn(
                                            'shrink-0 text-xs',
                                            m.is_overdue
                                                ? 'text-red-600 dark:text-red-400'
                                                : 'text-muted-foreground',
                                        )}
                                    >
                                        {formatDay(m.due_on, locale, FULL_DATE)}
                                    </span>
                                </span>
                                <ProgressBar
                                    value={m.progress}
                                    color={project.color}
                                />
                                <span className="flex gap-2 text-xs text-muted-foreground">
                                    <span className="me-auto">
                                        {m.tasks_count === 0
                                            ? t('milestones.noTasks')
                                            : t('milestones.progress', {
                                                  done: m.tasks_done_count,
                                                  total: m.tasks_count,
                                              })}
                                    </span>
                                    {m.is_done && (
                                        <span className="text-emerald-600 dark:text-emerald-400">
                                            {t('milestones.reached')}
                                        </span>
                                    )}
                                    {m.is_overdue && (
                                        <span className="text-red-600 dark:text-red-400">
                                            {t('milestones.overdue')}
                                        </span>
                                    )}
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}

            <MilestoneDialog
                open={adding || editing !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setAdding(false);
                        setEditing(null);
                    }
                }}
                projects={[project]}
                projectId={project.id}
                milestone={editing}
                date={date}
            />
        </section>
    );
}
