import { useTranslation } from 'react-i18next';
import { formatDuration } from '@/lib/duration';
import { cn } from '@/lib/utils';

/**
 * Estimate against time logged on a task. The bar turns orange once the
 * logged time passes the estimate.
 */
export function EstimateBar({
    estimateMinutes,
    loggedSeconds,
}: {
    estimateMinutes: number | null;
    loggedSeconds: number;
}) {
    const { t } = useTranslation();
    const estimate = (estimateMinutes ?? 0) * 60;
    const share = estimate > 0 ? (loggedSeconds / estimate) * 100 : 0;

    return (
        <div className="grid gap-1.5 text-sm">
            <div className="flex justify-between">
                <span className="text-muted-foreground">
                    {t('time.estimate')}
                </span>
                <span className="tabular-nums" dir="ltr">
                    {estimate > 0 ? formatDuration(estimate) : '—'}
                </span>
            </div>
            <div className="flex justify-between">
                <span className="text-muted-foreground">
                    {t('time.logged')}
                </span>
                <span className="tabular-nums" dir="ltr">
                    {formatDuration(loggedSeconds)}
                </span>
            </div>
            {estimate > 0 && (
                <div
                    role="progressbar"
                    aria-valuemin={0}
                    aria-valuemax={100}
                    aria-valuenow={Math.round(Math.min(share, 100))}
                    aria-label={t('time.estimateVsActual')}
                    className="h-2 overflow-hidden rounded-full bg-muted"
                >
                    <div
                        className={cn(
                            'h-full rounded-full',
                            share > 100 ? 'bg-orange-500' : 'bg-primary',
                        )}
                        style={{ width: `${Math.min(share, 100)}%` }}
                    />
                </div>
            )}
        </div>
    );
}
