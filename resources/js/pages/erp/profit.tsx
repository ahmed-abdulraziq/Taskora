import { Head, router, usePage } from '@inertiajs/react';
import { Download, TriangleAlert } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import {
    Cell,
    DataTable,
    Empty,
    ErpPage,
    Field,
    Money,
} from '@/components/erp/bits';
import { ColorDot } from '@/components/projects/bits';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatHours } from '@/lib/duration';
import { cn } from '@/lib/utils';
import { index as erpHome } from '@/routes/erp';
import { exportMethod, index as profitIndex } from '@/routes/erp/profit';
import type { Amount, ColorName, ErpResult, ProfitReport } from '@/types';

const TILES = ['revenue', 'cost', 'profit', 'unbilled'] as const;
const ENDS = ['from', 'to'] as const;

type Props = {
    filters: { from: string; to: string };
    currency: string;
    /** Whether the cost of hours and expenses is shown on its own. */
    detailed: boolean;
    report: ProfitReport;
};

/** What each project and client brought in, cost, and left. */
export default function Profit({ filters, currency, detailed, report }: Props) {
    const { t } = useTranslation();
    const errors = usePage().props.errors as Partial<Record<string, string>>;
    const { rows, clients, totals } = report;
    const apply = (next: Partial<Props['filters']>) =>
        router.get(
            profitIndex.url(),
            { ...filters, ...next },
            { preserveState: true, preserveScroll: true, replace: true },
        );

    // Only a company that sells products has any.
    const goods = Number(totals.goods ?? 0) !== 0;

    const columns = [
        { label: t('erp.profit.revenue'), numeric: true },
        ...(detailed
            ? [
                  { label: t('erp.profit.labor'), numeric: true },
                  { label: t('erp.profit.expenses'), numeric: true },
                  ...(goods
                      ? [{ label: t('erp.profit.goods'), numeric: true }]
                      : []),
              ]
            : [{ label: t('erp.profit.cost'), numeric: true }]),
        { label: t('erp.profit.profit'), numeric: true },
        { label: t('erp.profit.margin'), numeric: true },
        { label: t('erp.profit.unbilled'), numeric: true },
    ];

    const amount = (value: Amount | null) => (
        <Cell numeric>
            <Money amount={value ?? 0} currency={currency} />
        </Cell>
    );
    const result = (row: ErpResult) => (
        <>
            <Cell
                numeric
                className={cn(
                    'font-medium',
                    Number(row.profit) < 0 && 'text-red-700 dark:text-red-300',
                )}
            >
                <Money amount={row.profit} currency={currency} />
            </Cell>
            <Cell numeric>
                <bdi>{row.margin === null ? '—' : `${row.margin}%`}</bdi>
            </Cell>
            {amount(row.unbilled)}
        </>
    );

    return (
        <>
            <Head title={t('nav.erpProfit')} />
            <ErpPage
                title={t('nav.erpProfit')}
                description={t('erp.profit.description')}
                actions={
                    <Button variant="outline" asChild>
                        <a
                            href={exportMethod.url(undefined, {
                                query: filters,
                            })}
                        >
                            <Download />
                            {t('erp.profit.export')}
                        </a>
                    </Button>
                }
            >
                <div className="flex flex-wrap gap-3">
                    {ENDS.map((field) => (
                        <Field
                            key={field}
                            id={`profit-${field}`}
                            label={t(`erp.profit.${field}`)}
                            error={errors[field]}
                        >
                            <Input
                                id={`profit-${field}`}
                                type="date"
                                value={filters[field]}
                                onChange={(e) =>
                                    e.target.value &&
                                    apply({ [field]: e.target.value })
                                }
                            />
                        </Field>
                    ))}
                </div>

                <dl className="grid grid-cols-2 gap-3 xl:grid-cols-4">
                    {TILES.map((key) => (
                        <div
                            key={key}
                            className="rounded-2xl border bg-card p-4"
                        >
                            <dt className="text-sm text-muted-foreground">
                                {t(`erp.profit.${key}`)}
                            </dt>
                            <dd
                                className={cn(
                                    'mt-1 text-lg font-semibold tabular-nums sm:text-2xl',
                                    key === 'profit' &&
                                        Number(totals.profit) < 0 &&
                                        'text-red-700 dark:text-red-300',
                                )}
                            >
                                <Money
                                    amount={totals[key]}
                                    currency={currency}
                                />
                            </dd>
                            {key === 'profit' && totals.margin !== null && (
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {t('erp.profit.marginOf', {
                                        n: totals.margin,
                                    })}
                                </p>
                            )}
                        </div>
                    ))}
                </dl>

                {(totals.uncosted_seconds ?? 0) > 0 && (
                    <p className="flex items-start gap-2 rounded-xl bg-amber-500/15 px-3 py-2 text-sm text-amber-900 dark:text-amber-200">
                        <TriangleAlert className="mt-0.5 size-4 shrink-0" />
                        {t('erp.profit.uncostedHours', {
                            hours: formatHours(totals.uncosted_seconds ?? 0),
                        })}
                    </p>
                )}

                {rows.length === 0 ? (
                    <Empty
                        title={t('erp.profit.emptyTitle')}
                        text={t('erp.profit.emptyText')}
                    />
                ) : (
                    <>
                        <section className="space-y-3">
                            <h2 className="text-base font-semibold">
                                {t('erp.profit.byProject')}
                            </h2>
                            <DataTable
                                head={[
                                    { label: t('erp.document.project') },
                                    {
                                        label: t('erp.profit.hours'),
                                        numeric: true,
                                    },
                                    ...columns,
                                ]}
                                foot={
                                    <tr>
                                        <Cell>{t('erp.document.total')}</Cell>
                                        <Cell numeric>
                                            {formatHours(totals.seconds)}
                                        </Cell>
                                        {amount(totals.revenue)}
                                        {detailed ? (
                                            <>
                                                {amount(totals.labor)}
                                                {amount(totals.expenses)}
                                                {goods && amount(totals.goods)}
                                            </>
                                        ) : (
                                            amount(totals.cost)
                                        )}
                                        {result(totals)}
                                    </tr>
                                }
                            >
                                {rows.map((row) => (
                                    <tr
                                        key={`${row.project?.id}-${row.client?.id}`}
                                    >
                                        <Cell className="min-w-44">
                                            <span className="flex items-center gap-2 font-medium">
                                                {row.project && (
                                                    <ColorDot
                                                        color={
                                                            row.project
                                                                .color as ColorName
                                                        }
                                                    />
                                                )}
                                                <span dir="auto">
                                                    {row.project?.name ??
                                                        t(
                                                            'erp.profit.noProject',
                                                        )}
                                                </span>
                                            </span>
                                            {row.client && (
                                                <p
                                                    className="text-xs text-muted-foreground"
                                                    dir="auto"
                                                >
                                                    {row.client.name}
                                                </p>
                                            )}
                                        </Cell>
                                        <Cell numeric>
                                            {formatHours(row.seconds)}
                                        </Cell>
                                        {amount(row.revenue)}
                                        {detailed ? (
                                            <>
                                                {amount(row.labor)}
                                                {amount(row.expenses)}
                                                {goods && amount(row.goods)}
                                            </>
                                        ) : (
                                            amount(row.cost)
                                        )}
                                        {result(row)}
                                    </tr>
                                ))}
                            </DataTable>
                        </section>

                        <section className="space-y-3">
                            <h2 className="text-base font-semibold">
                                {t('erp.profit.byClient')}
                            </h2>
                            <DataTable
                                head={[
                                    { label: t('erp.document.client') },
                                    {
                                        label: t('erp.profit.revenue'),
                                        numeric: true,
                                    },
                                    {
                                        label: t('erp.profit.cost'),
                                        numeric: true,
                                    },
                                    ...columns.slice(-3),
                                ]}
                            >
                                {clients.map((row) => (
                                    <tr key={row.client?.id ?? 'none'}>
                                        <Cell className="font-medium">
                                            <span dir="auto">
                                                {row.client?.name ??
                                                    t('erp.profit.noClient')}
                                            </span>
                                        </Cell>
                                        {amount(row.revenue)}
                                        {amount(row.cost)}
                                        {result(row)}
                                    </tr>
                                ))}
                            </DataTable>
                        </section>
                    </>
                )}
            </ErpPage>
        </>
    );
}

Profit.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpProfit', href: profitIndex() },
    ],
};
