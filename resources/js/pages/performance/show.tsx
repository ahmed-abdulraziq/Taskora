import { Head, Link, router, setLayoutProps } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Cell, DataTable, Empty, ErpPage, Panel } from '@/components/erp/bits';
import { NativeSelect } from '@/components/native-select';
import { TrendChart } from '@/components/performance/trend-chart';
import { PersonAvatar } from '@/components/projects/bits';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/hooks/use-locale';
import { formatDay } from '@/lib/calendar';
import { formatDuration } from '@/lib/duration';
import { show } from '@/routes/performance';
import { show as showProject } from '@/routes/projects';
import type { PerformancePeriod, PerformanceReport, Person } from '@/types';

type Props = {
    person: Person;
    /** Whose page the viewer can open, themselves first. */
    people: Person[];
    report: PerformanceReport;
};

/** 82 for 9 of 11; null when there's nothing to take a share of. */
const share = (part: number, whole: number) =>
    whole > 0 ? Math.round((part / whole) * 100) : null;

/** What someone finished, next to their own earlier weeks or months. */
export default function Performance({ person, people, report }: Props) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const latin = locale === 'ar' ? 'ar-EG-u-nu-latn' : locale;
    const { by, periods, usual } = report;
    const now =
        periods.find((period) => period.start === report.at) ??
        periods[periods.length - 1];

    setLayoutProps({
        breadcrumbs: [{ title: t('performance.title'), href: show() }],
    });

    const open = (next: { user?: number; by?: string; at?: string }) =>
        router.get(
            show.url(
                { user: next.user ?? person.id },
                {
                    query: {
                        by: next.by ?? by,
                        ...(next.at ? { at: next.at } : {}),
                    },
                },
            ),
            {},
            { preserveScroll: true, preserveState: true },
        );

    const short = (period: PerformancePeriod) =>
        formatDay(
            period.start,
            latin,
            by === 'month'
                ? { month: 'short' }
                : { day: 'numeric', month: 'numeric' },
        );
    const name = (period: PerformancePeriod) =>
        by === 'month'
            ? formatDay(period.start, latin, { month: 'long', year: 'numeric' })
            : t('performance.weekOf', {
                  date: formatDay(period.start, latin, {
                      day: 'numeric',
                      month: 'long',
                  }),
              });
    const day = (date: string) =>
        formatDay(date, latin, { day: 'numeric', month: 'short' });
    const percent = (value: number | null) =>
        value === null ? '—' : `${value}%`;
    const onTime = share(now.on_time, now.with_due);
    const time = share(now.actual_seconds, now.estimated_seconds);

    return (
        <>
            <Head title={`${t('performance.title')} - ${person.name}`} />
            <ErpPage
                title={t('performance.title')}
                description={t('performance.description')}
                actions={
                    <>
                        {people.length > 1 && (
                            <NativeSelect
                                className="w-auto max-w-56"
                                aria-label={t('performance.person')}
                                value={person.id}
                                onChange={(e) =>
                                    open({ user: Number(e.target.value) })
                                }
                            >
                                {people.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        )}
                        <div className="flex rounded-lg border p-0.5">
                            {(['month', 'week'] as const).map((value) => (
                                <Button
                                    key={value}
                                    size="sm"
                                    variant={
                                        by === value ? 'secondary' : 'ghost'
                                    }
                                    aria-pressed={by === value}
                                    onClick={() => open({ by: value })}
                                >
                                    {t(`performance.by.${value}`)}
                                </Button>
                            ))}
                        </div>
                    </>
                }
            >
                <div className="flex items-center gap-3">
                    <PersonAvatar person={person} className="size-10" />
                    <div>
                        <p className="font-medium" dir="auto">
                            {person.name}
                        </p>
                        <p className="text-sm text-muted-foreground">
                            {name(now)}
                            {' · '}
                            {t('performance.workDays', { n: now.work_days })}
                            {now.leave_days > 0 &&
                                ` · ${t('performance.leaveDays', { n: now.leave_days })}`}
                        </p>
                    </div>
                </div>

                <dl className="grid grid-cols-2 gap-3 lg:grid-cols-5">
                    <Stat
                        label={t('performance.done')}
                        value={now.done}
                        usual={usual?.done}
                    />
                    <Stat
                        label={t('performance.points')}
                        value={now.points}
                        usual={usual?.points}
                    />
                    <Stat
                        label={t('performance.onTime')}
                        value={percent(onTime)}
                        detail={
                            now.with_due > 0
                                ? t('performance.onTimeOf', {
                                      n: now.on_time,
                                      of: now.with_due,
                                  })
                                : t('performance.noDue')
                        }
                        usual={
                            usual?.on_time == null
                                ? null
                                : percent(usual.on_time)
                        }
                    />
                    <Stat
                        label={t('performance.time')}
                        value={percent(time)}
                        detail={
                            now.compared > 0
                                ? t('performance.timeOf', {
                                      actual: formatDuration(
                                          now.actual_seconds,
                                      ),
                                      estimated: formatDuration(
                                          now.estimated_seconds,
                                      ),
                                  })
                                : t('performance.noEstimate')
                        }
                        usual={usual?.time == null ? null : percent(usual.time)}
                    />
                    <Stat
                        label={t('performance.reopened')}
                        value={now.reopened}
                        usual={usual?.reopened}
                    />
                </dl>
                <p className="text-xs text-muted-foreground">
                    {t('performance.note')}
                </p>

                <Panel title={t('performance.trend')}>
                    <TrendChart
                        label={t('performance.trend')}
                        current={now.start}
                        onPick={(at) => open({ at })}
                        bars={periods.map((period) => ({
                            key: period.start,
                            label: short(period),
                            value: period.done,
                            title: t('performance.bar', {
                                period: name(period),
                                done: period.done,
                                points: period.points,
                                days: period.work_days,
                            }),
                        }))}
                    />
                    <details className="mt-3">
                        <summary className="cursor-pointer text-sm text-muted-foreground">
                            {t('performance.numbers')}
                        </summary>
                        <div className="mt-3">
                            <DataTable
                                head={[
                                    { label: t(`performance.by.${by}`) },
                                    {
                                        label: t('performance.workDaysShort'),
                                        numeric: true,
                                    },
                                    {
                                        label: t('performance.done'),
                                        numeric: true,
                                    },
                                    {
                                        label: t('performance.points'),
                                        numeric: true,
                                    },
                                    {
                                        label: t('performance.onTime'),
                                        numeric: true,
                                    },
                                    {
                                        label: t('performance.time'),
                                        numeric: true,
                                    },
                                    {
                                        label: t('performance.reopened'),
                                        numeric: true,
                                    },
                                ]}
                            >
                                {[...periods].reverse().map((period) => (
                                    <tr key={period.start}>
                                        <Cell className="whitespace-nowrap">
                                            {name(period)}
                                        </Cell>
                                        <Cell numeric>{period.work_days}</Cell>
                                        <Cell numeric>{period.done}</Cell>
                                        <Cell numeric>{period.points}</Cell>
                                        <Cell numeric>
                                            {percent(
                                                share(
                                                    period.on_time,
                                                    period.with_due,
                                                ),
                                            )}
                                        </Cell>
                                        <Cell numeric>
                                            {percent(
                                                share(
                                                    period.actual_seconds,
                                                    period.estimated_seconds,
                                                ),
                                            )}
                                        </Cell>
                                        <Cell numeric>{period.reopened}</Cell>
                                    </tr>
                                ))}
                            </DataTable>
                        </div>
                    </details>
                </Panel>

                <h2 className="text-base font-semibold">
                    {t('performance.tasks')}
                </h2>
                {report.tasks.length === 0 ? (
                    <Empty title={t('performance.noTasks')} />
                ) : (
                    <DataTable
                        head={[
                            { label: t('performance.task') },
                            { label: t('performance.points'), numeric: true },
                            { label: t('performance.finished') },
                            { label: t('performance.due') },
                            {
                                label: t('performance.estimated'),
                                numeric: true,
                            },
                            { label: t('performance.actual'), numeric: true },
                        ]}
                    >
                        {report.tasks.map((task) => (
                            <tr key={task.ref} className="hover:bg-muted/40">
                                <Cell className="min-w-48">
                                    <Link
                                        href={showProject(
                                            { project: task.project },
                                            { query: { task: task.ref } },
                                        )}
                                        className="hover:underline"
                                        dir="auto"
                                    >
                                        {task.title}
                                    </Link>
                                    <p className="text-xs text-muted-foreground">
                                        <bdi>{task.ref}</bdi>
                                        {' · '}
                                        {t(`tasks.priorities.${task.priority}`)}
                                    </p>
                                </Cell>
                                <Cell numeric>{task.points ?? '—'}</Cell>
                                <Cell className="whitespace-nowrap">
                                    {day(task.completed_on)}
                                </Cell>
                                <Cell className="whitespace-nowrap">
                                    {task.due_on ? day(task.due_on) : '—'}
                                    {task.due_on &&
                                        task.completed_on > task.due_on && (
                                            <span className="ms-1 text-xs text-amber-700 dark:text-amber-400">
                                                {t('performance.late')}
                                            </span>
                                        )}
                                </Cell>
                                <Cell numeric>
                                    {task.estimated_seconds
                                        ? formatDuration(task.estimated_seconds)
                                        : '—'}
                                </Cell>
                                <Cell numeric>
                                    {task.actual_seconds
                                        ? formatDuration(task.actual_seconds)
                                        : '—'}
                                </Cell>
                            </tr>
                        ))}
                    </DataTable>
                )}
                {report.hidden_tasks > 0 && (
                    <p className="text-sm text-muted-foreground">
                        {t('performance.hidden', { n: report.hidden_tasks })}
                    </p>
                )}
            </ErpPage>
        </>
    );
}

/** A number, with what this person's own earlier ones come to. */
function Stat({
    label,
    value,
    detail,
    usual,
}: {
    label: string;
    value: ReactNode;
    detail?: string;
    usual?: number | string | null;
}) {
    const { t } = useTranslation();

    return (
        <div className="grid content-start gap-1 rounded-2xl border bg-card p-4">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="text-2xl font-semibold tabular-nums">{value}</dd>
            {detail && (
                <dd className="text-xs text-muted-foreground">{detail}</dd>
            )}
            {usual !== null && usual !== undefined && (
                <dd className="text-xs text-muted-foreground">
                    {t('performance.usual', { value: usual })}
                </dd>
            )}
        </div>
    );
}
