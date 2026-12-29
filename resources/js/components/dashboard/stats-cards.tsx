import { Link, router } from '@inertiajs/react';
import { ArrowDownRight, ArrowRight, ArrowUpRight, Minus } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { NativeSelect } from '@/components/native-select';
import { useDayFormat } from '@/components/time/week-label';
import { cn } from '@/lib/utils';
import { dashboard as companyDashboard } from '@/routes/company';
import { index as projectsIndex } from '@/routes/projects';
import type { DashboardStats, Project, Velocity } from '@/types';

const KEEP = { preserveScroll: true, preserveState: true } as const;

/** The three cards at the top of the dashboard (T-205). */
export function StatsCards({
    stats,
    projects,
}: {
    stats: DashboardStats;
    projects: Project[];
}) {
    return (
        <div className="grid gap-4 lg:grid-cols-3">
            <OverallCard overall={stats.overall} />
            <TrackCard
                track={stats.track}
                projects={projects.filter((p) => !p.archived)}
            />
            <ProgressCard progress={stats.progress} />
        </div>
    );
}

function Card({
    title,
    action,
    children,
    footer,
}: {
    title: string;
    action?: React.ReactNode;
    children: React.ReactNode;
    footer?: React.ReactNode;
}) {
    return (
        <section className="flex flex-col gap-4 rounded-2xl border bg-card p-5">
            <div className="flex items-center gap-2">
                <h2 className="me-auto text-base font-semibold">{title}</h2>
                {action}
            </div>
            <div className="flex flex-1 flex-col gap-4">{children}</div>
            {footer && (
                <p className="border-t pt-3 text-sm text-muted-foreground">
                    {footer}
                </p>
            )}
        </section>
    );
}

/** A small "↑ 12%" badge; green when up, red when down. */
function Change({ value }: { value: number | null }) {
    const { t } = useTranslation();

    if (value === null) {
        return null;
    }

    const Icon = value > 0 ? ArrowUpRight : value < 0 ? ArrowDownRight : Minus;

    return (
        <span
            className={cn(
                'inline-flex items-center gap-0.5 rounded-full px-2 py-0.5 text-xs font-medium tabular-nums',
                value > 0 &&
                    'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
                value < 0 && 'bg-red-500/15 text-red-700 dark:text-red-300',
                value === 0 && 'bg-muted text-muted-foreground',
            )}
            title={t('dashboard.stats.changeHint')}
        >
            <Icon className="size-3" />
            <span dir="ltr">{Math.abs(value)}%</span>
        </span>
    );
}

function OverallCard({ overall }: { overall: DashboardStats['overall'] }) {
    const { t } = useTranslation();
    const rows = [
        { key: 'ongoing', value: overall.ongoing, color: 'bg-amber-400' },
        { key: 'review', value: overall.review, color: 'bg-sky-500' },
        { key: 'done', value: overall.done, color: 'bg-emerald-500' },
    ] as const;
    const share = (n: number) =>
        overall.total > 0 ? (n / overall.total) * 100 : 0;

    return (
        <Card
            title={t('dashboard.stats.overall')}
            footer={
                <Link
                    href={projectsIndex()}
                    className="inline-flex items-center gap-1 font-medium text-foreground hover:underline"
                >
                    {t('dashboard.stats.viewDetails')}
                    <ArrowRight className="size-4 rtl:-scale-x-100" />
                </Link>
            }
        >
            <div>
                <p className="text-3xl font-semibold tabular-nums">
                    {overall.total}
                </p>
                <p className="text-sm text-muted-foreground">
                    {t('dashboard.stats.acrossProjects', {
                        count: overall.projects,
                    })}
                </p>
            </div>
            <div
                className="flex h-3 overflow-hidden rounded-full bg-muted"
                role="img"
                aria-label={rows
                    .map((r) => `${t(`dashboard.stats.${r.key}`)}: ${r.value}`)
                    .join(', ')}
            >
                {rows.map((r) => (
                    <div
                        key={r.key}
                        className={cn(
                            'h-full bg-[repeating-linear-gradient(135deg,transparent_0_4px,rgb(255_255_255/0.35)_4px_8px)]',
                            r.color,
                        )}
                        style={{ width: `${share(r.value)}%` }}
                    />
                ))}
            </div>
            <ul className="grid gap-1">
                {rows.map((r) => (
                    <li key={r.key}>
                        <Link
                            href={projectsIndex(undefined, {
                                query: { filter: r.key },
                            })}
                            className="flex items-center gap-2 rounded-md px-1 py-1.5 text-sm hover:bg-muted"
                        >
                            <span
                                className={cn('size-2.5 rounded-full', r.color)}
                            />
                            <span className="me-auto">
                                {t(`dashboard.stats.${r.key}`)}
                            </span>
                            <span className="font-medium tabular-nums">
                                {r.value}
                            </span>
                            <span className="w-10 text-end text-xs text-muted-foreground tabular-nums">
                                {Math.round(share(r.value))}%
                            </span>
                        </Link>
                    </li>
                ))}
            </ul>
        </Card>
    );
}

