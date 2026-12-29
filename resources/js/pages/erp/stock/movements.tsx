import { Head, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Empty, ErpPage, Pager } from '@/components/erp/bits';
import { MovementTable } from '@/components/erp/stock';
import { NativeSelect } from '@/components/native-select';
import { index as erpHome } from '@/routes/erp';
import { index as stockIndex, movements as list } from '@/routes/erp/stock';
import type { Paginated, StockMovement } from '@/types';

const REASONS = [
    'opening',
    'received',
    'returned',
    'sold',
    'unsold',
    'counted',
    'damaged',
    'used',
] as const;

type Filters = { item_id?: number | string | null; reason?: string | null };
type Props = {
    movements: Paginated<StockMovement>;
    filters: Filters;
    items: { id: number; name: string }[];
    currency: string;
};

/** Everything that came into stock or left it, newest first. */
export default function Movements({
    movements,
    filters,
    items,
    currency,
}: Props) {
    const { t } = useTranslation();
    const filtered = !!(filters.item_id || filters.reason);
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
            <Head title={t('erp.stock.movements')} />
            <ErpPage
                title={t('erp.stock.movements')}
                description={t('erp.stock.movementsHelp')}
            >
                <div className="flex flex-wrap gap-2">
                    <NativeSelect
                        className="w-auto max-w-56"
                        aria-label={t('erp.items.name')}
                        value={filters.item_id ?? ''}
                        onChange={(e) => apply({ item_id: e.target.value })}
                    >
                        <option value="">{t('erp.stock.allItems')}</option>
                        {items.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
                            </option>
                        ))}
                    </NativeSelect>
                    <NativeSelect
                        className="w-auto"
                        aria-label={t('erp.stock.reason')}
                        value={filters.reason ?? ''}
                        onChange={(e) => apply({ reason: e.target.value })}
                    >
                        <option value="">{t('erp.stock.allReasons')}</option>
                        {REASONS.map((reason) => (
                            <option key={reason} value={reason}>
                                {t(`erp.stock.reasons.${reason}`)}
                            </option>
                        ))}
                    </NativeSelect>
                </div>
                {movements.data.length === 0 ? (
                    <Empty
                        title={t(
                            filtered
                                ? 'erp.noMatches'
                                : 'erp.stock.noMovements',
                        )}
                    />
                ) : (
                    <MovementTable
                        movements={movements.data}
                        currency={currency}
                    />
                )}
                <Pager page={movements} />
            </ErpPage>
        </>
    );
}

Movements.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpStock', href: stockIndex() },
        { title: 'erp.stock.movements', href: list() },
    ],
};
