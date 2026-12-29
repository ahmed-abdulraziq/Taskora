import { Head, Link } from '@inertiajs/react';
import { Boxes, Check, Circle, Clock, FileText } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { BilledChart } from '@/components/erp/billed-chart';
import {
    Cell,
    DataTable,
    Empty,
    ErpPage,
    Money,
    Panel,
    Pill,
    StatePill,
    useErpFormat,
} from '@/components/erp/bits';
import { Button } from '@/components/ui/button';
import { useCompany } from '@/hooks/use-company';
import { cn } from '@/lib/utils';
import { index as erpHome, settings as erpSettings } from '@/routes/erp';
import { create, show } from '@/routes/erp/documents';
import { index as expenses } from '@/routes/erp/expenses';
import { index as items } from '@/routes/erp/items';
import { index as profit } from '@/routes/erp/profit';
import { index as purchases } from '@/routes/erp/purchases';
import { index as quotes } from '@/routes/erp/quotes';
import { index as rates } from '@/routes/erp/rates';
import { builder, index as statements } from '@/routes/erp/statements';
import { index as stockIndex } from '@/routes/erp/stock';
import { index as suppliers } from '@/routes/erp/suppliers';
import type { Amount, ErpDocumentRow, ProfitReport } from '@/types';

const MONTH_LINES = ['revenue', 'labor', 'expenses', 'goods'] as const;

type Overview = {
    currency: string;
    outstanding: Amount;
    outstanding_count: number;
    overdue: Amount;
    overdue_count: number;
    quotes_open: Amount;
    quotes_open_count: number;
    expenses_waiting: Amount;
    expenses_waiting_count: number;
    month: ProfitReport['totals'] | null;
    stock: {
        low: number;
        value: Amount;
        owed: Amount;
        coming: number;
    } | null;
    months: { month: string; billed: Amount; collected: Amount }[];
    recent: ErpDocumentRow[];
    setup: {
        legal: boolean;
        items: boolean;
        rates: boolean;
        document: boolean;
    };
};

