import {
    closestCenter,
    DndContext,
    KeyboardSensor,
    PointerSensor,
    useSensor,
    useSensors,
} from '@dnd-kit/core';
import type { DragEndEvent } from '@dnd-kit/core';
import {
    arrayMove,
    SortableContext,
    sortableKeyboardCoordinates,
    useSortable,
    verticalListSortingStrategy,
} from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { Link, router } from '@inertiajs/react';
import { ChevronDown, GripVertical, Plus, Search } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { NativeSelect } from '@/components/native-select';
import {
    AvatarStack,
    BlockedBadge,
    RepeatMark,
    DueDate,
    LabelChip,
    PriorityBadge,
    ProgressBar,
    ProjectIcon,
    StatusBadge,
    TypeIcon,
} from '@/components/projects/bits';
import { NewTaskDialog } from '@/components/projects/new-task-dialog';
import { TaskFieldChips } from '@/components/projects/task-fields';
import { TimerButton } from '@/components/time/timer-button';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { useTaskDrawer } from '@/hooks/use-task-drawer';
import { colorOf } from '@/lib/colors';
import { cn } from '@/lib/utils';
import { show as showProject } from '@/routes/projects';
import { complete, reorder } from '@/routes/tasks';
import type { Project, Task, TaskField, TaskPriority } from '@/types';
import { TASK_FILTERS, TASK_SORTS } from '@/lib/task-options';

type Filter = (typeof TASK_FILTERS)[number];
type Sort = 'manual' | 'due' | 'priority' | 'title';

const PRIORITY_RANK: Record<TaskPriority, number> = {
    urgent: 0,
    high: 1,
    medium: 2,
    low: 3,
};

function matches(task: Task, filter: Filter, query: string): boolean {
    if (filter === 'open' && task.is_done) {
        return false;
    }

    if (filter === 'done' && !task.is_done) {
        return false;
    }

    if (filter === 'overdue' && !task.is_overdue) {
        return false;
    }

    const category = task.status?.category;

    if (
        filter === 'ongoing' &&
        category !== 'todo' &&
        category !== 'in_progress'
    ) {
        return false;
    }

    if (filter === 'review' && category !== 'review') {
        return false;
    }

    return (
        query === '' ||
        task.title.toLowerCase().includes(query) ||
        task.ref.toLowerCase().includes(query)
    );
}

function sortTasks(tasks: Task[], sort: Sort): Task[] {
    const sorted = [...tasks];

    if (sort === 'due') {
        sorted.sort((a, b) =>
            (a.due_on ?? '9999').localeCompare(b.due_on ?? '9999'),
        );
    } else if (sort === 'priority') {
        sorted.sort(
            (a, b) => PRIORITY_RANK[a.priority] - PRIORITY_RANK[b.priority],
        );
    } else if (sort === 'title') {
        sorted.sort((a, b) => a.title.localeCompare(b.title));
    }

    return sorted;
}

/**
 * One task as a table row: drag handle, done checkbox, title, due date,
 * assignees, status and priority. Clicking the title opens the drawer.
 */
