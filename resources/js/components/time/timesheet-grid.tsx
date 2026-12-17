import { router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { NativeSelect } from '@/components/native-select';
import { useDayFormat } from '@/components/time/week-label';
import { useTaskDrawer } from '@/hooks/use-task-drawer';
import { formatMinutes, parseDuration } from '@/lib/duration';
import { cn } from '@/lib/utils';
import { cell } from '@/routes/time/timesheet';
import type { TaskOption, TimesheetGrid, TimesheetRow } from '@/types';

/**
 * A timesheet cell: shows "1:30", takes "1:30", "1.5", "90m"... and saves
 * that day's total for the task when it loses focus.
 */
function Cell({
    minutes,
    taskId,
    day,
    label,
    disabled,
    today,
}: {
    minutes: number;
    taskId: number;
    day: string;
    label: string;
    disabled: boolean;
    today: boolean;
}) {
    const [draft, setDraft] = useState(formatMinutes(minutes));
    const [invalid, setInvalid] = useState(false);

    useEffect(() => setDraft(formatMinutes(minutes)), [minutes]);

    const commit = () => {
        const value = parseDuration(draft);

        if (value === null || value > 1440) {
            setInvalid(true);

            return;
        }

        setInvalid(false);

        if (value !== minutes) {
            router.put(
                cell.url(),
                { task_id: taskId, day, minutes: value },
                { preserveScroll: true, preserveState: true },
            );
        }
    };

    if (disabled) {
        return (
            <span className="inline-block min-w-12 py-1 text-center tabular-nums">
                {formatMinutes(minutes) || '·'}
            </span>
        );
    }

    return (
        <input
            value={draft}
            onChange={(e) => setDraft(e.target.value)}
            onBlur={commit}
            onKeyDown={(e) => {
                if (e.key === 'Enter') {
                    e.currentTarget.blur();
                }

                if (e.key === 'Escape') {
                    setDraft(formatMinutes(minutes));
                    setInvalid(false);
                }
            }}
            aria-label={label}
            aria-invalid={invalid}
            inputMode="decimal"
            dir="ltr"
            className={cn(
                'h-8 w-14 rounded-md border bg-background text-center text-sm tabular-nums outline-none focus-visible:ring-2 focus-visible:ring-ring',
                today && 'border-primary/40',
                invalid && 'border-red-500',
            )}
        />
    );
}

/**
 * The weekly timesheet (T-203): a row per task, a column per day, totals
 * per day and for the week. Rows can be added for tasks without time yet.
 */
export function TimesheetTable({
    sheet,
    tasks = [],
    readOnly = false,
}: {
    sheet: TimesheetGrid;
    tasks?: TaskOption[];
    readOnly?: boolean;
}) {
    const { t } = useTranslation();
    const format = useDayFormat();
    const drawer = useTaskDrawer();
    const [extra, setExtra] = useState<TaskOption[]>([]);
    const locked = readOnly || sheet.locked;

    useEffect(() => setExtra([]), [sheet.week_start]);

    const shownIds = new Set(sheet.rows.map((r) => r.task.id));
    const rows: TimesheetRow[] = [
        ...sheet.rows,
        ...extra
            .filter((task) => !shownIds.has(task.id))
            .map((task) => ({
                task,
                minutes: [0, 0, 0, 0, 0, 0, 0],
                total: 0,
            })),
    ];
    const addable = tasks.filter(
        (task) => !task.is_done && !rows.some((r) => r.task.id === task.id),
    );

    return (
        <div className="grid gap-3">
            <div className="overflow-x-auto">
                <table className="w-full min-w-[640px] text-sm">
                    <thead>
                        <tr className="border-b text-xs text-muted-foreground">
                            <th className="py-2 pe-3 text-start font-medium">
                                {t('time.task')}
                            </th>
                            {sheet.days.map((day) => (
                                <th
                                    key={day}
                                    className={cn(
                                        'px-1 py-2 text-center font-medium',
                                        day === sheet.today &&
                                            'text-foreground',
                                    )}
                                >
                                    <span className="block">
                                        {format.weekday(day)}
                                    </span>
                                    <span className="block tabular-nums">
                                        {format.dayNumber(day)}
                                    </span>
                                </th>
                            ))}
                            <th className="px-2 py-2 text-center font-medium">
                                {t('time.total')}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.length === 0 && (
                            <tr>
                                <td
                                    colSpan={9}
                                    className="py-6 text-center text-muted-foreground"
                                >
                                    {t('time.emptyWeek')}
                                </td>
                            </tr>
                        )}
                        {rows.map((row) => (
                            <tr key={row.task.id} className="border-b">
                                <td className="max-w-56 py-1.5 pe-3">
                                    <button
                                        type="button"
                                        onClick={() =>
                                            drawer.open(row.task.ref)
                                        }
                                        className="flex w-full min-w-0 items-center gap-2 text-start"
                                    >
                                        <span className="shrink-0 text-xs text-muted-foreground tabular-nums">
                                            {row.task.ref}
                                        </span>
                                        <span className="truncate">
                                            {row.task.title}
                                        </span>
                                    </button>
                                </td>
                                {sheet.days.map((day, i) => (
                                    <td
                                        key={day}
                                        className="px-1 py-1.5 text-center"
                                    >
                                        <Cell
                                            minutes={row.minutes[i]}
                                            taskId={row.task.id}
                                            day={day}
                                            today={day === sheet.today}
                                            disabled={locked}
                                            label={t('time.cellLabel', {
                                                task: row.task.ref,
                                                day: format.long(day),
                                            })}
                                        />
                                    </td>
                                ))}
                                <td className="px-2 py-1.5 text-center font-semibold tabular-nums">
                                    {formatMinutes(row.total) || '0:00'}
                                </td>
                            </tr>
                        ))}
                        <tr className="font-semibold">
                            <td className="py-2 pe-3">{t('time.total')}</td>
                            {sheet.day_totals.map((total, i) => (
                                <td
                                    key={sheet.days[i]}
                                    className="px-1 py-2 text-center tabular-nums"
                                >
                                    {formatMinutes(total) || '·'}
                                </td>
                            ))}
                            <td className="px-2 py-2 text-center font-bold tabular-nums">
                                {formatMinutes(sheet.total) || '0:00'}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            {!locked && addable.length > 0 && (
                <div className="flex items-center gap-2">
                    <Plus className="size-4 text-muted-foreground" />
                    <NativeSelect
                        value=""
                        aria-label={t('time.addRow')}
                        className="w-auto max-w-full"
                        onChange={(e) => {
                            const task = addable.find(
                                (o) => o.id === Number(e.target.value),
                            );

                            if (task) {
                                setExtra((list) => [...list, task]);
                            }
                        }}
                    >
                        <option value="">{t('time.addRow')}</option>
                        {addable.map((task) => (
                            <option key={task.id} value={task.id}>
                                {task.ref} · {task.title}
                            </option>
                        ))}
                    </NativeSelect>
                </div>
            )}
        </div>
    );
}