/** The ERP's own dashboard: who owes what, and what waits for someone. */
export default function ErpHome({ overview }: { overview: Overview }) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const { company } = useCompany();
    const { currency, month, setup, stock } = overview;
    const canSettings = company?.permissions.some(
        (p) => p === 'company.update' || p === 'erp.finance',
    );
    const steps = [
        { key: 'legal', done: setup.legal, href: erpSettings() },
        { key: 'items', done: setup.items, href: items() },
        { key: 'rates', done: setup.rates, href: rates() },
        {
            key: 'document',
            done: setup.document,
            href: create(undefined, { query: { type: 'quote' } }),
        },
    ].filter((step) => step.key !== 'legal' || canSettings);
    const ready = steps.every((step) => step.done);
    const tiles = [
        { key: 'outstanding', href: statements(), alert: false },
        {
            key: 'overdue',
            href: statements(),
            alert: overview.overdue_count > 0,
        },
        { key: 'quotes_open', href: quotes(), alert: false },
        { key: 'expenses_waiting', href: expenses(), alert: false },
    ] as const;

    return (
        <>
            <Head title={t('nav.sectionErp')} />
            <ErpPage
                title={t('erp.overview.title')}
                description={t('erp.overview.description')}
                actions={
                    <>
                        <Button variant="outline" asChild>
                            <Link href={builder()}>
                                <Clock />
                                {t('erp.statements.fromHours')}
                            </Link>
                        </Button>
                        <Button asChild>
                            <Link
                                href={create(undefined, {
                                    query: { type: 'quote' },
                                })}
                            >
                                <FileText />
                                {t('erp.quotes.new')}
                            </Link>
                        </Button>
                    </>
                }
            >
                {!ready && (
                    <Panel title={t('erp.setup.title')}>
                        <ol className="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                            {steps.map((step) => (
                                <li key={step.key}>
                                    <Link
                                        href={step.href}
                                        className="flex h-full items-start gap-2.5 rounded-xl border p-3 text-sm hover:bg-muted/50"
                                    >
                                        {step.done ? (
                                            <Check
                                                className="mt-0.5 size-4 shrink-0 text-emerald-600"
                                                aria-label={t('erp.setup.done')}
                                            />
                                        ) : (
                                            <Circle className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                                        )}
                                        <span>
                                            <span
                                                className={cn(
                                                    'block font-medium',
                                                    step.done &&
                                                        'text-muted-foreground',
                                                )}
                                            >
                                                {t(`erp.setup.${step.key}`)}
                                            </span>
                                            <span className="text-xs text-muted-foreground">
                                                {t(`erp.setup.${step.key}Help`)}
                                            </span>
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ol>
                    </Panel>
                )}

                <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
                    {tiles.map((tile) => (
                        <Link
                            key={tile.key}
                            href={tile.href}
                            className="rounded-2xl border bg-card p-4 hover:bg-muted/40"
                        >
                            <p className="text-sm text-muted-foreground">
                                {t(`erp.overview.${tile.key}`)}
                            </p>
                            <p
                                className={cn(
                                    'mt-1 text-lg font-semibold sm:text-2xl',
                                    tile.alert &&
                                        'text-red-700 dark:text-red-300',
                                )}
                            >
                                <Money
                                    amount={overview[tile.key]}
                                    currency={currency}
                                    className="whitespace-normal"
                                />
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {t(`erp.overview.${tile.key}_count`, {
                                    n: overview[`${tile.key}_count`],
                                })}
                            </p>
                        </Link>
                    ))}
                </div>

                {stock && (
                    <p className="flex flex-wrap items-center gap-x-5 gap-y-1 rounded-2xl border bg-card px-4 py-3 text-sm">
                        <Link
                            href={stockIndex()}
                            className="flex items-center gap-2 font-medium hover:underline"
                        >
                            <Boxes className="size-4 text-primary" />
                            {t('erp.stock.value')}{' '}
                            <Money amount={stock.value} currency={currency} />
                        </Link>
                        {stock.low > 0 && (
                            <Link href={stockIndex()}>
                                <Pill tone="warn">
                                    {t('erp.stock.lowCount', { n: stock.low })}
                                </Pill>
                            </Link>
                        )}
                        <Link
                            href={suppliers()}
                            className="text-muted-foreground hover:underline"
                        >
                            {t('erp.suppliers.owed')}{' '}
                            <Money amount={stock.owed} currency={currency} />
                        </Link>
                        {stock.coming > 0 && (
                            <Link
                                href={purchases()}
                                className="text-muted-foreground hover:underline"
                            >
                                {t('erp.purchases.coming', { n: stock.coming })}
                            </Link>
                        )}
                    </p>
                )}

                <div
                    className={cn(
                        'grid grid-cols-1 gap-4',
                        month && 'lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]',
                    )}
                >
                    <Panel title={t('erp.overview.chart')}>
                        <BilledChart
                            months={overview.months}
                            currency={currency}
                        />
                    </Panel>
                    {month && (
                        <Panel
                            title={t('erp.overview.thisMonth')}
                            action={
                                <Link
                                    href={profit()}
                                    className="text-sm text-primary hover:underline"
                                >
                                    {t('erp.overview.details')}
                                </Link>
                            }
                        >
                            <dl className="grid gap-3 text-sm">
                                {MONTH_LINES.filter(
                                    (key) =>
                                        key !== 'goods' ||
                                        Number(month.goods) !== 0,
                                ).map((key) => (
                                    <div
                                        key={key}
                                        className="flex justify-between gap-3"
                                    >
                                        <dt className="text-muted-foreground">
                                            {t(`erp.profit.${key}`)}
                                        </dt>
                                        <dd>
                                            <Money
                                                amount={month[key] ?? 0}
                                                currency={currency}
                                            />
                                        </dd>
                                    </div>
                                ))}
                                <div className="flex justify-between gap-3 border-t pt-3 text-base font-semibold">
                                    <dt>{t('erp.profit.profit')}</dt>
                                    <dd>
                                        <Money
                                            amount={month.profit}
                                            currency={currency}
                                        />
                                    </dd>
                                </div>
                                {(month.uncosted_seconds ?? 0) > 0 && (
                                    <p className="text-xs text-muted-foreground">
                                        {t('erp.profit.uncosted')}
                                    </p>
                                )}
                            </dl>
                        </Panel>
                    )}
                </div>

                <section className="space-y-3">
                    <h2 className="text-base font-semibold">
                        {t('erp.overview.recent')}
                    </h2>
                    {overview.recent.length === 0 ? (
                        <Empty
                            title={t('erp.overview.emptyTitle')}
                            text={t('erp.overview.emptyText')}
                        />
                    ) : (
                        <DataTable
                            head={[
                                { label: t('erp.document.number') },
                                { label: t('erp.document.client') },
                                { label: t('erp.document.state') },
                                { label: t('erp.document.issuedOn') },
                                {
                                    label: t('erp.document.total'),
                                    numeric: true,
                                },
                            ]}
                        >
                            {overview.recent.map((row) => (
                                <tr key={row.id} className="hover:bg-muted/40">
                                    <Cell>
                                        <Link
                                            href={show({ document: row.id })}
                                            className="font-medium hover:underline"
                                        >
                                            {t(`erp.types.${row.type}`)}{' '}
                                            <bdi className="whitespace-nowrap">
                                                {row.number ??
                                                    t('erp.states.draft')}
                                            </bdi>
                                        </Link>
                                    </Cell>
                                    <Cell>
                                        <span dir="auto">
                                            {row.client?.name ?? '—'}
                                        </span>
                                    </Cell>
                                    <Cell>
                                        <StatePill state={row.state} />
                                    </Cell>
                                    <Cell className="whitespace-nowrap">
                                        {date(row.issued_on) || '—'}
                                    </Cell>
                                    <Cell numeric>
                                        <Money
                                            amount={row.total}
                                            currency={row.currency}
                                        />
                                    </Cell>
                                </tr>
                            ))}
                        </DataTable>
                    )}
                </section>
            </ErpPage>
        </>
    );
}

ErpHome.layout = {
    breadcrumbs: [{ title: 'nav.sectionErp', href: erpHome() }],
};
