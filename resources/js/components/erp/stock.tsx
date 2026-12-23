import { Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import {
    Cell,
    DataTable,
    Facts,
    Money,
    Pill,
    useErpFormat,
} from '@/components/erp/bits';
import { trimNumber } from '@/lib/erp';
import { cn } from '@/lib/utils';
import { show as showDocument } from '@/routes/erp/documents';
import { show as showPurchase } from '@/routes/erp/purchases';
import type { PurchaseStatus, StockMovement, StockReason } from '@/types';

const REASON_TONES: Record<
    StockReason,
    'neutral' | 'info' | 'good' | 'warn' | 'bad'
> = {
    opening: 'neutral',
    received: 'good',
    returned: 'warn',
    sold: 'info',
    unsold: 'neutral',
    counted: 'neutral',
    damaged: 'bad',
    used: 'info',
};

const STATUS_TONES: Record<PurchaseStatus, 'neutral' | 'info' | 'good'> = {
    draft: 'neutral',
    ordered: 'info',
    received: 'good',
    cancelled: 'neutral',
};

export function PurchasePill({ status }: { status: PurchaseStatus }) {
    const { t } = useTranslation();

    return (
        <Pill tone={STATUS_TONES[status]}>
            {t(`erp.purchases.statuses.${status}`)}
        </Pill>
    );
}

/** A quantity with its unit, in one piece inside Arabic text. */
export function Quantity({
    n,
    unit,
    signed = false,
}: {
    n: string;
    unit?: string | null;
    /** With a plus for what came in. */
    signed?: boolean;
}) {
    const plain = trimNumber(n);

    return (
        <span className="whitespace-nowrap tabular-nums">
            <bdi dir="ltr">{signed && Number(n) > 0 ? `+${plain}` : plain}</bdi>
            {unit && (
                <>
                    {' '}
                    <bdi className="text-xs text-muted-foreground">{unit}</bdi>
                </>
            )}
        </span>
    );
}

/** What came in and left, newest first unless the caller orders it. */
export function MovementTable({
    movements,
    currency,
}: {
    movements: StockMovement[];
    currency: string;
}) {
    const { t } = useTranslation();
    const { date } = useErpFormat();

    return (
        <DataTable
            head={[
                { label: t('erp.stock.day') },
                { label: t('erp.items.name') },
                { label: t('erp.stock.reason') },
                { label: t('erp.document.quantity'), numeric: true },
                { label: t('erp.stock.worth'), numeric: true },
                { label: t('erp.stock.after'), numeric: true },
            ]}
        >
            {movements.map((it) => (
                <tr key={it.id}>
                    <Cell className="whitespace-nowrap">{date(it.day)}</Cell>
                    <Cell className="min-w-40">
                        <bdi className="font-medium">{it.item.name}</bdi>
                        <p className="text-xs text-muted-foreground">
                            <Facts of={[it.project?.name, it.note, it.by]} />
                        </p>
                    </Cell>
                    <Cell className="whitespace-nowrap">
                        <Pill tone={REASON_TONES[it.reason]}>
                            {t(`erp.stock.reasons.${it.reason}`)}
                        </Pill>{' '}
                        {it.document && (
                            <Link
                                href={showDocument({
                                    document: it.document.id,
                                })}
                                className="text-xs hover:underline"
                            >
                                <bdi>{it.document.number}</bdi>
                            </Link>
                        )}
                        {it.purchase && (
                            <Link
                                href={showPurchase({
                                    purchase: it.purchase.id,
                                })}
                                className="text-xs hover:underline"
                            >
                                <bdi>{it.purchase.number}</bdi>
                            </Link>
                        )}
                    </Cell>
                    <Cell
                        numeric
                        className={cn(
                            'font-medium',
                            Number(it.quantity) > 0 &&
                                'text-emerald-700 dark:text-emerald-300',
                        )}
                    >
                        <Quantity n={it.quantity} unit={it.item.unit} signed />
                    </Cell>
                    <Cell numeric>
                        <Money amount={it.value} currency={currency} />
                    </Cell>
                    <Cell numeric>
                        <Quantity n={it.on_hand} />
                    </Cell>
                </tr>
            ))}
        </DataTable>
    );
}
