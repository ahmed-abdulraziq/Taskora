import {
    closestCorners,
    DndContext,
    DragOverlay,
    KeyboardSensor,
    PointerSensor,
    useDroppable,
    useSensor,
    useSensors,
} from '@dnd-kit/core';
import type {
    DragEndEvent,
    DragOverEvent,
    DragStartEvent,
} from '@dnd-kit/core';
import {
    SortableContext,
    sortableKeyboardCoordinates,
    useSortable,
    verticalListSortingStrategy,
} from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    AvatarStack,
    BlockedBadge,
    RepeatMark,
    ColorDot,
    DueDate,
    LabelChip,
    PriorityBadge,
    TypeIcon,
} from '@/components/projects/bits';
import { Button } from '@/components/ui/button';
import { useTaskDrawer } from '@/hooks/use-task-drawer';
import { cn } from '@/lib/utils';
import { move } from '@/routes/tasks';
import type { Task, TaskStatus } from '@/types';

type Columns = Record<number, Task[]>;

function group(statuses: TaskStatus[], tasks: Task[]): Columns {
    const columns: Columns = {};

    for (const status of statuses) {
        columns[status.id] = [];
    }

    for (const task of tasks) {
        columns[task.status_id]?.push(task);
    }

    return columns;
}

function TaskCard({
    task,
    overlay = false,
}: {
    task: Task;
    overlay?: boolean;
}) {
    const { t } = useTranslation();
    const drawer = useTaskDrawer();

    return (
        <div
            className={cn(
                'grid gap-2 rounded-xl border bg-card p-3 text-sm shadow-xs',
                overlay && 'rotate-1 shadow-lg',
            )}
        >
            <div className="flex items-center gap-2 text-xs text-muted-foreground">
                <TypeIcon type={task.type} />
                <span className="tabular-nums">{task.ref}</span>
                {task.repeat && <RepeatMark />}
                {task.is_blocked && <BlockedBadge />}
                <span className="ms-auto">
                    <PriorityBadge priority={task.priority} />
                </span>
            </div>
            <button
                type="button"
                onClick={() => drawer.open(task.ref)}
                className={cn(
                    'text-start font-medium hover:underline',
                    task.is_done && 'text-muted-foreground line-through',
                )}
            >
                {task.title}
            </button>
            {(task.labels ?? []).length > 0 && (
                <div className="flex flex-wrap gap-1">
                    {task.labels!.map((label) => (
                        <LabelChip key={label.id} label={label} />
                    ))}
                </div>
            )}
            <div className="flex items-center gap-2">
                <DueDate date={task.due_on} overdue={task.is_overdue} />
                {(task.subtasks_count ?? 0) > 0 && (
                    <span
                        className="text-xs text-muted-foreground tabular-nums"
                        title={t('tasks.subtasks')}
                    >
                        {task.subtasks_done_count}/{task.subtasks_count}
                    </span>
                )}
                <span className="ms-auto">
                    <AvatarStack people={task.assignees ?? []} />
                </span>
            </div>
        </div>
    );
}

function SortableCard({ task, disabled }: { task: Task; disabled: boolean }) {
    const {
        attributes,
        listeners,
        setNodeRef,
        transform,
        transition,
        isDragging,
    } = useSortable({ id: task.id, disabled });

    return (
        <div
            ref={setNodeRef}
            style={{ transform: CSS.Translate.toString(transform), transition }}
            className={cn(
                !disabled && 'cursor-grab touch-none',
                isDragging && 'opacity-40',
            )}
            {...attributes}
            {...listeners}
        >
            <TaskCard task={task} />
        </div>
    );
}

function Column({
    status,
    tasks,
    disabled,
    onAdd,
}: {
    status: TaskStatus;
    tasks: Task[];
    disabled: boolean;
    onAdd?: (statusId: number) => void;
}) {
    const { t } = useTranslation();
    const { setNodeRef, isOver } = useDroppable({ id: `status-${status.id}` });

    return (
        <section
            aria-label={status.name}
            className="flex w-72 shrink-0 flex-col rounded-2xl bg-muted/40"
        >
            <header className="flex items-center gap-2 px-3 py-2.5 text-sm font-medium">
                <ColorDot color={status.color} />
                {status.name}
                <span className="text-xs text-muted-foreground tabular-nums">
                    {tasks.length}
                </span>
                {onAdd && (
                    <Button
                        variant="ghost"
                        size="icon"
                        className="ms-auto size-7"
                        onClick={() => onAdd(status.id)}
                    >
                        <Plus className="size-4" />
                        <span className="sr-only">
                            {t('tasks.addTo', { status: status.name })}
                        </span>
                    </Button>
                )}
            </header>
            <SortableContext
                items={tasks.map((task) => task.id)}
                strategy={verticalListSortingStrategy}
            >
                <div
                    ref={setNodeRef}
                    className={cn(
                        'flex min-h-24 flex-1 flex-col gap-2 rounded-b-2xl p-2',
                        isOver && 'bg-accent/50',
                    )}
                >
                    {tasks.map((task) => (
                        <SortableCard
                            key={task.id}
                            task={task}
                            disabled={disabled}
                        />
                    ))}
                </div>
            </SortableContext>
        </section>
    );
}

