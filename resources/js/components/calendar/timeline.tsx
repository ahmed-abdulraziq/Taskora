import { router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useMemo, useRef } from 'react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import {
    ScheduleItem,
    movable,
    type ScheduleEntry,
} from '@/components/calendar/schedule-item';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useDragMove } from '@/hooks/use-drag-move';
import { useLocale } from '@/hooks/use-locale';
import {
    addDays,
    daysBetween,
    daysFrom,
    formatDay,
    formatTime,
    isoWeekday,
    minutesOf,
    packLanes,
    taskDays,
} from '@/lib/calendar';
import { toLocalInput } from '@/lib/meetings';
import { moves } from '@/lib/schedule-moves';
import { cn } from '@/lib/utils';
import { show as showMeeting } from '@/routes/meetings';
import type { CalendarMilestone, TimelineData } from '@/types';

const LANE = 32;
const MODES = ['day', 'week'] as const;
const SHORT_DAY: Intl.DateTimeFormatOptions = {
    weekday: 'short',
    day: 'numeric',
};
const STEP_MINUTES = 15;

type Props = {
    data: TimelineData;
    title: string;
    subtitle?: string;
    /** Show which project each item belongs to (outside a project). */
    showProject?: boolean;
    onNavigate: (mode: TimelineData['mode'], date: string) => void;
    onOpenTask: (ref: string) => void;
    onOpenMilestone?: (milestone: CalendarMilestone) => void;
    /** Clicking free space on a day adds something on it. */
    onAdd?: (date: string) => void;
    actions?: ReactNode;
};

/**
 * The Timeline (T-302): a week of tasks, meetings and milestones laid out
 * in lanes so nothing covers anything else, or one day on the company's
 * working hours with the break shaded. In Arabic time runs from right to
 * left. People who may change an item drag it to move it: by days in the
 * week, by quarter hours in the day.
 */
export function Timeline({
    data,
    title,
    subtitle,
    showProject = false,
    onNavigate,
    onOpenTask,
    onOpenMilestone,
    onAdd,
    actions,
}: Props) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const step = data.mode === 'day' ? 1 : 7;
    const editable = [
        ...data.feed.tasks,
        ...data.feed.meetings,
        ...data.feed.milestones,
    ].some((item) => item.can_edit);

    const open = (entry: ScheduleEntry) => {
        if (entry.kind === 'task') {
            onOpenTask(entry.item.ref);
        } else if (entry.kind === 'meeting') {
            router.visit(showMeeting.url({ meeting: entry.item.id }));
        } else {
            onOpenMilestone?.(entry.item);
        }
    };

    const holiday = data.mode === 'day' ? data.holidays[data.date] : null;
    const range =
        data.mode === 'day'
            ? formatDay(data.date, locale, {
                  weekday: 'long',
                  day: 'numeric',
                  month: 'long',
              }) +
              (holiday ? ` · ${t('calendar.holiday', { name: holiday })}` : '')
            : `${formatDay(data.from, locale, { day: 'numeric', month: 'short' })} – ${formatDay(data.to, locale, { day: 'numeric', month: 'short', year: 'numeric' })}`;

    return (
        <section className="grid min-w-0 gap-3 rounded-2xl border bg-card p-4">
            <div className="flex flex-wrap items-center gap-2">
                <div className="me-auto min-w-48">
                    <h2 className="font-semibold">{title}</h2>
                    {subtitle && (
                        <p className="text-sm text-muted-foreground">
                            {subtitle}
                        </p>
                    )}
                </div>
                <div className="flex items-center gap-1">
                    <Button
                        variant="ghost"
                        size="icon"
                        className="size-8"
                        aria-label={t('calendar.previous')}
                        onClick={() =>
                            onNavigate(data.mode, addDays(data.date, -step))
                        }
                    >
                        <ChevronLeft className="size-4 rtl:rotate-180" />
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => onNavigate(data.mode, data.today)}
                    >
                        {t('calendar.today')}
                    </Button>
                    <Button
                        variant="ghost"
                        size="icon"
                        className="size-8"
                        aria-label={t('calendar.next')}
                        onClick={() =>
                            onNavigate(data.mode, addDays(data.date, step))
                        }
                    >
                        <ChevronRight className="size-4 rtl:rotate-180" />
                    </Button>
                </div>
                <Input
                    type="date"
                    className="h-8 w-auto"
                    aria-label={t('calendar.chooseDate')}
                    value={data.date}
                    onChange={(e) =>
                        e.target.value && onNavigate(data.mode, e.target.value)
                    }
                />
                <div
                    className="flex rounded-md border p-0.5 text-sm"
                    role="group"
                >
                    {MODES.map((mode) => (
                        <button
                            key={mode}
                            type="button"
                            aria-pressed={data.mode === mode}
                            className={cn(
                                'rounded px-2.5 py-1',
                                data.mode === mode
                                    ? 'bg-muted font-medium'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                            onClick={() => onNavigate(mode, data.date)}
                        >
                            {t(`calendar.${mode}`)}
                        </button>
                    ))}
                </div>
                {actions}
            </div>
            <p className="text-sm font-medium">{range}</p>

            <div className="overflow-x-auto">
                {data.mode === 'week' ? (
                    <WeekView
                        data={data}
                        showProject={showProject}
                        onOpen={open}
                        onAdd={onAdd}
                    />
                ) : (
                    <DayView
                        data={data}
                        showProject={showProject}
                        onOpen={open}
                        onAdd={onAdd}
                    />
                )}
            </div>

            {editable && (
                <p className="text-xs text-muted-foreground">
                    {t('calendar.timeline.dragHint')}
                </p>
            )}
        </section>
    );
}

