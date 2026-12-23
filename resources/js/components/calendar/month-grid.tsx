import { router } from '@inertiajs/react';
import { TreePalm } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    ScheduleItem,
    movable,
    type ScheduleEntry,
} from '@/components/calendar/schedule-item';
import { useLocale } from '@/hooks/use-locale';
import {
    daysBetween,
    daysFrom,
    formatDay,
    formatTime,
    isoWeekday,
    minutesOf,
    weekdayNames,
} from '@/lib/calendar';
import { toLocalInput } from '@/lib/meetings';
import { moves } from '@/lib/schedule-moves';
import { cn } from '@/lib/utils';
import { show as showMeeting } from '@/routes/meetings';
import type { CalendarFeed, CalendarMilestone } from '@/types';

/** How many items a month cell lists before "+N more". */
const SHOWN = 3;

/** Join opens this long before a meeting starts. */
const JOIN_EARLY_MS = 15 * 60 * 1000;

const LONG_DAY: Intl.DateTimeFormatOptions = {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
};
const DAY_NUMBER: Intl.DateTimeFormatOptions = { day: 'numeric' };

type DayEntry = ScheduleEntry & { time?: string; sort: number };

/**
 * The Calendar's grid (T-303): whole weeks, each day with its meetings,
 * milestones and task due dates. Items can be dragged to another day by
 * people who may change them, and clicking free space on a day adds
 * something there (T-301). With `tall`, it is one week with every item.
 */
