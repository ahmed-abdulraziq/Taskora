import { useTranslation } from 'react-i18next';
import { cn } from '@/lib/utils';
import type { TimesheetStatus } from '@/types';

const STYLES: Record<TimesheetStatus, string> = {
    draft: 'bg-muted text-muted-foreground',
    submitted: 'bg-amber-500/15 text-amber-800 dark:text-amber-300',
    approved: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
    rejected: 'bg-red-500/15 text-red-700 dark:text-red-300',
};

export function TimesheetStatusBadge({ status }: { status: TimesheetStatus }) {
    const { t } = useTranslation();

    return (
        <span
            className={cn(
                'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap',
                STYLES[status],
            )}
        >
            {t(`time.status.${status}`)}
        </span>
    );
}