type ViewProps = {
    data: TimelineData;
    showProject: boolean;
    onOpen: (entry: ScheduleEntry) => void;
    onAdd?: (date: string) => void;
};

type Placed = ScheduleEntry & { start: number; end: number; time?: string };

function WeekView({ data, showProject, onOpen, onAdd }: ViewProps) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const { drag, begin, wasDragged } = useDragMove();
    const track = useRef<HTMLDivElement>(null);
    const days = daysFrom(data.from, data.to);

    const placed = useMemo(() => {
        const index = (day: string) =>
            Math.min(days.length - 1, Math.max(0, daysBetween(data.from, day)));
        const list: Placed[] = [];

        for (const task of data.feed.tasks) {
            const span = taskDays(task);

            if (span) {
                list.push({
                    kind: 'task',
                    key: `t${task.id}`,
                    item: task,
                    start: index(span.first),
                    end: index(span.last) + 1,
                });
            }
        }

        for (const meeting of data.feed.meetings) {
            const local = toLocalInput(meeting.starts_at, data.timezone);
            const day = index(local.slice(0, 10));
            list.push({
                kind: 'meeting',
                key: `m${meeting.id}`,
                item: meeting,
                start: day,
                end: day + 1,
                time: formatTime(minutesOf(local.slice(11)), locale),
            });
        }

        for (const milestone of data.feed.milestones) {
            const day = index(milestone.due_on);
            list.push({
                kind: 'milestone',
                key: `s${milestone.id}`,
                item: milestone,
                start: day,
                end: day + 1,
            });
        }

        const { lanes, count } = packLanes(list);

        return { list, lanes, count };
    }, [data, days.length, locale]);

    const height = Math.max(placed.count, 2) * LANE + 8;

    const startDrag = (
        event: React.PointerEvent<HTMLButtonElement>,
        entry: Placed,
    ) => {
        if (!movable(entry) || !track.current) {
            return;
        }

        const stepPx =
            track.current.getBoundingClientRect().width / days.length;
        begin(event, entry.key, stepPx, (steps) => {
            if (entry.kind === 'task') {
                moves.task(entry.item, steps);
            } else if (entry.kind === 'milestone') {
                moves.milestone(entry.item, steps);
            } else {
                moves.meeting(entry.item, data.timezone, steps * 1440);
            }
        });
    };

    return (
        <div className="min-w-[640px]">
            <div className="grid grid-cols-7 border-b pb-1.5 text-xs">
                {days.map((day) => (
                    <div
                        key={day}
                        className={cn(
                            'truncate px-1.5',
                            day === data.today
                                ? 'font-semibold text-primary'
                                : 'text-muted-foreground',
                        )}
                        title={
                            data.holidays[day]
                                ? t('calendar.holiday', {
                                      name: data.holidays[day],
                                  })
                                : undefined
                        }
                    >
                        {formatDay(day, locale, SHORT_DAY)}
                        {data.holidays[day] && (
                            <span className="block truncate font-normal">
                                {data.holidays[day]}
                            </span>
                        )}
                    </div>
                ))}
            </div>
            <div ref={track} className="relative" style={{ height }}>
                <div className="absolute inset-0 grid grid-cols-7">
                    {days.map((day) => (
                        <button
                            key={day}
                            type="button"
                            tabIndex={-1}
                            aria-hidden="true"
                            className={cn(
                                'border-e last:border-e-0',
                                (!data.workWeek.includes(isoWeekday(day)) ||
                                    data.holidays[day]) &&
                                    'bg-muted',
                                day === data.today && 'bg-primary/5',
                                onAdd ? 'cursor-copy' : 'cursor-default',
                            )}
                            onClick={() => onAdd?.(day)}
                        />
                    ))}
                </div>
                {placed.list.map((entry, i) => (
                    <ScheduleItem
                        key={entry.key}
                        entry={entry}
                        time={entry.time}
                        showProject={showProject}
                        people={entry.end - entry.start > 1 ? 3 : 1}
                        className="absolute h-7"
                        style={{
                            insetInlineStart: `calc(${(entry.start / days.length) * 100}% + 2px)`,
                            width: `calc(${((entry.end - entry.start) / days.length) * 100}% - 4px)`,
                            top: placed.lanes[i] * LANE + 4,
                            transform:
                                drag?.key === entry.key
                                    ? `translateX(${drag.offset}px)`
                                    : undefined,
                            zIndex: drag?.key === entry.key ? 10 : undefined,
                        }}
                        onPointerDown={(e) => startDrag(e, entry)}
                        onClick={() => !wasDragged() && onOpen(entry)}
                    />
                ))}
            </div>
        </div>
    );
}

