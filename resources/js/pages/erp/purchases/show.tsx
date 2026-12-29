import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Download,
    PackageCheck,
    Pencil,
    Send,
    Trash2,
    Undo2,
    Wallet,
} from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Cell,
    DataTable,
    ErpPage,
    Facts,
    Field,
    Money,
    Panel,
    Pill,
    useErpFormat,
} from '@/components/erp/bits';
import { ACT, confirmDelete, FormDialog, KEEP } from '@/components/erp/dialogs';
import { Total } from '@/components/erp/paper';
import { PaymentDialog } from '@/components/erp/payment-dialog';
import { MovementTable, PurchasePill, Quantity } from '@/components/erp/stock';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { trimNumber } from '@/lib/erp';
import { index as erpHome } from '@/routes/erp';
import {
    cancel,
    close as closePurchase,
    destroy,
    edit,
    index as purchasesIndex,
    order,
    pdf,
    receive,
    reopen,
    sendBack,
} from '@/routes/erp/purchases';
import {
    destroy as destroyPayment,
    store as storePayment,
} from '@/routes/erp/purchases/payments';
import type { Purchase } from '@/types';

type OpenDialog = 'receive' | 'back' | 'payment' | null;

/** One purchase: what was ordered, what came, and what's left to pay. */
export default function ShowPurchase({
    purchase,
    today,
}: {
    purchase: Purchase;
    today: string;
}) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const [dialog, setDialog] = useState<OpenDialog>(null);
    const params = { purchase: purchase.id };
    const { currency, status } = purchase;
    const draft = status === 'draft';
    const counts = status === 'ordered' || status === 'received';
    const came = purchase.lines.some((line) => Number(line.received) > 0);
    const untouched =
        purchase.movements.length === 0 && purchase.payments.length === 0;
    const title = purchase.number
        ? t('erp.purchases.titleOf', { number: purchase.number })
        : t('erp.purchases.draftOf', { n: purchase.id });
    const balance = Number(purchase.balance);

    const act = (url: string, question?: string) => {
        if (!question || window.confirm(question)) {
            router.post(url, {}, ACT);
        }
    };

    return (
        <>
            <Head title={title} />
            <ErpPage
                title={title}
                description={
                    <span className="flex flex-wrap items-center gap-2">
                        <PurchasePill status={status} />
                        {purchase.late && (
                            <Pill tone="warn">{t('erp.purchases.late')}</Pill>
                        )}
                        <span>
                            <Facts
                                of={[
                                    purchase.supplier.name,
                                    purchase.supplier_ref,
                                    purchase.ordered_on &&
                                        t('erp.purchases.orderedAt', {
                                            date: date(purchase.ordered_on),
                                        }),
                                    purchase.expected_on &&
                                        t('erp.purchases.expectedAt', {
                                            date: date(purchase.expected_on),
                                        }),
                                ]}
                            />
                        </span>
                    </span>
                }
                actions={
                    <>
                        <Button variant="outline" asChild>
                            <a href={pdf.url(params)}>
                                <Download />
                                PDF
                            </a>
                        </Button>
                        {draft && (
                            <>
                                <Button variant="outline" asChild>
                                    <Link href={edit(params)}>
                                        <Pencil />
                                        {t('erp.document.edit')}
                                    </Link>
                                </Button>
                                <Button
                                    disabled={purchase.lines.length === 0}
                                    onClick={() =>
                                        act(
                                            order.url(params),
                                            t('erp.purchases.confirmOrder'),
                                        )
                                    }
                                >
                                    <Send />
                                    {t('erp.purchases.order')}
                                </Button>
                            </>
                        )}
                        {counts && balance > 0 && (
                            <Button
                                variant="outline"
                                onClick={() => setDialog('payment')}
                            >
                                <Wallet />
                                {t('erp.payments.record')}
                            </Button>
                        )}
                        {status === 'ordered' && (
                            <Button onClick={() => setDialog('receive')}>
                                <PackageCheck />
                                {t('erp.purchases.receive')}
                            </Button>
                        )}
                    </>
                }
            >
                <DataTable
                    head={[
                        { label: t('erp.items.name') },
                        { label: t('erp.document.quantity'), numeric: true },
                        ...(counts
                            ? [
                                  {
                                      label: t('erp.purchases.receivedQty'),
                                      numeric: true,
                                  },
                              ]
                            : []),
                        { label: t('erp.document.unitPrice'), numeric: true },
                        ...(counts
                            ? [
                                  {
                                      label: t('erp.purchases.landed'),
                                      numeric: true,
                                  },
                              ]
                            : []),
                        { label: t('erp.document.total'), numeric: true },
                    ]}
                >
                    {purchase.lines.map((line) => (
                        <tr key={line.id}>
                            <Cell className="min-w-40 font-medium">
                                <bdi>{line.description}</bdi>
                            </Cell>
                            <Cell numeric>
                                <Quantity n={line.quantity} unit={line.unit} />
                            </Cell>
                            {counts && (
                                <Cell numeric>
                                    <Quantity n={line.received} />
                                </Cell>
                            )}
                            <Cell numeric>
                                <Money
                                    amount={line.unit_price}
                                    currency={currency}
                                />
                            </Cell>
                            {counts && (
                                <Cell numeric>
                                    <Money
                                        amount={line.unit_cost ?? 0}
                                        currency={currency}
                                    />
                                </Cell>
                            )}
                            <Cell numeric>
                                <Money amount={line.net} currency={currency} />
                            </Cell>
                        </tr>
                    ))}
                </DataTable>

                <div className="grid gap-4 lg:grid-cols-2">
                    <Panel title={t('erp.purchases.totals')}>
                        <dl className="space-y-2 text-sm">
                            <Total
                                label={t('erp.document.subtotal')}
                                amount={purchase.subtotal}
                                currency={currency}
                            />
                            <Total
                                label={t('erp.document.tax')}
                                amount={purchase.tax_total}
                                currency={currency}
                            />
                            {Number(purchase.extra_costs) > 0 && (
                                <Total
                                    label={t('erp.purchases.extra')}
                                    amount={purchase.extra_costs}
                                    currency={currency}
                                />
                            )}
                            <Total
                                label={t('erp.document.total')}
                                amount={purchase.total}
                                currency={currency}
                                strong
                            />
                            {counts && (
                                <Total
                                    label={t(
                                        balance < 0
                                            ? 'erp.purchases.owedBack'
                                            : 'erp.purchases.toPay',
                                    )}
                                    amount={Math.abs(balance)}
                                    currency={currency}
                                    strong
                                />
                            )}
                        </dl>
                        {purchase.note && (
                            <p
                                dir="auto"
                                className="mt-4 border-t pt-3 text-sm whitespace-pre-line"
                            >
                                {purchase.note}
                            </p>
                        )}
                    </Panel>
                    {counts && (
                        <Panel title={t('erp.payments.title')}>
                            {purchase.payments.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    {t('erp.payments.none')}
                                </p>
                            ) : (
                                <ul className="divide-y text-sm">
                                    {purchase.payments.map((payment) => (
                                        <li
                                            key={payment.id}
                                            className="flex items-center gap-2 py-2"
                                        >
                                            <span className="me-auto">
                                                <Money
                                                    amount={payment.amount}
                                                    currency={currency}
                                                    className="font-medium"
                                                />
                                                <span className="block text-xs text-muted-foreground">
                                                    <Facts
                                                        of={[
                                                            date(
                                                                payment.paid_on,
                                                            ),
                                                            t(
                                                                `erp.payments.methods.${payment.method}`,
                                                            ),
                                                            payment.reference,
                                                        ]}
                                                    />
                                                </span>
                                            </span>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                className="size-8"
                                                aria-label={t(
                                                    'erp.payments.remove',
                                                )}
                                                onClick={() =>
                                                    confirmDelete(
                                                        t(
                                                            'erp.payments.confirmRemove',
                                                        ),
                                                        destroyPayment.url({
                                                            ...params,
                                                            payment: payment.id,
                                                        }),
                                                    )
                                                }
                                            >
                                                <Trash2 />
                                            </Button>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Panel>
                    )}
                </div>

                {purchase.movements.length > 0 && (
                    <section className="space-y-3">
                        <h2 className="text-base font-semibold">
                            {t('erp.stock.movements')}
                        </h2>
                        <MovementTable
                            movements={purchase.movements}
                            currency={currency}
                        />
                    </section>
                )}

                <div className="flex flex-wrap gap-2">
                    {counts && came && (
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() => setDialog('back')}
                        >
                            <Undo2 />
                            {t('erp.purchases.sendBack')}
                        </Button>
                    )}
                    {status === 'ordered' && came && (
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                act(
                                    closePurchase.url(params),
                                    t('erp.purchases.confirmClose'),
                                )
                            }
                        >
                            {t('erp.purchases.close')}
                        </Button>
                    )}
                    {status === 'ordered' && untouched && (
                        <>
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => act(reopen.url(params))}
                            >
                                {t('erp.purchases.reopen')}
                            </Button>
                            <Button
                                size="sm"
                                variant="ghost"
                                className="text-destructive"
                                onClick={() =>
                                    act(
                                        cancel.url(params),
                                        t('erp.purchases.confirmCancel'),
                                    )
                                }
                            >
                                {t('erp.purchases.cancel')}
                            </Button>
                        </>
                    )}
                    {draft && purchase.number === null && (
                        <Button
                            size="sm"
                            variant="ghost"
                            className="text-destructive"
                            onClick={() =>
                                confirmDelete(
                                    t('erp.purchases.confirmDelete'),
                                    destroy.url(params),
                                )
                            }
                        >
                            <Trash2 />
                            {t('erp.payroll.delete')}
                        </Button>
                    )}
                </div>
            </ErpPage>
            {(dialog === 'receive' || dialog === 'back') && (
                <GoodsDialog
                    purchase={purchase}
                    back={dialog === 'back'}
                    today={today}
                    onClose={() => setDialog(null)}
                />
            )}
            {dialog === 'payment' && (
                <PaymentDialog
                    url={storePayment.url(params)}
                    amount={purchase.balance}
                    currency={currency}
                    help={t('erp.purchases.payHelp')}
                    onClose={() => setDialog(null)}
                />
            )}
        </>
    );
}

