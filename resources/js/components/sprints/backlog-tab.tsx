import { router } from '@inertiajs/react';
import {
    CalendarRange,
    CheckCircle2,
    MoreHorizontal,
    Pencil,
    Play,
    Plus,
    Target,
    Trash2,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import type { DragEvent, ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { NativeSelect } from '@/components/native-select';
import { AvatarStack, StatusBadge, TypeIcon } from '@/components/projects/bits';
import { BurndownChart, VelocityChart } from '@/components/sprints/charts';
import {
    CompleteSprintDialog,
    SprintDialog,
    StartSprintDialog,
    deleteSprint,
} from '@/components/sprints/sprint-dialogs';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useLocale } from '@/hooks/use-locale';
import { useTaskDrawer } from '@/hooks/use-task-drawer';
import { addDays, formatDay } from '@/lib/calendar';
import { cn } from '@/lib/utils';
import { move } from '@/routes/projects/backlog';
import type {
    Sprint,
    SprintPlan,
    SprintReport,
    SprintWithTasks,
    Task,
} from '@/types';

const SHORT_DATE: Intl.DateTimeFormatOptions = {
    day: 'numeric',
    month: 'short',
};
/** The drag payload: a task's id. */
const DRAG_TYPE = 'application/x-taskora-task';
/** The backlog, as a move target. */
const BACKLOG = 'backlog';

type Target = number | typeof BACKLOG;

function points(tasks: Task[]): { total: number; done: number } {
    return tasks.reduce(
        (sum, task) => ({
            total: sum.total + (task.story_points ?? 0),
            done: sum.done + (task.is_done ? (task.story_points ?? 0) : 0),
        }),
        { total: 0, done: 0 },
    );
}

/**
 * The Backlog tab (T-501, T-502): the running sprint's burndown and the
 * project's velocity, then the running and planned sprints and the
 * backlog. Tasks move between them by dragging, or by ticking them and
 * picking where they go.
 */
export function ProjectBacklogTab({
    projectKey,
    plan,
    report,
    canEdit,
    canManage,
}: {
    projectKey: string;
    plan: SprintPlan;
    report: SprintReport | null;
    canEdit: boolean;
    canManage: boolean;
}) {
    const { t } = useTranslation();
    const [selected, setSelected] = useState<Set<number>>(new Set());
    const [over, setOver] = useState<Target | null>(null);
    const [editing, setEditing] = useState<Sprint | null>(null);
    const [creating, setCreating] = useState(false);
    const [starting, setStarting] = useState<SprintWithTasks | null>(null);
    const [completing, setCompleting] = useState<SprintWithTasks | null>(null);

    const running = plan.sprints.find((s) => s.status === 'active') ?? null;
    const planned = plan.sprints.filter((s) => s.status === 'planned');
    const suggestion = useMemo(() => {
        const last = plan.sprints.reduce<string | null>(
            (latest, s) => (latest && latest > s.ends_on ? latest : s.ends_on),
            null,
        );
        const next = last ? addDays(last, 1) : plan.today;

        return {
            name: t('sprints.defaultName', {
                number: plan.sprints.length + plan.completed_count + 1,
            }),
            starts_on: next < plan.today ? plan.today : next,
        };
    }, [plan, t]);

    const moveTo = (taskIds: number[], target: Target) => {
        if (taskIds.length === 0) {
            return;
        }

        router.post(
            move.url({ project: projectKey }),
            {
                task_ids: taskIds,
                sprint_id: target === BACKLOG ? null : target,
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => setSelected(new Set()),
            },
        );
    };

    const toggle = (id: number, on: boolean) => {
        const next = new Set(selected);

        if (on) {
            next.add(id);
        } else {
            next.delete(id);
        }

        setSelected(next);
    };

    const dropProps = (target: Target) =>
        canEdit
            ? {
                  onDragOver: (event: DragEvent) => {
                      if (event.dataTransfer.types.includes(DRAG_TYPE)) {
                          event.preventDefault();
                          setOver(target);
                      }
                  },
                  onDragLeave: () => setOver(null),
                  onDrop: (event: DragEvent) => {
                      event.preventDefault();
                      setOver(null);
                      const id = Number(event.dataTransfer.getData(DRAG_TYPE));
                      const from = event.dataTransfer.getData('text/plain');

                      if (id && from !== String(target)) {
                          moveTo([id], target);
                      }
                  },
              }
            : {};

    const list = (tasks: Task[], from: Target) => (
        <TaskLines
            tasks={tasks}
            from={from}
            canEdit={canEdit}
            selected={selected}
            onToggle={toggle}
        />
    );

    return (
        <div className="grid gap-5">
            <div className="flex flex-wrap items-center gap-3">
                <div className="me-auto">
                    <h2 className="text-lg font-semibold">
                        {t('sprints.title')}
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        {t('sprints.subtitle')}
                    </p>
                </div>
                {canManage && (
                    <Button onClick={() => setCreating(true)}>
                        <Plus className="size-4" />
                        {t('sprints.plan')}
                    </Button>
                )}
            </div>

            {report &&
                (report.burndown || report.velocity.sprints.length > 0) && (
                    <div className="grid gap-4 lg:grid-cols-2">
                        <ChartCard
                            title={
                                report.burndown
                                    ? t('sprints.burndown.title', {
                                          name: report.burndown.sprint.name,
                                      })
                                    : t('sprints.burndown.titleEmpty')
                            }
                            note={
                                report.burndown &&
                                report.burndown.scope_change !== 0
                                    ? t(
                                          report.burndown.scope_change > 0
                                              ? 'sprints.burndown.scopeAdded'
                                              : 'sprints.burndown.scopeRemoved',
                                          {
                                              count: Math.abs(
                                                  report.burndown.scope_change,
                                              ),
                                              unit: t(
                                                  `sprints.units.${report.burndown.unit}`,
                                              ),
                                          },
                                      )
                                    : undefined
                            }
                        >
                            {report.burndown ? (
                                <BurndownChart data={report.burndown} />
                            ) : (
                                <Empty>{t('sprints.burndown.empty')}</Empty>
                            )}
                        </ChartCard>
                        <ChartCard title={t('sprints.velocity.title')}>
                            {report.velocity.sprints.length > 0 ? (
                                <VelocityChart data={report.velocity} />
                            ) : (
                                <Empty>{t('sprints.velocity.empty')}</Empty>
                            )}
                        </ChartCard>
                    </div>
                )}

            {plan.sprints.length === 0 && (
                <div className="rounded-2xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                    {canManage ? t('sprints.emptyManage') : t('sprints.empty')}
                </div>
            )}

            {plan.sprints.map((sprint) => (
                <Section
                    key={sprint.id}
                    highlight={over === sprint.id}
                    drop={dropProps(sprint.id)}
                    header={
                        <SprintHeader
                            sprint={sprint}
                            canManage={canManage}
                            canStart={running === null}
                            onStart={() => setStarting(sprint)}
                            onComplete={() => setCompleting(sprint)}
                            onEdit={() => setEditing(sprint)}
                            onDelete={() =>
                                deleteSprint(
                                    projectKey,
                                    sprint,
                                    t('sprints.confirmDelete', {
                                        name: sprint.name,
                                    }),
                                )
                            }
                        />
                    }
                >
                    {sprint.tasks.length > 0 ? (
                        list(sprint.tasks, sprint.id)
                    ) : (
                        <Empty>
                            {canEdit
                                ? t('sprints.emptySprint')
                                : t('sprints.noTasks')}
                        </Empty>
                    )}
                </Section>
            ))}

            <Section
                highlight={over === BACKLOG}
                drop={dropProps(BACKLOG)}
                header={
                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <h3 className="font-semibold">
                            {t('sprints.backlog')}
                        </h3>
                        <Totals tasks={plan.backlog} />
                    </div>
                }
            >
                {plan.backlog.length > 0 ? (
                    list(plan.backlog, BACKLOG)
                ) : (
                    <Empty>{t('sprints.emptyBacklog')}</Empty>
                )}
            </Section>

            {canEdit && selected.size > 0 && (
                <div className="sticky bottom-4 z-10 mx-auto flex flex-wrap items-center gap-3 rounded-xl border bg-popover px-4 py-2 text-sm shadow-lg">
                    <span className="font-medium">
                        {t('sprints.selected', { count: selected.size })}
                    </span>
                    <NativeSelect
                        value=""
                        aria-label={t('sprints.moveTo')}
                        className="w-auto"
                        onChange={(e) =>
                            e.target.value &&
                            moveTo(
                                [...selected],
                                e.target.value === BACKLOG
                                    ? BACKLOG
                                    : Number(e.target.value),
                            )
                        }
                    >
                        <option value="">{t('sprints.moveTo')}</option>
                        {plan.sprints.map((s) => (
                            <option key={s.id} value={s.id}>
                                {s.name}
                            </option>
                        ))}
                        <option value={BACKLOG}>{t('sprints.backlog')}</option>
                    </NativeSelect>
                    <Button
                        variant="ghost"
                        size="sm"
                        onClick={() => setSelected(new Set())}
                    >
                        {t('sprints.clearSelection')}
                    </Button>
                </div>
            )}

            <SprintDialog
                open={creating || editing !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setCreating(false);
                        setEditing(null);
                    }
                }}
                projectKey={projectKey}
                sprint={editing}
                suggestion={suggestion}
            />
            <StartSprintDialog
                sprint={starting}
                projectKey={projectKey}
                today={plan.today}
                onOpenChange={(open) => !open && setStarting(null)}
            />
            <CompleteSprintDialog
                sprint={completing}
                projectKey={projectKey}
                planned={planned}
                onOpenChange={(open) => !open && setCompleting(null)}
            />
        </div>
    );
}