function TrackCard({
    track,
    projects,
}: {
    track: DashboardStats['track'];
    projects: Project[];
}) {
    const { t } = useTranslation();
    const format = useDayFormat();
    const go = (query: {
        track_project?: number;
        track_months: number;
        track_metric?: 'tasks' | 'velocity';
    }) =>
        router.get(
            companyDashboard.url(undefined, {
                query: {
                    ...(query.track_project
                        ? { track_project: query.track_project }
                        : {}),
                    track_months: query.track_months,
                    // Velocity is one project's (T-502).
                    ...(query.track_project && query.track_metric === 'velocity'
                        ? { track_metric: 'velocity' }
                        : {}),
                },
            }),
            {},
            { ...KEEP, only: ['stats'] },
        );
    const velocity = track.metric === 'velocity' ? track.velocity : null;
    const max = Math.max(
        1,
        ...track.series.map((m) => Math.max(m.completed, m.created)),
    );
    const trend =
        track.difference > 0 ? 'up' : track.difference < 0 ? 'down' : 'same';

    return (
        <Card
            title={t('dashboard.stats.track')}
            action={
                // Velocity counts sprints, not months.
                !velocity && (
                    <NativeSelect
                        value={track.months}
                        aria-label={t('dashboard.stats.period')}
                        className="w-auto"
                        onChange={(e) =>
                            go({
                                track_project: track.project_id ?? undefined,
                                track_months: Number(e.target.value),
                                track_metric: track.metric,
                            })
                        }
                    >
                        {[3, 6, 12].map((m) => (
                            <option key={m} value={m}>
                                {t('dashboard.stats.months', { count: m })}
                            </option>
                        ))}
                    </NativeSelect>
                )
            }
            footer={
                velocity
                    ? t('dashboard.stats.velocityFooter', {
                          count: velocity.sprints.length,
                      })
                    : t(`dashboard.stats.trend.${trend}`, {
                          count: Math.abs(track.difference),
                      })
            }
        >
            <NativeSelect
                value={track.project_id ?? ''}
                aria-label={t('dashboard.stats.project')}
                onChange={(e) =>
                    go({
                        track_project: e.target.value
                            ? Number(e.target.value)
                            : undefined,
                        track_months: track.months,
                    })
                }
            >
                <option value="">{t('nav.allProjects')}</option>
                {projects.map((p) => (
                    <option key={p.id} value={p.id}>
                        {p.name}
                    </option>
                ))}
            </NativeSelect>
            {track.project_id !== null && (
                <NativeSelect
                    value={track.metric}
                    aria-label={t('dashboard.stats.metric')}
                    onChange={(e) =>
                        go({
                            track_project: track.project_id ?? undefined,
                            track_months: track.months,
                            track_metric: e.target.value as
                                | 'tasks'
                                | 'velocity',
                        })
                    }
                >
                    <option value="tasks">
                        {t('dashboard.stats.metrics.tasks')}
                    </option>
                    <option value="velocity">
                        {t('dashboard.stats.metrics.velocity')}
                    </option>
                </NativeSelect>
            )}
            {velocity ? (
                <VelocityBars velocity={velocity} />
            ) : (
                <>
                    <div className="flex items-center gap-2">
                        <span className="text-3xl font-semibold tabular-nums">
                            {track.completed}
                        </span>
                        <span className="text-sm text-muted-foreground">
                            {t('dashboard.stats.completed')}
                        </span>
                        <Change value={track.change} />
                    </div>
                    <div className="flex h-32 items-end gap-1.5" dir="ltr">
                        {track.series.map((m) => {
                            const label = t('dashboard.stats.monthTip', {
                                month: format.month(m.month),
                                completed: m.completed,
                                created: m.created,
                                hours: m.hours,
                            });

                            return (
                                <div
                                    key={m.month}
                                    className="flex h-full flex-1 flex-col items-center gap-1"
                                    title={label}
                                >
                                    <span className="sr-only">{label}</span>
                                    <div className="flex w-full flex-1 items-end justify-center gap-0.5">
                                        <div
                                            className="w-1/3 rounded-t bg-primary"
                                            style={{
                                                height: `${(m.completed / max) * 100}%`,
                                            }}
                                        />
                                        <div
                                            className="w-1/3 rounded-t bg-muted-foreground/30"
                                            style={{
                                                height: `${(m.created / max) * 100}%`,
                                            }}
                                        />
                                    </div>
                                    <span
                                        className="text-[10px] text-muted-foreground"
                                        aria-hidden
                                    >
                                        {format.month(m.month)}
                                    </span>
                                </div>
                            );
                        })}
                    </div>
                    <div className="flex gap-4 text-xs text-muted-foreground">
                        <span className="flex items-center gap-1.5">
                            <span className="size-2.5 rounded-sm bg-primary" />
                            {t('dashboard.stats.completed')}
                        </span>
                        <span className="flex items-center gap-1.5">
                            <span className="size-2.5 rounded-sm bg-muted-foreground/30" />
                            {t('dashboard.stats.created')}
                        </span>
                    </div>
                </>
            )}
        </Card>
    );
}