/**
 * The Kanban board (T-113): one column per status. Dragging a card to
 * another column changes its status; its place in the column is saved.
 * Columns follow the reading direction, so in Arabic they start on the
 * right.
 */
export function TaskBoard({
    statuses,
    tasks,
    canEdit,
    filtered,
    sprintId = null,
    onAdd,
}: {
    statuses: TaskStatus[];
    tasks: Task[];
    canEdit: boolean;
    filtered: boolean;
    /** The sprint the board shows, when it shows one (T-501). */
    sprintId?: number | null;
    onAdd?: (statusId: number) => void;
}) {
    const [columns, setColumns] = useState<Columns>(() =>
        group(statuses, tasks),
    );
    const [active, setActive] = useState<Task | null>(null);
    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 5 } }),
        useSensor(KeyboardSensor, {
            coordinateGetter: sortableKeyboardCoordinates,
        }),
    );

    useEffect(() => setColumns(group(statuses, tasks)), [statuses, tasks]);

    // While a filter hides cards, positions in a column can't be worked
    // out, so dragging is off.
    const disabled = !canEdit || filtered;

    const columnOf = (id: string | number): number | null => {
        if (typeof id === 'string' && id.startsWith('status-')) {
            return Number(id.slice(7));
        }

        for (const [statusId, list] of Object.entries(columns)) {
            if (list.some((task) => task.id === id)) {
                return Number(statusId);
            }
        }

        return null;
    };

    const onDragStart = ({ active: a }: DragStartEvent) => {
        setActive(tasks.find((task) => task.id === a.id) ?? null);
    };

    // Moving across columns while dragging, so the card shows where it
    // will land.
    const onDragOver = ({ active: a, over }: DragOverEvent) => {
        if (!over) {
            return;
        }

        const from = columnOf(a.id);
        const to = columnOf(over.id);

        if (from === null || to === null || from === to) {
            return;
        }

        setColumns((current) => {
            const task = current[from].find((t) => t.id === a.id);

            if (!task) {
                return current;
            }

            const target = current[to];
            const overIndex = target.findIndex((t) => t.id === over.id);
            const index = overIndex < 0 ? target.length : overIndex;

            return {
                ...current,
                [from]: current[from].filter((t) => t.id !== a.id),
                [to]: [
                    ...target.slice(0, index),
                    { ...task, status_id: to },
                    ...target.slice(index),
                ],
            };
        });
    };

    const onDragEnd = ({ active: a, over }: DragEndEvent) => {
        setActive(null);

        if (!over) {
            setColumns(group(statuses, tasks));

            return;
        }

        const to = columnOf(a.id);

        if (to === null) {
            return;
        }

        const list = columns[to];
        const from = list.findIndex((t) => t.id === a.id);
        const overIndex = list.findIndex((t) => t.id === over.id);
        const index = overIndex < 0 ? from : overIndex;
        const reordered = [...list];
        reordered.splice(from, 1);
        reordered.splice(index, 0, list[from]);

        setColumns({ ...columns, [to]: reordered });

        const original = tasks.find((t) => t.id === a.id);

        if (
            original &&
            original.status_id === to &&
            tasks
                .filter((t) => t.status_id === to)
                .findIndex((t) => t.id === a.id) === index
        ) {
            return;
        }

        router.post(
            move.url({ task: Number(a.id) }),
            {
                status_id: to,
                index,
                ...(sprintId ? { sprint_id: sprintId } : {}),
            },
            { preserveScroll: true, preserveState: true },
        );
    };

    return (
        <DndContext
            sensors={sensors}
            collisionDetection={closestCorners}
            onDragStart={onDragStart}
            onDragOver={onDragOver}
            onDragEnd={onDragEnd}
            onDragCancel={() => {
                setActive(null);
                setColumns(group(statuses, tasks));
            }}
        >
            <div className="flex gap-3 overflow-x-auto pb-4">
                {statuses.map((status) => (
                    <Column
                        key={status.id}
                        status={status}
                        tasks={columns[status.id] ?? []}
                        disabled={disabled}
                        onAdd={canEdit ? onAdd : undefined}
                    />
                ))}
            </div>
            <DragOverlay>
                {active ? <TaskCard task={active} overlay /> : null}
            </DragOverlay>
        </DndContext>
    );
}
