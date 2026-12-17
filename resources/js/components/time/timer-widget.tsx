import { Link, router, usePage } from '@inertiajs/react';
import { Square } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useTimerClock } from '@/hooks/use-timer-clock';
import { formatClock } from '@/lib/duration';
import { index as timeTracker } from '@/routes/time';
import { stop } from '@/routes/time/timer';

/**
 * The running timer at the top of every page: the time so far and the
 * task, which opens the Time Tracker, and a Stop button.
 */
export function TimerWidget() {
    const { t } = useTranslation();
    const { timer } = usePage().props;
    const seconds = useTimerClock(timer);

    if (!timer) {
        return null;
    }

    return (
        <div className="flex items-center overflow-hidden rounded-lg border border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">
            <Link
                href={timeTracker()}
                className="flex items-center gap-2 px-2.5 py-1 text-sm"
                title={`${timer.task.ref} · ${timer.task.title}`}
            >
                <span
                    aria-hidden="true"
                    className="size-2 animate-pulse rounded-full bg-emerald-500 motion-reduce:animate-none"
                />
                <span className="font-medium tabular-nums" dir="ltr">
                    {formatClock(seconds)}
                </span>
                <span className="hidden text-xs sm:inline">
                    {timer.task.ref}
                </span>
                <span className="sr-only">{t('time.running')}</span>
            </Link>
            <button
                type="button"
                onClick={() =>
                    router.delete(stop.url(), {
                        preserveScroll: true,
                        preserveState: true,
                    })
                }
                className="flex h-full items-center border-s border-emerald-300 px-2 py-1.5 hover:bg-emerald-100 dark:border-emerald-800 dark:hover:bg-emerald-900"
                aria-label={t('time.stopTimer')}
                title={t('time.stopTimer')}
            >
                <Square className="size-3 fill-current" />
            </button>
        </div>
    );
}