/**
 * A project's velocity in the Project track card (T-502): what each of
 * its last sprints committed to and finished.
 */
function VelocityBars({ velocity }: { velocity: Velocity }) {
    const { t } = useTranslation();
    const unit = t(`sprints.units.${velocity.unit}`);
    const max = Math.max(
        1,
        ...velocity.sprints.map((s) => Math.max(s.committed, s.completed)),
    );

    if (velocity.sprints.length === 0) {
        return (
            <p className="py-6 text-center text-sm text-muted-foreground">
                {t('sprints.velocity.empty')}
            </p>
        );
    }

    return (
        <>
            <div className="flex items-center gap-2">
                <span className="text-3xl font-semibold tabular-nums">
                    {velocity.average ?? 0}
                </span>
                <span className="text-sm text-muted-foreground">
                    {t('dashboard.stats.perSprint', { unit })}
                </span>
            </div>
            <div className="flex h-32 items-end gap-1.5" dir="ltr">
                {velocity.sprints.map((s) => {
                    const label = t('dashboard.stats.sprintTip', {
                        name: s.name,
                        committed: s.committed,
                        completed: s.completed,
                        unit,
                    });

                    return (
                        <div
                            key={s.id}
                            className="flex h-full min-w-0 flex-1 flex-col items-center gap-1"
                            title={label}
                        >
                            <span className="sr-only">{label}</span>
                            <div className="flex w-full flex-1 items-end justify-center gap-0.5">
                                <div
                                    className="w-1/3 max-w-6 rounded-t bg-muted-foreground/30"
                                    style={{
                                        height: `${(s.committed / max) * 100}%`,
                                    }}
                                />
                                <div
                                    className="w-1/3 max-w-6 rounded-t bg-primary"
                                    style={{
                                        height: `${(s.completed / max) * 100}%`,
                                    }}
                                />
                            </div>
                            <span
                                className="w-full truncate text-center text-[10px] text-muted-foreground"
                                aria-hidden
                            >
                                {s.name}
                            </span>
                        </div>
                    );
                })}
            </div>
            <div className="flex gap-4 text-xs text-muted-foreground">
                <span className="flex items-center gap-1.5">
                    <span className="size-2.5 rounded-sm bg-muted-foreground/30" />
                    {t('sprints.velocity.committed')}
                </span>
                <span className="flex items-center gap-1.5">
                    <span className="size-2.5 rounded-sm bg-primary" />
                    {t('sprints.velocity.completed')}
                </span>
            </div>
        </>
    );
}

function Segments({ value }: { value: number | null }) {
    const filled = Math.round(((value ?? 0) / 100) * 30);

    return (
        <div className="flex gap-0.5" aria-hidden>
            {Array.from({ length: 30 }, (_, i) => (
                <span
                    key={i}
                    className={cn(
                        'h-6 flex-1 rounded-sm',
                        i < filled ? 'bg-primary' : 'bg-muted',
                    )}
                />
            ))}
        </div>
    );
}

function ProgressCard({ progress }: { progress: DashboardStats['progress'] }) {
    const { t } = useTranslation();
    const rows = [
        {
            key: 'performing',
            value: progress.performing,
            change: progress.performing_change,
        },
        {
            key: 'onTime',
            value: progress.on_time,
            change: progress.on_time_change,
        },
    ] as const;
    const change = progress.performing_change ?? 0;
    const trend = change > 0 ? 'up' : change < 0 ? 'down' : 'same';

    return (
        <Card
            title={t('dashboard.stats.progress')}
            footer={t(`dashboard.stats.progressTrend.${trend}`)}
        >
            {rows.map((row) => (
                <div key={row.key} className="grid gap-2">
                    <div className="flex items-center gap-2">
                        <span className="me-auto text-sm text-muted-foreground">
                            {t(`dashboard.stats.${row.key}`)}
                        </span>
                        <Change value={row.change} />
                    </div>
                    <span className="text-2xl font-semibold tabular-nums">
                        {row.value === null ? '—' : `${row.value}%`}
                    </span>
                    <Segments value={row.value} />
                </div>
            ))}
        </Card>
    );
}
