import { Head, Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { LogTable } from '@/components/platform/bits';
import type { LogEntry } from '@/components/platform/bits';
import { Button } from '@/components/ui/button';
import { log } from '@/routes/platform';

type Metrics = Record<
    | 'people'
    | 'people_new_7'
    | 'people_new_30'
    | 'active_7'
    | 'active_30'
    | 'people_suspended'
    | 'companies'
    | 'companies_new_30'
    | 'companies_suspended'
    | 'companies_deleting',
    number
>;

const TILES = [
    'people',
    'people_new_7',
    'active_7',
    'active_30',
    'companies',
    'companies_new_30',
    'companies_suspended',
    'people_suspended',
] as const;

/**
 * The platform admin panel's front page (T-605): sign-ups, active people
 * and companies, and the latest actions taken here.
 */
export default function PlatformOverview({
    metrics,
    recent,
}: {
    metrics: Metrics;
    recent: LogEntry[];
}) {
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('platform.title')} />

            <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                {TILES.map((key) => (
                    <div key={key} className="rounded-xl border p-4">
                        <p className="text-sm text-muted-foreground">
                            {t(`platform.metrics.${key}`)}
                        </p>
                        <p className="mt-1 text-3xl font-semibold tabular-nums">
                            {metrics[key]}
                        </p>
                    </div>
                ))}
            </div>

            <p className="text-sm text-muted-foreground">
                {t('platform.metrics.note', {
                    month: metrics.people_new_30,
                    deleting: metrics.companies_deleting,
                })}
            </p>

            <section className="grid gap-3">
                <div className="flex items-center justify-between">
                    <h2 className="font-medium">{t('platform.recent')}</h2>
                    <Button variant="ghost" size="sm" asChild>
                        <Link href={log()}>{t('platform.allLog')}</Link>
                    </Button>
                </div>
                <LogTable entries={recent} />
            </section>
        </>
    );
}