function ChartCard({
    title,
    note,
    children,
}: {
    title: string;
    note?: string;
    children: ReactNode;
}) {
    return (
        <section className="grid content-start gap-3 rounded-2xl border bg-card p-4">
            <div>
                <h3 className="font-semibold">{title}</h3>
                {note && (
                    <p className="text-xs text-muted-foreground">{note}</p>
                )}
            </div>
            {children}
        </section>
    );
}

function Empty({ children }: { children: ReactNode }) {
    return (
        <p className="px-3 py-4 text-center text-sm text-muted-foreground">
            {children}
        </p>
    );
}

function Section({
    header,
    highlight,
    drop,
    children,
}: {
    header: ReactNode;
    highlight: boolean;
    drop: Record<string, unknown>;
    children: ReactNode;
}) {
    return (
        <section
            className={cn(
                'overflow-hidden rounded-2xl border bg-card',
                highlight && 'ring-2 ring-primary',
            )}
            {...drop}
        >
            <div className="border-b bg-muted/40 px-4 py-3">{header}</div>
            {children}
        </section>
    );
}

function Totals({ tasks }: { tasks: Task[] }) {
    const { t } = useTranslation();
    const sum = points(tasks);
    const done = tasks.filter((task) => task.is_done).length;

    return (
        <span className="text-xs text-muted-foreground tabular-nums">
            {t('sprints.totals', {
                count: tasks.length,
                done,
                points: sum.total,
                donePoints: sum.done,
            })}
        </span>
    );
}