export function TaskRow({
    task,
    canEdit,
    sortable = false,
    showProject: withProject = false,
    showTimer = false,
    fields = [],
}: {
    task: Task;
    canEdit: boolean;
    sortable?: boolean;
    showProject?: boolean;
    showTimer?: boolean;
    /** The project's own fields, for the ones kept on the list. */
    fields?: TaskField[];
}) {
    const { t } = useTranslation();
    const drawer = useTaskDrawer();
    const {
        attributes,
        listeners,
        setNodeRef,
        transform,
        transition,
        isDragging,
    } = useSortable({ id: task.id, disabled: !sortable });

    return (
        <tr
            ref={setNodeRef}
            style={{
                transform: CSS.Translate.toString(transform),
                transition,
            }}
            className={cn(
                'border-b bg-background last:border-0 hover:bg-muted/40',
                isDragging && 'relative z-10 shadow-md',
            )}
        >
            <td className="w-14 py-2 ps-3">
                <div className="flex items-center gap-1">
                    {sortable ? (
                        <button
                            type="button"
                            className="cursor-grab touch-none text-muted-foreground hover:text-foreground"
                            aria-label={t('tasks.dragToReorder')}
                            {...attributes}
                            {...listeners}
                        >
                            <GripVertical className="size-4" />
                        </button>
                    ) : (
                        <span className="w-4" />
                    )}
                    <Checkbox
                        checked={task.is_done}
                        disabled={!canEdit}
                        aria-label={t('tasks.markDone', { ref: task.ref })}
                        onCheckedChange={(checked) =>
                            router.post(
                                complete.url({ task: task.id }),
                                { done: checked === true },
                                { preserveScroll: true, preserveState: true },
                            )
                        }
                    />
                </div>
            </td>
            <td className="max-w-0 py-2 pe-3">
                <button
                    type="button"
                    onClick={() => drawer.open(task.ref)}
                    className="flex w-full min-w-0 items-center gap-2 text-start"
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
                    >
                        {task.title}
                    </span>
                    {withProject && task.project && (
                        <span className="hidden shrink-0 text-xs text-muted-foreground md:inline">
                            {task.project.name}
                        </span>
                    )}
                    {task.repeat && <RepeatMark />}
                    {task.is_blocked && <BlockedBadge />}
                    {(task.subtasks_count ?? 0) > 0 && (
                        <span className="shrink-0 text-xs text-muted-foreground tabular-nums">
                            {task.subtasks_done_count}/{task.subtasks_count}
                        </span>
                    )}
                    <span className="hidden gap-1 lg:flex">
                        {(task.labels ?? []).map((label) => (
                            <LabelChip key={label.id} label={label} />
                        ))}
                        <TaskFieldChips task={task} fields={fields} />
                    </span>
                </button>
            </td>
            {showTimer && (
                <td className="w-9 py-2 pe-2">
                    {!task.is_done && <TimerButton taskId={task.id} compact />}
                </td>
            )}
            <td className="hidden py-2 pe-3 sm:table-cell">
                <DueDate date={task.due_on} overdue={task.is_overdue} />
            </td>
            <td className="hidden py-2 pe-3 md:table-cell">
                <AvatarStack people={task.assignees ?? []} />
            </td>
            <td className="py-2 pe-3">
                <StatusBadge status={task.status} />
            </td>
            <td className="hidden py-2 pe-3 lg:table-cell">
                <PriorityBadge priority={task.priority} />
            </td>
        </tr>
    );
}

/**
 * Rows that can be reordered by dragging. The new order is saved for the
 * project and shown at once.
 */
export function SortableTaskRows({
    projectKey,
    tasks,
    canEdit,
    sortable,
    fields,
}: {
    projectKey: string;
    tasks: Task[];
    canEdit: boolean;
    sortable: boolean;
    fields?: TaskField[];
}) {
    const [order, setOrder] = useState(tasks);
    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 4 } }),
        useSensor(KeyboardSensor, {
            coordinateGetter: sortableKeyboardCoordinates,
        }),
    );

    useEffect(() => setOrder(tasks), [tasks]);

    const onDragEnd = ({ active, over }: DragEndEvent) => {
        if (!over || active.id === over.id) {
            return;
        }

        const from = order.findIndex((t) => t.id === active.id);
        const to = order.findIndex((t) => t.id === over.id);
        const next = arrayMove(order, from, to);

        setOrder(next);
        router.post(
            reorder.url({ project: projectKey }),
            { ids: next.map((t) => t.id) },
            { preserveScroll: true, preserveState: true },
        );
    };

    const rows = order.map((task) => (
        <TaskRow
            key={task.id}
            task={task}
            canEdit={canEdit}
            sortable={sortable && canEdit}
            fields={fields}
        />
    ));

    if (!sortable || !canEdit) {
        return <>{rows}</>;
    }

    return (
        <DndContext
            sensors={sensors}
            collisionDetection={closestCenter}
            onDragEnd={onDragEnd}
        >
            <SortableContext
                items={order.map((t) => t.id)}
                strategy={verticalListSortingStrategy}
            >
                {rows}
            </SortableContext>
        </DndContext>
    );
}