export function MonthGrid({
    from,
    to,
    month,
    today,
    weekStartsOn,
    workWeek,
    holidays = {},
    leave = {},
    timezone,
    feed,
    tall = false,
    onOpenTask,
    onOpenMilestone,
    onAdd,
    onShowDay,
}: {
    from: string;
    to: string;
    /** Any day of the month shown; other months' days are dimmed. */
    month: string;
    today: string;
    weekStartsOn: number;
    workWeek: number[];
    /** Company holidays in range: day => name. */
    holidays?: Record<string, string>;
    /** People on leave (ERP): day => names. */
    leave?: Record<string, string[]>;
    timezone: string;
    feed: CalendarFeed;
    tall?: boolean;
    onOpenTask: (ref: string) => void;
    onOpenMilestone: (milestone: CalendarMilestone) => void;
    onAdd?: (date: string) => void;
    onShowDay: (date: string) => void;
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const [dragging, setDragging] = useState<DayEntry | null>(null);
    const [over, setOver] = useState<string | null>(null);
    const days = daysFrom(from, to);
    const byDay = new Map<string, DayEntry[]>(days.map((d) => [d, []]));
    const now = Date.now();

    for (const meeting of feed.meetings) {
        const local = toLocalInput(meeting.starts_at, timezone);
        const minutes = minutesOf(local.slice(11));
        byDay.get(local.slice(0, 10))?.push({
            kind: 'meeting',
            key: `m${meeting.id}`,
            item: meeting,
            time: formatTime(minutes, locale),
            sort: minutes,
        });
    }

    for (const milestone of feed.milestones) {
        byDay.get(milestone.due_on)?.push({
            kind: 'milestone',
            key: `s${milestone.id}`,
            item: milestone,
            sort: -2,
        });
    }

    for (const task of feed.tasks) {
        if (task.due_on) {
            byDay.get(task.due_on)?.push({
                kind: 'task',
                key: `t${task.id}`,
                item: task,
                sort: -1,
            });
        }
    }

    const open = (entry: ScheduleEntry) => {
        if (entry.kind === 'task') {
            onOpenTask(entry.item.ref);
        } else if (entry.kind === 'meeting') {
            router.visit(showMeeting.url({ meeting: entry.item.id }));
        } else {
            onOpenMilestone(entry.item);
        }
    };

    const drop = (day: string) => {
        const entry = dragging;
        setDragging(null);
        setOver(null);

        if (!entry) {
            return;
        }

        const from =
            entry.kind === 'meeting'
                ? toLocalInput(entry.item.starts_at, timezone).slice(0, 10)
                : entry.kind === 'milestone'
                  ? entry.item.due_on
                  : (entry.item.due_on ?? day);
        const shift = daysBetween(from, day);

        if (shift === 0) {
            return;
        }

        if (entry.kind === 'task') {
            moves.task(entry.item, shift);
        } else if (entry.kind === 'milestone') {
            moves.milestone(entry.item, shift);
        } else {
            moves.meeting(entry.item, timezone, shift * 1440);
        }
    };

    const thisMonth = month.slice(0, 7);

    return (
        <div className="overflow-x-auto">
            <div className="grid min-w-[720px] grid-cols-7 gap-1.5">
                {weekdayNames(weekStartsOn, locale).map((name) => (
                    <div
                        key={name}
                        className="px-1.5 text-xs text-muted-foreground"
                    >
                        {name}
                    </div>
                ))}
                {days.map((day) => {
                    const entries = (byDay.get(day) ?? []).sort(
                        (a, b) => a.sort - b.sort,
                    );
                    const shown = tall ? entries : entries.slice(0, SHOWN);
                    const hidden = entries.length - shown.length;
                    const holiday = holidays[day];
                    const workDay =
                        workWeek.includes(isoWeekday(day)) && !holiday;

                    return (
                        <div
                            key={day}
                            role="group"
                            aria-label={formatDay(day, locale, LONG_DAY)}
                            className={cn(
                                'flex min-w-0 flex-col gap-1 rounded-lg border p-1.5',
                                tall ? 'min-h-64' : 'min-h-28',
                                !workDay && 'bg-muted',
                                day.slice(0, 7) !== thisMonth &&
                                    !tall &&
                                    'opacity-50',
                                day === today && 'border-primary',
                                over === day && 'ring-2 ring-primary',
                                onAdd && 'cursor-copy',
                            )}
                            onClick={(e) =>
                                e.target === e.currentTarget && onAdd?.(day)
                            }
                            onDragOver={(e) => {
                                if (dragging) {
                                    e.preventDefault();
                                    setOver(day);
                                }
                            }}
                            onDragLeave={() =>
                                setOver((current) =>
                                    current === day ? null : current,
                                )
                            }
                            onDrop={(e) => {
                                e.preventDefault();
                                drop(day);
                            }}
                        >
                            <div className="flex min-w-0 items-center gap-1">
                                <button
                                    type="button"
                                    className={cn(
                                        'shrink-0 rounded px-1 text-xs tabular-nums hover:bg-muted',
                                        day === today
                                            ? 'bg-primary font-semibold text-primary-foreground hover:bg-primary'
                                            : 'text-muted-foreground',
                                    )}
                                    onClick={() => onShowDay(day)}
                                >
                                    {formatDay(day, locale, DAY_NUMBER)}
                                </button>
                                {holiday && (
                                    <span
                                        className="truncate text-xs text-muted-foreground"
                                        title={t('calendar.holiday', {
                                            name: holiday,
                                        })}
                                    >
                                        {holiday}
                                    </span>
                                )}
                            </div>
                            {leave[day] && (
                                <p
                                    className="flex min-w-0 items-center gap-1 px-1 text-xs text-muted-foreground"
                                    title={t('calendar.onLeave', {
                                        names: leave[day].join(
                                            t('calendar.onLeaveSeparator'),
                                        ),
                                    })}
                                >
                                    <TreePalm className="size-3 shrink-0" />
                                    <span className="truncate" dir="auto">
                                        {leave[day].length > 1
                                            ? t('calendar.onLeaveMore', {
                                                  name: leave[day][0],
                                                  count: leave[day].length - 1,
                                              })
                                            : leave[day][0]}
                                    </span>
                                </p>
                            )}
                            {shown.map((entry) => {
                                const meeting =
                                    entry.kind === 'meeting'
                                        ? entry.item
                                        : null;
                                const joinable =
                                    meeting?.join_url &&
                                    now >=
                                        new Date(meeting.starts_at).getTime() -
                                            JOIN_EARLY_MS &&
                                    now <= new Date(meeting.ends_at).getTime();

                                return (
                                    <div
                                        key={entry.key}
                                        className="grid gap-0.5"
                                    >
                                        <ScheduleItem
                                            entry={entry}
                                            time={entry.time}
                                            showProject
                                            detail={tall ? 'full' : 'short'}
                                            className="h-6 w-full"
                                            draggable={movable(entry)}
                                            onDragStart={(e) => {
                                                e.dataTransfer.effectAllowed =
                                                    'move';
                                                setDragging(entry);
                                            }}
                                            onClick={() => open(entry)}
                                        />
                                        {joinable && meeting?.join_url && (
                                            <a
                                                href={meeting.join_url}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="self-start rounded bg-primary px-2 py-0.5 text-xs text-primary-foreground"
                                            >
                                                {t('calendar.join')}
                                            </a>
                                        )}
                                    </div>
                                );
                            })}
                            {hidden > 0 && (
                                <button
                                    type="button"
                                    className="self-start px-1 text-xs text-primary hover:underline"
                                    onClick={() => onShowDay(day)}
                                >
                                    {t('calendar.more', { count: hidden })}
                                </button>
                            )}
                        </div>
                    );
                })}
            </div>
        </div>
    );
}