/** What came, starting from all that's left, or what goes back. */
function GoodsDialog({
    purchase,
    back,
    today,
    onClose,
}: {
    purchase: Purchase;
    back: boolean;
    today: string;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const rows = purchase.lines
        .map((line) => ({
            line,
            most: back
                ? Number(line.received)
                : Number(line.quantity) - Number(line.received),
        }))
        .filter((row) => row.most > 0);
    const most = (n: number) => trimNumber(n.toFixed(4));
    const form = useForm({
        day: today,
        note: '',
        lines: rows.map((row) => ({
            id: row.line.id,
            quantity: back ? '0' : most(row.most),
        })),
    });
    const errors = form.errors as Partial<Record<string, string>>;

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t(back ? 'erp.purchases.sendBack' : 'erp.purchases.receive')}
            description={t(
                back
                    ? 'erp.purchases.sendBackHelp'
                    : 'erp.purchases.receiveHelp',
            )}
            processing={form.processing}
            onSubmit={() =>
                form.post(
                    (back ? sendBack : receive).url({ purchase: purchase.id }),
                    { ...KEEP, onSuccess: onClose },
                )
            }
            error={errors.lines ?? errors.purchase ?? errors.quantity}
        >
            <ul className="divide-y">
                {rows.map(({ line, most: limit }, i) => (
                    <li key={line.id} className="py-2">
                        <Field
                            id={`goods-${line.id}`}
                            label={line.description}
                            hint={t(
                                back
                                    ? 'erp.purchases.upToBack'
                                    : 'erp.purchases.upToCome',
                                { n: most(limit) },
                            )}
                            error={errors[`lines.${i}.quantity`]}
                        >
                            <Input
                                id={`goods-${line.id}`}
                                inputMode="decimal"
                                dir="ltr"
                                required
                                value={form.data.lines[i].quantity}
                                onChange={(e) =>
                                    form.setData(
                                        'lines',
                                        form.data.lines.map((one, j) =>
                                            j === i
                                                ? {
                                                      ...one,
                                                      quantity: e.target.value,
                                                  }
                                                : one,
                                        ),
                                    )
                                }
                            />
                        </Field>
                    </li>
                ))}
            </ul>
            <div className="grid grid-cols-2 gap-4">
                <Field
                    id="goods-day"
                    label={t('erp.stock.day')}
                    error={errors.day}
                >
                    <Input
                        id="goods-day"
                        type="date"
                        required
                        max={today}
                        value={form.data.day}
                        onChange={(e) => form.setData('day', e.target.value)}
                    />
                </Field>
                <Field
                    id="goods-note"
                    label={t('erp.contracts.note')}
                    error={errors.note}
                >
                    <Input
                        id="goods-note"
                        dir="auto"
                        maxLength={500}
                        value={form.data.note}
                        onChange={(e) => form.setData('note', e.target.value)}
                    />
                </Field>
            </div>
        </FormDialog>
    );
}

ShowPurchase.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpPurchases', href: purchasesIndex() },
    ],
};
