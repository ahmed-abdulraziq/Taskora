import { router, usePage } from '@inertiajs/react';
import { Play, Square } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { start, stop } from '@/routes/time/timer';

const OPTIONS = { preserveScroll: true, preserveState: true } as const;

/**
 * Starts the timer on a task, or stops it when it is the task that runs.
 * Starting another task stops the running one on the server.
 */
export function TimerButton({
    taskId,
    compact = false,
    className,
}: {
    taskId: number;
    compact?: boolean;
    className?: string;
}) {
    const { t } = useTranslation();
    const { timer } = usePage().props;
    const running = timer?.task.id === taskId;
    const label = running ? t('time.stopTimer') : t('time.startTimer');

    const toggle = () =>
        running
            ? router.delete(stop.url(), OPTIONS)
            : router.post(start.url(), { task_id: taskId }, OPTIONS);

    if (compact) {
        return (
            <button
                type="button"
                onClick={toggle}
                aria-label={label}
                title={label}
                className={cn(
                    'flex size-7 shrink-0 items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground',
                    running && 'text-emerald-600 dark:text-emerald-400',
                    className,
                )}
            >
                {running ? (
                    <Square className="size-3.5 fill-current" />
                ) : (
                    <Play className="size-3.5" />
                )}
            </button>
        );
    }

    return (
        <Button
            type="button"
            onClick={toggle}
            variant={running ? 'destructive' : 'default'}
            className={className}
        >
            {running ? (
                <Square className="size-4 fill-current" />
            ) : (
                <Play className="size-4" />
            )}
            {label}
        </Button>
    );
}