function DayView({ data, showProject, onOpen, onAdd }: ViewProps) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const { drag, begin, wasDragged } = useDragMove();
    const track = useRef<HTMLDivElement>(null);
    const hours = data.workHours;

    const { meetings, allDay, from, to } = useMemo(() => {
        const list: (Placed & { minutes: [number, number] })[] = [];

        for (const meeting of data.feed.meetings) {
            const start = toLocalInput(meeting.starts_at, data.timezone);
            const end = toLocalInput(meeting.ends_at, data.timezone);
            const a =
                start.slice(0, 10) < data.date ? 0 : minutesOf(start.slice(11));
            const b =
                end.slice(0, 10) > data.date ? 1440 : minutesOf(end.slice(11));

            list.push({
                kind: 'meeting',
                key: `m${meeting.id}`,
                item: meeting,
                start: a,
                end: Math.max(b, a + STEP_MINUTES),
                minutes: [a, b],
                time: formatTime(a, locale),
            });
        }

        const first = Math.min(
            minutesOf(hours.start),
            ...list.map((m) => m.start),
        );
        const last = Math.max(minutesOf(hours.end), ...list.map((m) => m.end));
        const entries: ScheduleEntry[] = [
            ...data.feed.milestones.map((m) => ({
                kind: 'milestone' as const,
                key: `s${m.id}`,
                item: m,
            })),
            ...data.feed.tasks.map((task) => ({
                kind: 'task' as const,
                key: `t${task.id}`,
                item: task,
            })),
        ];

        return {
            meetings: list,
            allDay: entries,
            from: Math.floor(first / 60) * 60,
            to: Math.min(1440, Math.ceil(last / 60) * 60),
        };
    }, [data, hours.start, hours.end, locale]);

    const span = Math.max(60, to - from);
    const at = (minutes: number) => ((minutes - from) / span) * 100;
    const lanes = packLanes(meetings);
    const ticks = Array.from({ length: span / 60 }, (_, i) => from + i * 60);
    const now =
        data.date === data.today
            ? minutesOf(
                  toLocalInput(new Date().toISOString(), data.timezone).slice(
                      11,
                  ),
              )
            : null;

    const startDrag = (
        event: React.PointerEvent<HTMLButtonElement>,
        entry: Placed,
    ) => {
        if (entry.kind !== 'meeting' || !movable(entry) || !track.current) {
            return;
        }

        const stepPx =
            (track.current.getBoundingClientRect().width / span) * STEP_MINUTES;
        begin(event, entry.key, stepPx, (steps) =>
            moves.meeting(entry.item, data.timezone, steps * STEP_MINUTES),
        );
    };

    return (
        <div className="grid min-w-[640px] gap-2">
            {allDay.length > 0 && (
                <div className="flex flex-wrap items-center gap-1.5">
                    <span className="text-xs text-muted-foreground">
                        {t('calendar.timeline.tasks')}
                    </span>
                    {allDay.map((entry) => (
                        <ScheduleItem
                            key={entry.key}
                            entry={entry}
                            showProject={showProject}
                            people={3}
                            className="h-7 max-w-72"
                            onClick={() => onOpen(entry)}
                        />
                    ))}
                </div>
            )}
            <div className="relative h-5 border-b text-xs text-muted-foreground">
                {ticks.map((minute) => (
                    <span
                        key={minute}
                        className="absolute tabular-nums"
                        style={{ insetInlineStart: `${at(minute)}%` }}
                    >
                        {formatTime(minute, locale)}
                    </span>
                ))}
            </div>
            <div
                ref={track}
                className={cn('relative', onAdd && 'cursor-copy')}
                style={{ height: Math.max(lanes.count, 2) * (LANE + 4) + 8 }}
                onClick={(e) =>
                    e.target === e.currentTarget && onAdd?.(data.date)
                }
            >
                {ticks.map((minute) => (
                    <span
                        key={minute}
                        aria-hidden="true"
                        className="pointer-events-none absolute inset-y-0 border-s border-dashed"
                        style={{ insetInlineStart: `${at(minute)}%` }}
                    />
                ))}
                {hours.break_start && hours.break_end && (
                    <div
                        className="pointer-events-none absolute inset-y-0 flex items-center justify-center bg-[repeating-linear-gradient(135deg,var(--color-muted)_0_6px,transparent_6px_12px)] text-xs tracking-widest text-muted-foreground uppercase"
                        style={{
                            insetInlineStart: `${at(minutesOf(hours.break_start))}%`,
                            width: `${((minutesOf(hours.break_end) - minutesOf(hours.break_start)) / span) * 100}%`,
                        }}
                    >
                        {t('calendar.timeline.break')}
                    </div>
                )}
                {now !== null && now >= from && now <= to && (
                    <span
                        aria-label={t('calendar.timeline.now')}
                        className="pointer-events-none absolute inset-y-0 z-20 w-0.5 bg-red-500"
                        style={{ insetInlineStart: `${at(now)}%` }}
                    />
                )}
                {meetings.map((entry, i) => (
                    <ScheduleItem
                        key={entry.key}
                        entry={entry}
                        time={entry.time}
                        showProject={showProject}
                        detail="title"
                        className="absolute h-8"
                        style={{
                            insetInlineStart: `${at(entry.start)}%`,
                            width: `calc(${((entry.end - entry.start) / span) * 100}% - 2px)`,
                            top: lanes.lanes[i] * (LANE + 4) + 4,
                            transform:
                                drag?.key === entry.key
                                    ? `translateX(${drag.offset}px)`
                                    : undefined,
                            zIndex: drag?.key === entry.key ? 10 : undefined,
                        }}
                        onPointerDown={(e) => startDrag(e, entry)}
                        onClick={() => !wasDragged() && onOpen(entry)}
                    />
                ))}
                {meetings.length === 0 && allDay.length === 0 && (
                    <p className="pointer-events-none absolute inset-0 flex items-center justify-center text-sm text-muted-foreground">
                        {t('calendar.empty')}
                    </p>
                )}
            </div>
        </div>
    );
}
