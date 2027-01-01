import { Head, Link, router, setLayoutProps } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Cell, DataTable, Empty, ErpPage, Panel } from '@/components/erp/bits';
import { NativeSelect } from '@/components/native-select';
import { ReviewsPanel } from '@/components/performance/reviews-panel';
import {
    PerformanceStats,
    percent,
    share,
} from '@/components/performance/stats';
import { TrendChart } from '@/components/performance/trend-chart';
import { PersonAvatar } from '@/components/projects/bits';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/hooks/use-locale';
import { formatDay } from '@/lib/calendar';
import { formatDuration } from '@/lib/duration';
import { show } from '@/routes/performance';
import { show as showProject } from '@/routes/projects';
import type {
    PerformancePeriod,
    PerformanceReport,
    Person,
    ReviewSummary,
} from '@/types';

type Props = {
    person: Person;
    /** Whose page the viewer can open, themselves first. */
    people: Person[];
    report: PerformanceReport;
    reviews: ReviewSummary[];
    can_review: boolean;
};

/** What someone finished, next to their own earlier weeks or months. */
export default function Performance({
    person,
    people,
    report,
    reviews,
    can_review,
}: Props) {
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

                <PerformanceStats now={now} usual={usual} />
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

                <ReviewsPanel
                    key={person.id}
                    userId={person.id}
                    reviews={reviews}
                    canReview={can_review}
                />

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
