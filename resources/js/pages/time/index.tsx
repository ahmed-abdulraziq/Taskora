import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    Download,
    Plus,
    Send,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { NativeSelect } from '@/components/native-select';
import { ColorDot, PersonAvatar } from '@/components/projects/bits';
import { TaskDrawer } from '@/components/projects/task-drawer';
import { EstimateBar } from '@/components/time/estimate-bar';
import { LogTimeDialog } from '@/components/time/log-time-dialog';
import { TimesheetStatusBadge } from '@/components/time/status-badge';
import { TimerButton } from '@/components/time/timer-button';
import { TimesheetTable } from '@/components/time/timesheet-grid';
import { useDayFormat } from '@/components/time/week-label';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTimerClock } from '@/hooks/use-timer-clock';
import { formatClock, formatDuration, formatHours } from '@/lib/duration';
import { cn } from '@/lib/utils';
import { dashboard as companyDashboard } from '@/routes/company';
import { exportMethod, index } from '@/routes/time';
import { destroy, update } from '@/routes/time/entries';
import { submit } from '@/routes/time/timesheet';
import type {
    TaskDrawerData,
    TaskOption,
    TimeEntry,
    TimeReport,
    TimesheetGrid,
} from '@/types';

type Props = {
    tab: 'week' | 'report';
    timesheet: TimesheetGrid;
    entries: TimeEntry[];
    taskOptions: TaskOption[];
    focus: TaskOption | null;
    canSeeOthers: boolean;
    report: TimeReport | null;
    drawer?: TaskDrawerData | null;
};

const TABS = ['week', 'report'] as const;

const KEEP = { preserveScroll: true, preserveState: true } as const;

/**
 * The Time Tracker (T-204): the timer, the weekly timesheet and the
 * week's entries; and a report of hours per project, member and task.
 */
export default function TimeTracker(props: Props) {
    const { t } = useTranslation();
    const [logging, setLogging] = useState(false);

    const tabLink = (tab: 'week' | 'report', label: string) => (
        <Link
            key={tab}
            href={index(undefined, {
                query: tab === 'report' ? { tab } : {},
            })}
            className={cn(
                'rounded-md px-3 py-1.5 text-sm font-medium',
                props.tab === tab
                    ? 'bg-background shadow-sm'
                    : 'text-muted-foreground hover:text-foreground',
            )}
            aria-current={props.tab === tab ? 'page' : undefined}
        >
            {label}
        </Link>
    );

    return (
        <>
            <Head title={t('time.title')} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <div className="me-auto space-y-1">
                        <h1 className="text-2xl font-semibold">
                            {t('time.title')}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {t('time.intro')}
                        </p>
                    </div>
                    <nav className="flex rounded-lg bg-muted p-1">
                        {TABS.map((tab) => tabLink(tab, t(`time.tabs.${tab}`)))}
                    </nav>
                    <Button variant="outline" onClick={() => setLogging(true)}>
                        <Plus className="size-4" />
                        {t('time.addManual')}
                    </Button>
                </div>

                {props.tab === 'report' && props.report ? (
                    <ReportView
                        report={props.report}
                        canSeeOthers={props.canSeeOthers}
                    />
                ) : (
                    <WeekView {...props} />
                )}
            </div>

            <LogTimeDialog
                open={logging}
                onOpenChange={setLogging}
                tasks={props.taskOptions}
                day={props.timesheet.today}
            />
            <TaskDrawer data={props.drawer ?? null} />
        </>
    );
}