function SprintHeader({
    sprint,
    canManage,
    canStart,
    onStart,
    onComplete,
    onEdit,
    onDelete,
}: {
    sprint: SprintWithTasks;
    canManage: boolean;
    canStart: boolean;
    onStart: () => void;
    onComplete: () => void;
    onEdit: () => void;
    onDelete: () => void;
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const active = sprint.status === 'active';

    return (
        <div className="flex flex-wrap items-start gap-3">
            <div className="me-auto grid gap-1">
                <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <h3 className="font-semibold" dir="auto">
                        {sprint.name}
                    </h3>
                    <span
                        className={cn(
                            'rounded-full px-2 py-0.5 text-xs font-medium',
                            active
                                ? 'bg-primary/10 text-primary'
                                : 'bg-muted text-muted-foreground',
                        )}
                    >
                        {active ? t('sprints.running') : t('sprints.planned')}
                    </span>
                    <span className="flex items-center gap-1 text-xs text-muted-foreground">
                        <CalendarRange className="size-3.5" />
                        {t('sprints.dates', {
                            from: formatDay(
                                sprint.starts_on,
                                locale,
                                SHORT_DATE,
                            ),
                            to: formatDay(sprint.ends_on, locale, SHORT_DATE),
                        })}
                    </span>
                    {active && sprint.days_left !== null && (
                        <span
                            className={cn(
                                'text-xs',
                                sprint.is_overdue
                                    ? 'font-medium text-red-600 dark:text-red-400'
                                    : 'text-muted-foreground',
                            )}
                        >
                            {sprint.is_overdue
                                ? t('sprints.overdue', {
                                      count: 1 - sprint.days_left,
                                  })
                                : t('sprints.daysLeft', {
                                      count: sprint.days_left,
                                  })}
                        </span>
                    )}
                    <Totals tasks={sprint.tasks} />
                </div>
                {sprint.goal && (
                    <p
                        className="flex items-center gap-1.5 text-sm text-muted-foreground"
                        dir="auto"
                    >
                        <Target className="size-3.5 shrink-0" />
                        {sprint.goal}
                    </p>
                )}
            </div>
            {canManage && (
                <div className="flex items-center gap-1">
                    {active ? (
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={onComplete}
                        >
                            <CheckCircle2 className="size-4" />
                            {t('sprints.complete')}
                        </Button>
                    ) : (
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={!canStart}
                            title={
                                canStart ? undefined : t('sprints.oneAtATime')
                            }
                            onClick={onStart}
                        >
                            <Play className="size-4" />
                            {t('sprints.start')}
                        </Button>
                    )}
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button
                                size="icon"
                                variant="ghost"
                                aria-label={t('sprints.more', {
                                    name: sprint.name,
                                })}
                            >
                                <MoreHorizontal className="size-4" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem onSelect={onEdit}>
                                <Pencil className="size-4" />
                                {t('sprints.edit')}
                            </DropdownMenuItem>
                            {!active && (
                                <DropdownMenuItem
                                    onSelect={onDelete}
                                    className="text-destructive"
                                >
                                    <Trash2 className="size-4" />
                                    {t('sprints.delete')}
                                </DropdownMenuItem>
                            )}
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            )}
        </div>
    );
}

function TaskLines({
    tasks,
    from,
    canEdit,
    selected,
    onToggle,
}: {
    tasks: Task[];
    from: Target;
    canEdit: boolean;
    selected: Set<number>;
    onToggle: (id: number, on: boolean) => void;
}) {
    const { t } = useTranslation();
    const drawer = useTaskDrawer();

    return (
        <ul>
            {tasks.map((task) => {
                const movable = canEdit && !task.is_done;

                return (
                    <li
                        key={task.id}
                        draggable={movable}
                        onDragStart={(event) => {
                            event.dataTransfer.setData(
                                DRAG_TYPE,
                                String(task.id),
                            );
                            event.dataTransfer.setData(
                                'text/plain',
                                String(from),
                            );
                            event.dataTransfer.effectAllowed = 'move';
                        }}
                        className={cn(
                            'flex items-center gap-2 border-b px-3 py-2 last:border-0 hover:bg-muted/40',
                            movable && 'cursor-grab',
                        )}
                    >
                        {canEdit && (
                            <Checkbox
                                checked={selected.has(task.id)}
                                disabled={task.is_done}
                                aria-label={t('sprints.select', {
                                    ref: task.ref,
                                })}
                                onCheckedChange={(on) =>
                                    onToggle(task.id, on === true)
                                }
                            />
                        )}
                        <button
                            type="button"
                            onClick={() => drawer.open(task.ref)}
                            className="flex min-w-0 flex-1 items-center gap-2 text-start"
                        >
                            <TypeIcon type={task.type} />
                            <span className="shrink-0 text-xs text-muted-foreground tabular-nums">
                                {task.ref}
                            </span>
                            <span
                                className={cn(
                                    'truncate text-sm',
                                    task.is_done &&
                                        'text-muted-foreground line-through',
                                )}
                                dir="auto"
                            >
                                {task.title}
                            </span>
                        </button>
                        <span className="hidden sm:inline">
                            <StatusBadge status={task.status} />
                        </span>
                        <span className="hidden md:inline">
                            <AvatarStack people={task.assignees ?? []} />
                        </span>
                        <span
                            className="w-8 shrink-0 rounded-full bg-muted px-1.5 py-0.5 text-center text-xs tabular-nums"
                            title={t('tasks.fields.storyPoints')}
                        >
                            {task.story_points ?? '–'}
                        </span>
                    </li>
                );
            })}
        </ul>
    );
}
