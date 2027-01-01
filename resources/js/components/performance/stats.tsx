import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { formatDuration } from '@/lib/duration';
import type { PerformanceNumbers, PerformanceReport } from '@/types';

/** 82 for 9 of 11; null when there's nothing to take a share of. */
export const share = (part: number, whole: number) =>
    whole > 0 ? Math.round((part / whole) * 100) : null;

export const percent = (value: number | null) =>
    value === null ? '—' : `${value}%`;

/** What was finished, on time and against its estimate. */
export function PerformanceStats({
    now,
    usual,
}: {
    now: PerformanceNumbers;
    usual?: PerformanceReport['usual'];
}) {
    const { t } = useTranslation();

    return (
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
                value={percent(share(now.on_time, now.with_due))}
                detail={
                    now.with_due > 0
                        ? t('performance.onTimeOf', {
                              n: now.on_time,
                              of: now.with_due,
                          })
                        : t('performance.noDue')
                }
                usual={usual?.on_time == null ? null : percent(usual.on_time)}
            />
            <Stat
                label={t('performance.time')}
                value={percent(
                    share(now.actual_seconds, now.estimated_seconds),
                )}
                detail={
                    now.compared > 0
                        ? t('performance.timeOf', {
                              actual: formatDuration(now.actual_seconds),
                              estimated: formatDuration(now.estimated_seconds),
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