function TimerCard({
    focus,
    taskOptions,
}: {
    focus: TaskOption | null;
    taskOptions: TaskOption[];
}) {
    const { t } = useTranslation();
    const { timer } = usePage().props;
    const seconds = useTimerClock(timer);
    const open = taskOptions.filter((task) => !task.is_done);
    const [picked, setPicked] = useState<number | null>(null);
    const current =
        (timer && taskOptions.find((o) => o.id === timer.task.id)) ??
        taskOptions.find((o) => o.id === picked) ??
        (focus && !focus.is_done ? focus : null) ??
        open[0] ??
        null;
    const taskId = timer?.task.id ?? current?.id ?? null;
    const shown = timer?.task ?? current;

    return (
        <section className="flex flex-col gap-3 rounded-2xl border bg-card p-5">
            <span className="text-xs text-muted-foreground">
                {timer ? t('time.running') : t('time.paused')}
            </span>
            {shown ? (
                <strong className="text-base">
                    <span className="text-muted-foreground tabular-nums">
                        {shown.ref}
                    </span>{' '}
                    · {shown.title}
                </strong>
            ) : (
                <p className="text-sm text-muted-foreground">
                    {t('time.noTasks')}
                </p>
            )}
            <span
                className="text-4xl font-semibold tracking-wide tabular-nums"
                dir="ltr"
            >
                {formatClock(timer ? seconds : 0)}
            </span>
            {!timer && open.length > 1 && (
                <NativeSelect
                    value={current?.id ?? ''}
                    onChange={(e) => setPicked(Number(e.target.value))}
                    aria-label={t('time.pickTask')}
                >
                    {open.map((task) => (
                        <option key={task.id} value={task.id}>
                            {task.ref} · {task.title}
                        </option>
                    ))}
                </NativeSelect>
            )}
            {taskId && <TimerButton taskId={taskId} className="h-11" />}
            {focus && (focus.id === taskId || !taskId) && (
                <div className="grid gap-2 border-t pt-3">
                    <strong className="text-sm">
                        {t('time.estimateVsActual')}
                    </strong>
                    <EstimateBar
                        estimateMinutes={focus.estimate_minutes}
                        loggedSeconds={focus.logged_seconds ?? 0}
                    />
                </div>
            )}
        </section>
    );
}

function WeekView({ timesheet, entries, taskOptions, focus }: Props) {
    const { t } = useTranslation();
    const format = useDayFormat();
    const days = timesheet.days;
    const goTo = (week: string) =>
        router.get(index.url(undefined, { query: { week } }), {}, KEEP);
    const canSubmit = !timesheet.locked && timesheet.status !== 'approved';

    return (
        <>
            <div className="grid gap-4 lg:grid-cols-3">
                <TimerCard focus={focus} taskOptions={taskOptions} />
                <section className="flex min-w-0 flex-col gap-3 rounded-2xl border bg-card p-5 lg:col-span-2">
                    <div className="flex flex-wrap items-center gap-2">
                        <strong className="me-auto text-base">
                            {t('time.weekOf', {
                                range: format.range(days[0], days[6]),
                            })}
                        </strong>
                        <TimesheetStatusBadge status={timesheet.status} />
                        <Button
                            variant="outline"
                            size="icon"
                            onClick={() => goTo(timesheet.previous_week)}
                            aria-label={t('time.previousWeek')}
                        >
                            <ChevronLeft className="size-4 rtl:-scale-x-100" />
                        </Button>
                        <Button
                            variant="outline"
                            size="icon"
                            onClick={() => goTo(timesheet.next_week)}
                            aria-label={t('time.nextWeek')}
                        >
                            <ChevronRight className="size-4 rtl:-scale-x-100" />
                        </Button>
                        <Button variant="outline" asChild>
                            <a
                                href={exportMethod.url(undefined, {
                                    query: { from: days[0], to: days[6] },
                                })}
                            >
                                <Download className="size-4" />
                                {t('time.exportCsv')}
                            </a>
                        </Button>
                        {canSubmit && (
                            <Button
                                onClick={() =>
                                    window.confirm(t('time.confirmSubmit')) &&
                                    router.post(
                                        submit.url(),
                                        { week: timesheet.week_start },
                                        KEEP,
                                    )
                                }
                            >
                                <Send className="size-4 rtl:-scale-x-100" />
                                {t('time.submit')}
                            </Button>
                        )}
                    </div>
                    {timesheet.status === 'rejected' && (
                        <p
                            role="status"
                            className="rounded-lg bg-red-500/10 px-3 py-2 text-sm text-red-700 dark:text-red-300"
                        >
                            {t('time.sentBack', {
                                name: timesheet.reviewer?.name ?? '',
                            })}{' '}
                            {timesheet.review_note}
                        </p>
                    )}
                    {timesheet.locked && (
                        <p className="text-sm text-muted-foreground">
                            {t(`time.lockedNote.${timesheet.status}`)}
                        </p>
                    )}
                    <ErrorNote />
                    <TimesheetTable sheet={timesheet} tasks={taskOptions} />
                </section>
            </div>
            <EntriesTable
                entries={entries}
                locked={timesheet.locked}
                title={t('time.entries')}
            />
        </>
    );
}

