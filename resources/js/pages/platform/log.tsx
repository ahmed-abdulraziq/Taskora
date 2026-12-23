import { Head } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { LogTable, Pager } from '@/components/platform/bits';
import type { LogEntry, Pagination } from '@/components/platform/bits';

/**
 * Every action taken in the platform admin panel, newest first (T-605).
 */
export default function PlatformLog({
    entries,
    pagination,
}: {
    entries: LogEntry[];
    pagination: Pagination;
}) {
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('platform.nav.log')} />
            <LogTable entries={entries} />
            <Pager pagination={pagination} />
        </>
    );
}
