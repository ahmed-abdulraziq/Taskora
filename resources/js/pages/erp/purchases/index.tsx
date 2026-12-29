import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Cell,
    DataTable,
    Empty,
    ErpPage,
    Money,
    Pager,
    Pill,
    useErpFormat,
} from '@/components/erp/bits';
import { PurchasePill } from '@/components/erp/stock';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index as erpHome } from '@/routes/erp';
import { create, index as list, show } from '@/routes/erp/purchases';
import type { Paginated, PurchaseRow } from '@/types';

const STATUSES = ['draft', 'ordered', 'received', 'cancelled'] as const;

type Filters = {
    status?: string | null;
    supplier_id?: number | string | null;
    search?: string | null;
};
type Props = {
    purchases: Paginated<PurchaseRow>;
    filters: Filters;
    suppliers: { id: number; name: string }[];
};

/** Purchase orders, newest first. */
export default function Purchases({ purchases, filters, suppliers }: Props) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const [search, setSearch] = useState(filters.search ?? '');
    const filtered = !!(
        filters.status ||
        filters.supplier_id ||
        filters.search
    );
    const apply = (next: Filters) =>
        router.get(
            list.url(),
            Object.fromEntries(
                Object.entries({ ...filters, ...next }).filter(([, v]) => v),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );

    return (
        <>
            <Head title={t('nav.erpPurchases')} />
            <ErpPage
                title={t('nav.erpPurchases')}
                description={t('erp.purchases.description')}
                actions={
                    <Button asChild>
                        <Link href={create()}>
                            <Plus />
                            {t('erp.purchases.new')}
                        </Link>
                    </Button>
                }
            >
                <form
                    onSubmit={(event: FormEvent) => {
                        event.preventDefault();
                        apply({ search: search.trim() });
                    }}
                    className="flex flex-wrap gap-2"
                >
                    <Input
                        type="search"
                        className="w-full sm:w-64"
                        placeholder={t('erp.purchases.search')}
                        aria-label={t('erp.purchases.search')}
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        onBlur={() =>
                            search.trim() !== (filters.search ?? '') &&
                            apply({ search: search.trim() })
                        }
                    />
                    <NativeSelect
                        className="w-auto max-w-48"
                        aria-label={t('erp.purchases.supplier')}
                        value={filters.supplier_id ?? ''}
                        onChange={(e) => apply({ supplier_id: e.target.value })}
                    >
                        <option value="">
                            {t('erp.purchases.allSuppliers')}
                        </option>
                        {suppliers.map((supplier) => (
                            <option key={supplier.id} value={supplier.id}>
                                {supplier.name}
                            </option>
                        ))}
                    </NativeSelect>
                    <NativeSelect
                        className="w-auto"
                        aria-label={t('erp.document.state')}
                        value={filters.status ?? ''}
                        onChange={(e) => apply({ status: e.target.value })}
                    >
                        <option value="">{t('erp.document.allStates')}</option>
                        {STATUSES.map((status) => (
                            <option key={status} value={status}>
                                {t(`erp.purchases.statuses.${status}`)}
                            </option>
                        ))}
                    </NativeSelect>
                </form>
                {purchases.data.length === 0 ? (
                    <Empty
                        title={t(
                            filtered
                                ? 'erp.noMatches'
                                : 'erp.purchases.emptyTitle',
                        )}
                        text={
                            filtered ? undefined : t('erp.purchases.emptyText')
                        }
                    />
                ) : (
                    <DataTable
                        head={[
                            { label: t('erp.document.number') },
                            { label: t('erp.purchases.supplier') },
                            { label: t('erp.document.state') },
                            { label: t('erp.purchases.orderedOn') },
                            { label: t('erp.purchases.expectedOn') },
                            { label: t('erp.document.total'), numeric: true },
                            { label: t('erp.purchases.toPay'), numeric: true },
                        ]}
                    >
                        {purchases.data.map((row) => (
                            <tr key={row.id} className="hover:bg-muted/40">
                                <Cell className="min-w-32">
                                    <Link
                                        href={show({ purchase: row.id })}
                                        className="font-medium hover:underline"
                                    >
                                        <bdi className="whitespace-nowrap">
                                            {row.number ??
                                                t('erp.document.noNumber')}
                                        </bdi>
                                    </Link>
                                    {row.supplier_ref && (
                                        <p className="text-xs text-muted-foreground">
                                            <bdi>{row.supplier_ref}</bdi>
                                        </p>
                                    )}
                                </Cell>
                                <Cell>
                                    <bdi>{row.supplier.name}</bdi>
                                </Cell>
                                <Cell>
                                    <PurchasePill status={row.status} />
                                </Cell>
                                <Cell className="whitespace-nowrap">
                                    {date(row.ordered_on) || '—'}
                                </Cell>
                                <Cell className="whitespace-nowrap">
                                    {date(row.expected_on) || '—'}{' '}
                                    {row.late && (
                                        <Pill tone="warn">
                                            {t('erp.purchases.late')}
                                        </Pill>
                                    )}
                                </Cell>
                                <Cell numeric>
                                    <Money
                                        amount={row.total}
                                        currency={row.currency}
                                    />
                                </Cell>
                                <Cell numeric>
                                    <Money
                                        amount={row.balance}
                                        currency={row.currency}
                                    />
                                </Cell>
                            </tr>
                        ))}
                    </DataTable>
                )}
                <Pager page={purchases} />
            </ErpPage>
        </>
    );
}

Purchases.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpPurchases', href: list() },
    ],
};
