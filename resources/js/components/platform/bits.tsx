import { router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/hooks/use-locale';

export type PlatformStatus = 'active' | 'suspended' | 'deleting' | 'leaving';

export type Pagination = { current: number; last: number; total: number };

export type LogEntry = {
    id: number;
    action: string;
    admin: { name: string; email: string } | null;
    subject_type: 'company' | 'user' | null;
    subject_id: number | null;
    subject: string | null;
    data: {
        reason?: string;
        from?: Record<string, number>;
        to?: Record<string, number>;
    } | null;
    ip: string | null;
    created_at: string;
};

export const LIMIT_KEYS = [
    'max_members',
    'max_projects',
    'max_departments',
    'max_storage_mb',
    'max_file_size_mb',
] as const;

export type LimitKey = (typeof LIMIT_KEYS)[number];

const INTL_LOCALES = { ar: 'ar-EG', en: 'en-GB' } as const;
const DATE: Intl.DateTimeFormatOptions = { dateStyle: 'medium' };
const DATE_TIME: Intl.DateTimeFormatOptions = {
    dateStyle: 'medium',
    timeStyle: 'short',
};
const PAGE_PARAM = 'page';

/** Dates in the interface language: with the time, or without. */
export function useDates(): {
    date: (iso: string | null) => string;
    dateTime: (iso: string | null) => string;
} {
    const { locale } = useLocale();
    const make = (options: Intl.DateTimeFormatOptions) => {
        const format = new Intl.DateTimeFormat(INTL_LOCALES[locale], options);

        return (iso: string | null) =>
            iso ? format.format(new Date(iso)) : '';
    };

    return { date: make(DATE), dateTime: make(DATE_TIME) };
}

export function StatusBadge({ status }: { status: PlatformStatus }) {
    const { t } = useTranslation();

    return (
        <Badge variant={status === 'active' ? 'outline' : 'destructive'}>
            {t(`platform.status.${status}`)}
        </Badge>
    );
}

/** Previous and next page, keeping the filters in the address. */
export function Pager({ pagination }: { pagination: Pagination }) {
    const { t } = useTranslation();

    if (pagination.last <= 1) {
        return null;
    }

    const go = (page: number) => {
        const url = new URL(window.location.href);
        url.searchParams.set(PAGE_PARAM, String(page));
        router.get(url.pathname + url.search, {}, { preserveScroll: true });
    };

    return (
        <div className="flex items-center justify-between gap-3 text-sm text-muted-foreground">
            <span>
                {t('platform.page', {
                    current: pagination.current,
                    last: pagination.last,
                    total: pagination.total,
                })}
            </span>
            <span className="flex gap-1">
                <Button
                    variant="outline"
                    size="icon"
                    disabled={pagination.current <= 1}
                    onClick={() => go(pagination.current - 1)}
                    aria-label={t('platform.previous')}
                >
                    <ChevronLeft className="rtl:rotate-180" />
                </Button>
                <Button
                    variant="outline"
                    size="icon"
                    disabled={pagination.current >= pagination.last}
                    onClick={() => go(pagination.current + 1)}
                    aria-label={t('platform.next')}
                >
                    <ChevronRight className="rtl:rotate-180" />
                </Button>
            </span>
        </div>
    );
}

/** What a log entry changed, in words. */
function useDetails(): (entry: LogEntry) => string {
    const { t } = useTranslation();

    return (entry) => {
        if (entry.data?.reason) {
            return entry.data.reason;
        }

        if (entry.data?.to) {
            const from = entry.data.from ?? {};
            const to = entry.data.to;

            return LIMIT_KEYS.filter((key) => from[key] !== to[key])
                .map(
                    (key) =>
                        t(`platform.limits.${key}`) +
                        ': ' +
                        (from[key] ?? t('platform.planDefault')) +
                        t('platform.arrow') +
                        (to[key] ?? t('platform.planDefault')),
                )
                .join(t('platform.listSeparator'));
        }

        return '';
    };
}

export function LogTable({ entries }: { entries: LogEntry[] }) {
    const { t } = useTranslation();
    const { dateTime } = useDates();
    const details = useDetails();

    if (entries.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                {t('platform.logEmpty')}
            </p>
        );
    }

    return (
        <div className="overflow-x-auto rounded-xl border">
            <table className="w-full text-sm">
                <thead className="text-xs text-muted-foreground">
                    <tr className="border-b">
                        <th className="px-4 py-2 text-start font-medium">
                            {t('platform.when')}
                        </th>
                        <th className="px-4 py-2 text-start font-medium">
                            {t('platform.admin')}
                        </th>
                        <th className="px-4 py-2 text-start font-medium">
                            {t('platform.action')}
                        </th>
                        <th className="px-4 py-2 text-start font-medium">
                            {t('platform.subject')}
                        </th>
                        <th className="px-4 py-2 text-start font-medium">
                            {t('platform.details')}
                        </th>
                    </tr>
                </thead>
                <tbody className="divide-y">
                    {entries.map((entry) => (
                        <tr key={entry.id}>
                            <td className="px-4 py-2 whitespace-nowrap text-muted-foreground">
                                {dateTime(entry.created_at)}
                            </td>
                            <td className="px-4 py-2" dir="auto">
                                {entry.admin?.name ?? t('platform.commandLine')}
                            </td>
                            <td className="px-4 py-2 whitespace-nowrap">
                                {t(`platform.actions.${entry.action}`, {
                                    defaultValue: entry.action,
                                })}
                            </td>
                            <td className="px-4 py-2" dir="auto">
                                {entry.subject ?? ''}
                            </td>
                            <td className="px-4 py-2" dir="auto">
                                {details(entry)}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