function ErrorNote() {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const messages = Object.values(errors ?? {});

    if (messages.length === 0) {
        return null;
    }

    return (
        <div
            role="alert"
            className="rounded-lg bg-red-500/10 px-3 py-2 text-sm text-red-700 dark:text-red-300"
        >
            {messages.map((m) => (
                <p key={m}>{m}</p>
            ))}
        </div>
    );
}

function EntriesTable({
    entries,
    locked,
    showMember = false,
    title,
}: {
    entries: TimeEntry[];
    locked: boolean;
    showMember?: boolean;
    title: string;
}) {
    const { t } = useTranslation();
    const format = useDayFormat();
    const { auth } = usePage().props;

    return (
        <section className="rounded-2xl border bg-card">
            <h2 className="border-b px-4 py-3 text-base font-semibold">
                {title}
            </h2>
            {entries.length === 0 ? (
                <p className="p-4 text-sm text-muted-foreground">
                    {t('time.noEntries')}
                </p>
            ) : (
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[640px] text-sm">
                        <thead>
                            <tr className="border-b text-xs text-muted-foreground">
                                <th className="px-4 py-2 text-start font-medium">
                                    {t('time.day')}
                                </th>
                                {showMember && (
                                    <th className="py-2 pe-3 text-start font-medium">
                                        {t('time.member')}
                                    </th>
                                )}
                                <th className="py-2 pe-3 text-start font-medium">
                                    {t('time.task')}
                                </th>
                                <th className="py-2 pe-3 text-start font-medium">
                                    {t('time.note')}
                                </th>
                                <th className="py-2 pe-3 text-start font-medium">
                                    {t('time.billable')}
                                </th>
                                <th className="py-2 pe-3 text-end font-medium">
                                    {t('time.duration')}
                                </th>
                                <th className="w-10 py-2 pe-3">
                                    <span className="sr-only">
                                        {t('common.remove')}
                                    </span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {entries.map((entry) => {
                                const mine = entry.user_id === auth.user.id;
                                const editable =
                                    mine && !locked && !entry.running;

                                return (
                                    <tr
                                        key={entry.id}
                                        className="border-b last:border-0"
                                    >
                                        <td className="px-4 py-2 whitespace-nowrap">
                                            {format.short(entry.spent_on)}
                                        </td>
                                        {showMember && (
                                            <td className="py-2 pe-3">
                                                {entry.user && (
                                                    <span className="flex items-center gap-2">
                                                        <PersonAvatar
                                                            person={entry.user}
                                                        />
                                                        {entry.user.name}
                                                    </span>
                                                )}
                                            </td>
                                        )}
                                        <td className="max-w-64 py-2 pe-3">
                                            <span className="flex min-w-0 items-center gap-2">
                                                {entry.task?.project && (
                                                    <ColorDot
                                                        color={
                                                            entry.task.project
                                                                .color
                                                        }
                                                    />
                                                )}
                                                <span className="shrink-0 text-xs text-muted-foreground tabular-nums">
                                                    {entry.task?.ref}
                                                </span>
                                                <span className="truncate">
                                                    {entry.task?.title}
                                                </span>
                                            </span>
                                        </td>
                                        <td className="max-w-64 truncate py-2 pe-3 text-start text-muted-foreground">
                                            <bdi>
                                                {entry.running
                                                    ? t('time.running')
                                                    : entry.note}
                                            </bdi>
                                        </td>
                                        <td className="py-2 pe-3">
                                            <input
                                                type="checkbox"
                                                className="size-4 accent-primary"
                                                checked={entry.billable}
                                                disabled={!mine || locked}
                                                aria-label={t('time.billable')}
                                                onChange={(e) =>
                                                    router.patch(
                                                        update.url({
                                                            timeEntry: entry.id,
                                                        }),
                                                        {
                                                            billable:
                                                                e.target
                                                                    .checked,
                                                        },
                                                        KEEP,
                                                    )
                                                }
                                            />
                                        </td>
                                        <td
                                            className="py-2 pe-3 text-end tabular-nums"
                                            dir="ltr"
                                        >
                                            {formatDuration(entry.seconds)}
                                        </td>
                                        <td className="py-2 pe-3">
                                            {editable && (
                                                <button
                                                    type="button"
                                                    className="text-muted-foreground hover:text-destructive"
                                                    aria-label={t(
                                                        'time.deleteEntry',
                                                    )}
                                                    onClick={() =>
                                                        window.confirm(
                                                            t(
                                                                'time.confirmDeleteEntry',
                                                            ),
                                                        ) &&
                                                        router.delete(
                                                            destroy.url({
                                                                timeEntry:
                                                                    entry.id,
                                                            }),
                                                            KEEP,
                                                        )
                                                    }
                                                >
                                                    <Trash2 className="size-4" />
                                                </button>
                                            )}
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            )}
        </section>
    );
}

function Bar({ value, max }: { value: number; max: number }) {
    return (
        <div className="h-2 flex-1 overflow-hidden rounded-full bg-muted">
            <div
                className="h-full rounded-full bg-primary"
                style={{ width: `${max > 0 ? (value / max) * 100 : 0}%` }}
            />
        </div>
    );
}

function ReportView({
    report,
    canSeeOthers,
}: {
    report: TimeReport;
    canSeeOthers: boolean;
}) {
    const { t } = useTranslation();
    const [filters, setFilters] = useState({
        from: report.filters.from,
        to: report.filters.to,
        project_id: report.filters.project_id
            ? String(report.filters.project_id)
            : '',
        user_id: report.filters.user_id ? String(report.filters.user_id) : '',
    });
    const query = {
        tab: 'report',
        from: filters.from,
        to: filters.to,
        ...(filters.project_id ? { project_id: filters.project_id } : {}),
        ...(filters.user_id ? { user_id: filters.user_id } : {}),
    };
    const apply = (event: FormEvent) => {
        event.preventDefault();
        router.get(index.url(undefined, { query }), {}, KEEP);
    };
    const maxProject = Math.max(0, ...report.by_project.map((r) => r.seconds));
    const maxMember = Math.max(0, ...report.by_member.map((r) => r.seconds));

    return (
        <div className="flex flex-col gap-4">
            <form
                onSubmit={apply}
                className="flex flex-wrap items-end gap-3 rounded-2xl border bg-card p-4"
            >
                <div className="grid gap-1.5">
                    <Label htmlFor="report-from">{t('time.from')}</Label>
                    <Input
                        id="report-from"
                        type="date"
                        value={filters.from}
                        onChange={(e) =>
                            setFilters({ ...filters, from: e.target.value })
                        }
                    />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="report-to">{t('time.to')}</Label>
                    <Input
                        id="report-to"
                        type="date"
                        value={filters.to}
                        onChange={(e) =>
                            setFilters({ ...filters, to: e.target.value })
                        }
                    />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="report-project">{t('time.project')}</Label>
                    <NativeSelect
                        id="report-project"
                        value={filters.project_id}
                        onChange={(e) =>
                            setFilters({
                                ...filters,
                                project_id: e.target.value,
                            })
                        }
                    >
                        <option value="">{t('time.allProjects')}</option>
                        {report.options.projects.map((p) => (
                            <option key={p.id} value={p.id}>
                                {p.name}
                            </option>
                        ))}
                    </NativeSelect>
                </div>
                {canSeeOthers && (
                    <div className="grid gap-1.5">
                        <Label htmlFor="report-member">
                            {t('time.member')}
                        </Label>
                        <NativeSelect
                            id="report-member"
                            value={filters.user_id}
                            onChange={(e) =>
                                setFilters({
                                    ...filters,
                                    user_id: e.target.value,
                                })
                            }
                        >
                            <option value="">{t('time.allMembers')}</option>
                            {report.options.members.map((m) => (
                                <option key={m.id} value={m.id}>
                                    {m.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                )}
                <Button type="submit">{t('time.apply')}</Button>
                <Button variant="outline" asChild>
                    <a href={exportMethod.url(undefined, { query })}>
                        <Download className="size-4" />
                        {t('time.exportCsv')}
                    </a>
                </Button>
            </form>

            <div className="grid gap-4 sm:grid-cols-2">
                <div className="rounded-2xl border bg-card p-4">
                    <span className="text-sm text-muted-foreground">
                        {t('time.totalHours')}
                    </span>
                    <p className="text-3xl font-semibold tabular-nums">
                        {formatHours(report.total_seconds)}
                    </p>
                </div>
                <div className="rounded-2xl border bg-card p-4">
                    <span className="text-sm text-muted-foreground">
                        {t('time.billableHours')}
                    </span>
                    <p className="text-3xl font-semibold tabular-nums">
                        {formatHours(report.billable_seconds)}
                    </p>
                </div>
            </div>

            <div className="grid gap-4 lg:grid-cols-2">
                <section className="rounded-2xl border bg-card p-4">
                    <h2 className="mb-3 text-base font-semibold">
                        {t('time.byProject')}
                    </h2>
                    {report.by_project.length === 0 && (
                        <p className="text-sm text-muted-foreground">
                            {t('time.noEntries')}
                        </p>
                    )}
                    <ul className="grid gap-2.5">
                        {report.by_project.map((row) => (
                            <li
                                key={row.project.id}
                                className="flex items-center gap-3 text-sm"
                            >
                                <ColorDot color={row.project.color} />
                                <span className="w-32 truncate">
                                    {row.project.name}
                                </span>
                                <Bar value={row.seconds} max={maxProject} />
                                <span
                                    className="w-16 text-end tabular-nums"
                                    dir="ltr"
                                >
                                    {formatDuration(row.seconds)}
                                </span>
                            </li>
                        ))}
                    </ul>
                </section>
                {canSeeOthers && (
                    <section className="rounded-2xl border bg-card p-4">
                        <h2 className="mb-3 text-base font-semibold">
                            {t('time.byMember')}
                        </h2>
                        <ul className="grid gap-2.5">
                            {report.by_member.map((row) => (
                                <li
                                    key={row.user.id}
                                    className="flex items-center gap-3 text-sm"
                                >
                                    <PersonAvatar person={row.user} />
                                    <span className="w-32 truncate">
                                        {row.user.name}
                                    </span>
                                    <Bar value={row.seconds} max={maxMember} />
                                    <span
                                        className="w-16 text-end tabular-nums"
                                        dir="ltr"
                                    >
                                        {formatDuration(row.seconds)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>

            <section className="rounded-2xl border bg-card">
                <h2 className="border-b px-4 py-3 text-base font-semibold">
                    {t('time.estimateVsActual')}
                </h2>
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[520px] text-sm">
                        <thead>
                            <tr className="border-b text-xs text-muted-foreground">
                                <th className="px-4 py-2 text-start font-medium">
                                    {t('time.task')}
                                </th>
                                <th className="py-2 pe-3 text-end font-medium">
                                    {t('time.estimate')}
                                </th>
                                <th className="py-2 pe-3 text-end font-medium">
                                    {t('time.logged')}
                                </th>
                                <th className="py-2 pe-4 text-end font-medium">
                                    {t('time.difference')}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {report.by_task.map((row) => {
                                const estimate =
                                    (row.estimate_minutes ?? 0) * 60;
                                const over =
                                    estimate > 0 && row.seconds > estimate;

                                return (
                                    <tr
                                        key={row.task.id}
                                        className="border-b last:border-0"
                                    >
                                        <td className="max-w-72 px-4 py-2">
                                            <span className="flex min-w-0 gap-2">
                                                <span className="shrink-0 text-xs text-muted-foreground tabular-nums">
                                                    {row.task.ref}
                                                </span>
                                                <span className="truncate">
                                                    {row.task.title}
                                                </span>
                                            </span>
                                        </td>
                                        <td
                                            className="py-2 pe-3 text-end tabular-nums"
                                            dir="ltr"
                                        >
                                            {estimate
                                                ? formatDuration(estimate)
                                                : '—'}
                                        </td>
                                        <td
                                            className="py-2 pe-3 text-end tabular-nums"
                                            dir="ltr"
                                        >
                                            {formatDuration(row.seconds)}
                                        </td>
                                        <td
                                            className={cn(
                                                'py-2 pe-4 text-end tabular-nums',
                                                over &&
                                                    'text-orange-600 dark:text-orange-400',
                                            )}
                                            dir="ltr"
                                        >
                                            {estimate
                                                ? `${Math.abs(row.seconds - estimate) < 60 ? '' : over ? '+' : '−'}${formatDuration(Math.abs(row.seconds - estimate))}`
                                                : '—'}
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            </section>

            <EntriesTable
                entries={report.entries}
                locked
                title={t('time.reportEntries')}
                showMember={canSeeOthers}
            />
        </div>
    );
}

TimeTracker.layout = {
    breadcrumbs: [
        { title: 'nav.dashboard', href: companyDashboard() },
        { title: 'nav.time', href: index() },
    ],
};
