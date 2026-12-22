import { CalendarClock, CheckCircle2, Circle, Flag } from 'lucide-react';
import type { CSSProperties, PointerEvent, ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { PersonAvatar } from '@/components/projects/bits';
import { COLORS } from '@/lib/colors';
import { cn } from '@/lib/utils';
import type { CalendarMeeting, CalendarMilestone, CalendarTask } from '@/types';

export type ScheduleEntry =
    | { kind: 'task'; key: string; item: CalendarTask }
    | { kind: 'meeting'; key: string; item: CalendarMeeting }
    | { kind: 'milestone'; key: string; item: CalendarMilestone };

/** Whether the reader may move the entry. */
export function movable(entry: ScheduleEntry): boolean {
    return entry.item.can_edit;
}

/**
 * One meeting, task or milestone as a coloured chip, in its project's
 * colour. Shared by the Calendar and the Timeline (T-302, T-303).
 */
export function ScheduleItem({
    entry,
    time,
    showProject = false,
    detail = 'full',
    people = 0,
    className,
    style,
    onClick,
    onPointerDown,
    draggable,
    onDragStart,
    children,
}: {
    entry: ScheduleEntry;
    /** A meeting's time, already written for people. */
    time?: string;
    showProject?: boolean;
    /**
     * How much the chip says, for the room it has: everything; the time
     * and title; or the title alone (the day's hour axis gives the time).
     * The rest is in its tooltip.
     */
    detail?: 'full' | 'short' | 'title';
    /** How many of a task's assignees to show, as avatars. */
    people?: number;
    className?: string;
    style?: CSSProperties;
    onClick: () => void;
    onPointerDown?: (event: PointerEvent<HTMLButtonElement>) => void;
    draggable?: boolean;
    onDragStart?: (event: React.DragEvent<HTMLButtonElement>) => void;
    children?: ReactNode;
}) {
    const { t } = useTranslation();
    const project = entry.item.project;
    const color = project ? COLORS[project.color] : COLORS.indigo;
    const done = entry.kind !== 'meeting' && entry.item.is_done;
    const overdue = entry.kind !== 'meeting' && entry.item.is_overdue;

    const label =
        entry.kind === 'task'
            ? entry.item.title
            : entry.kind === 'meeting'
              ? entry.item.title
              : entry.item.name;
    const Icon =
        entry.kind === 'meeting'
            ? CalendarClock
            : entry.kind === 'milestone'
              ? Flag
              : done
                ? CheckCircle2
                : Circle;
    const kindLabel =
        entry.kind === 'task'
            ? entry.item.ref
            : entry.kind === 'meeting'
              ? t('calendar.kinds.meeting')
              : t('calendar.milestone');

    return (
        <button
            type="button"
            title={[kindLabel, label, time].filter(Boolean).join(' · ')}
            className={cn(
                'flex min-w-0 items-center gap-1.5 overflow-hidden rounded-md px-1.5 text-start text-xs whitespace-nowrap',
                entry.kind === 'milestone'
                    ? 'border border-dashed border-current bg-amber-500/15 text-amber-800 dark:text-amber-300'
                    : color.soft,
                entry.kind === 'meeting' && 'border border-current/20',
                done && 'opacity-60',
                overdue && 'ring-1 ring-red-500',
                movable(entry) && onPointerDown && 'cursor-grab touch-none',
                className,
            )}
            style={style}
            onClick={onClick}
            onPointerDown={onPointerDown}
            draggable={draggable}
            onDragStart={onDragStart}
        >
            <Icon className="size-3.5 shrink-0" aria-hidden="true" />
            {time && detail !== 'title' && (
                <span className="shrink-0 tabular-nums">{time}</span>
            )}
            {entry.kind === 'task' && detail === 'full' && (
                <span className="shrink-0 font-medium tabular-nums">
                    {entry.item.ref}
                </span>
            )}
            {showProject &&
                detail === 'full' &&
                entry.kind !== 'task' &&
                project && (
                    <span className="shrink-0 font-medium">{project.key}</span>
                )}
            <span
                className={cn('min-w-0 truncate', done && 'line-through')}
                dir="auto"
            >
                {label}
            </span>
            {people > 0 &&
                entry.kind === 'task' &&
                entry.item.assignees.length > 0 && (
                    <span className="ms-auto flex shrink-0 items-center -space-x-1.5 ps-1 rtl:space-x-reverse">
                        {entry.item.assignees.slice(0, people).map((person) => (
                            <PersonAvatar
                                key={person.id}
                                person={person}
                                className="size-5 ring-1"
                            />
                        ))}
                    </span>
                )}
            {children}
        </button>
    );
}