export function TaskTableHead({
    first,
    timer = false,
}: {
    first: ReactNode;
    timer?: boolean;
}) {
    const { t } = useTranslation();

    return (
        <thead>
            <tr className="border-b text-start text-xs text-muted-foreground">
                <th className="w-14 py-2 ps-3 text-start font-medium">
                    <span className="sr-only">{t('tasks.done')}</span>
                </th>
                <th className="py-2 pe-3 text-start font-medium">{first}</th>
                {timer && (
                    <th className="w-9 py-2 pe-2">
                        <span className="sr-only">{t('time.timer')}</span>
                    </th>
                )}
                <th className="hidden py-2 pe-3 text-start font-medium sm:table-cell">
                    {t('projects.columns.due')}
                </th>
                <th className="hidden py-2 pe-3 text-start font-medium md:table-cell">
                    {t('projects.columns.assigned')}
                </th>
                <th className="py-2 pe-3 text-start font-medium">
                    {t('projects.columns.status')}
                </th>
                <th className="hidden py-2 pe-3 text-start font-medium lg:table-cell">
                    {t('projects.columns.progress')}
                </th>
            </tr>
        </thead>
    );
}

/**
 * The project list (T-112): each project as a row that opens to show its
 * tasks, with search, a filter, sorting and a New task button.
 */
export function ProjectList({
    projects,
    tasks,
    canCreateTask = true,
    emptyAction,
}: {
    projects: Project[];
    tasks: Task[];
    canCreateTask?: boolean;
    emptyAction?: ReactNode;
}) {
    const { t } = useTranslation();
    const [query, setQuery] = useState('');
    // The dashboard's Overall tasks card links here with ?filter=review.
    const [filter, setFilter] = useState<Filter>(() => {
        const asked =
            typeof window === 'undefined'
                ? null
                : new URLSearchParams(window.location.search).get('filter');

        return (TASK_FILTERS as readonly string[]).includes(asked ?? '')
            ? (asked as Filter)
            : 'all';
    });
    const [sort, setSort] = useState<Sort>('manual');
    const [collapsed, setCollapsed] = useState<Record<number, boolean>>({});
    const [newTaskOpen, setNewTaskOpen] = useState(false);
    const q = query.trim().toLowerCase();

    const byProject = useMemo(() => {
        const map = new Map<number, Task[]>();

        for (const task of tasks) {
            map.set(task.project_id, [
                ...(map.get(task.project_id) ?? []),
                task,
            ]);
        }

        return map;
    }, [tasks]);

    const manual = sort === 'manual' && filter === 'all' && q === '';

    const rows = projects
        .map((project) => {
            const projectMatches =
                q !== '' &&
                (project.name.toLowerCase().includes(q) ||
                    project.key.toLowerCase().includes(q));
            const own = byProject.get(project.id) ?? [];
            const shown = sortTasks(
                own.filter((task) =>
                    matches(task, filter, projectMatches ? '' : q),
                ),
                sort,
            );

            return {
                project,
                shown,
                visible:
                    projectMatches ||
                    shown.length > 0 ||
                    (q === '' && filter === 'all'),
            };
        })
        .filter((row) => row.visible);

    if (projects.length === 0) {
        return (
            <div className="flex flex-col items-center gap-3 rounded-2xl border border-dashed p-10 text-center">
                <p className="text-sm text-muted-foreground">
                    {t('projects.empty')}
                </p>
                {emptyAction}
            </div>
        );
    }

    return (
        <section className="rounded-2xl border bg-card">
            <div className="flex flex-wrap items-center gap-2 border-b p-3">
                <h2 className="me-auto px-1 text-base font-semibold">
                    {t('projects.listTitle')}
                </h2>
                <div className="relative">
                    <Search className="pointer-events-none absolute start-2.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                        placeholder={t('projects.search')}
                        aria-label={t('projects.search')}
                        className="h-9 w-48 ps-8"
                    />
                </div>
                <NativeSelect
                    value={filter}
                    onChange={(e) => setFilter(e.target.value as Filter)}
                    aria-label={t('projects.filter')}
                    className="w-auto"
                >
                    {TASK_FILTERS.map((f) => (
                        <option key={f} value={f}>
                            {t(`projects.filters.${f}`)}
                        </option>
                    ))}
                </NativeSelect>
                <NativeSelect
                    value={sort}
                    onChange={(e) => setSort(e.target.value as Sort)}
                    aria-label={t('projects.sort')}
                    className="w-auto"
                >
                    {TASK_SORTS.map((s) => (
                        <option key={s} value={s}>
                            {t(`projects.sorts.${s}`)}
                        </option>
                    ))}
                </NativeSelect>
                {canCreateTask && (
                    <Button size="sm" onClick={() => setNewTaskOpen(true)}>
                        <Plus className="size-4" />
                        {t('tasks.new')}
                    </Button>
                )}
            </div>

            <div className="overflow-x-auto">
                <table className="w-full table-fixed text-sm">
                    <colgroup>
                        <col className="w-14" />
                        <col />
                        <col className="hidden w-24 sm:table-column" />
                        <col className="hidden w-28 md:table-column" />
                        <col className="w-36" />
                        <col className="hidden w-40 lg:table-column" />
                    </colgroup>
                    <TaskTableHead first={t('projects.columns.name')} />
                    {rows.map(({ project, shown }) => {
                        const open = !collapsed[project.id];

                        return (
                            <tbody key={project.id} className="border-b">
                                <tr className="bg-muted/30">
                                    <td className="py-2 ps-3">
                                        <button
                                            type="button"
                                            aria-expanded={open}
                                            aria-label={t(
                                                open
                                                    ? 'projects.collapse'
                                                    : 'projects.expand',
                                                { name: project.name },
                                            )}
                                            onClick={() =>
                                                setCollapsed((c) => ({
                                                    ...c,
                                                    [project.id]: open,
                                                }))
                                            }
                                            className="flex size-6 items-center justify-center rounded hover:bg-muted"
                                        >
                                            <ChevronDown
                                                className={cn(
                                                    'size-4 transition-transform',
                                                    !open &&
                                                        '-rotate-90 rtl:rotate-90',
                                                )}
                                            />
                                        </button>
                                    </td>
                                    <td className="max-w-0 py-2 pe-3">
                                        <Link
                                            href={showProject({
                                                project: project.key,
                                            })}
                                            className="flex min-w-0 items-center gap-2 font-medium hover:underline"
                                        >
                                            <ProjectIcon
                                                icon={project.icon}
                                                color={project.color}
                                            />
                                            <span className="truncate">
                                                {project.name}
                                            </span>
                                            <span className="shrink-0 text-xs font-normal text-muted-foreground">
                                                {t('projects.taskCount', {
                                                    count:
                                                        project.open_tasks_count ??
                                                        0,
                                                })}
                                            </span>
                                        </Link>
                                    </td>
                                    <td className="hidden py-2 pe-3 sm:table-cell">
                                        <DueDate date={project.due_on} />
                                    </td>
                                    <td className="hidden py-2 pe-3 md:table-cell">
                                        <div className="flex flex-wrap gap-1">
                                            {(project.teams ?? []).map(
                                                (team) => (
                                                    <span
                                                        key={team.id}
                                                        className={cn(
                                                            'rounded px-1.5 py-0.5 text-[11px] font-medium',
                                                            colorOf(team.color)
                                                                .soft,
                                                        )}
                                                    >
                                                        {team.name}
                                                    </span>
                                                ),
                                            )}
                                        </div>
                                    </td>
                                    <td className="py-2 pe-3">
                                        <span className="text-xs text-muted-foreground">
                                            {t(
                                                `projects.statuses.${project.status}`,
                                            )}
                                        </span>
                                    </td>
                                    <td className="hidden py-2 pe-3 lg:table-cell">
                                        <ProgressBar
                                            value={project.progress}
                                            color={project.color}
                                        />
                                    </td>
                                </tr>
                                {open && (
                                    <SortableTaskRows
                                        projectKey={project.key}
                                        tasks={shown}
                                        canEdit={!project.archived}
                                        sortable={manual}
                                    />
                                )}
                                {open && shown.length === 0 && (
                                    <tr>
                                        <td />
                                        <td
                                            colSpan={5}
                                            className="py-3 text-xs text-muted-foreground"
                                        >
                                            {t('projects.noTasks')}
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        );
                    })}
                </table>
                {rows.length === 0 && (
                    <p className="p-6 text-center text-sm text-muted-foreground">
                        {t('projects.noMatches')}
                    </p>
                )}
            </div>

            <NewTaskDialog
                open={newTaskOpen}
                onOpenChange={setNewTaskOpen}
                projects={projects.filter((p) => !p.archived)}
            />
        </section>
    );
}
