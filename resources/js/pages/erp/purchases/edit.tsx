import { Head, Link, useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Empty, ErpPage, Field, Money, Panel } from '@/components/erp/bits';
import { Total } from '@/components/erp/paper';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { round2, trimNumber } from '@/lib/erp';
import { index as erpHome } from '@/routes/erp';
import {
    index as purchasesIndex,
    show,
    store,
    update,
} from '@/routes/erp/purchases';
import { index as stockIndex } from '@/routes/erp/stock';
import { index as suppliersIndex } from '@/routes/erp/suppliers';
import type { ErpSettings, Purchase, StockItem } from '@/types';

const DAYS = ['ordered_on', 'expected_on'] as const;

type Props = {
    purchase: Purchase | null;
    supplierId: number | null;
    /** Start from the products running low. */
    fromLow: boolean;
    suppliers: { id: number; name: string }[];
    items: StockItem[];
    settings: ErpSettings;
};

type Line = {
    item_id: number;
    quantity: string;
    unit_price: string;
    tax_rate: string;
};

/** Writes a draft purchase: from whom, what, and at what price. */
export default function EditPurchase({
    purchase,
    supplierId,
    fromLow,
    suppliers,
    items,
    settings,
}: Props) {
    const { t } = useTranslation();
    const { currency } = settings;
    const lineOf = (item: StockItem): Line => ({
        item_id: item.id,
        quantity: '',
        // What it cost so far is a start; the supplier's price replaces it.
        unit_price: item.unit_cost
            ? String(round2(Number(item.unit_cost)))
            : '',
        tax_rate: trimNumber(settings.tax_rate),
    });
    const form = useForm({
        supplier_id: String(supplierId ?? ''),
        supplier_ref: purchase?.supplier_ref ?? '',
        ordered_on: purchase?.ordered_on ?? '',
        expected_on: purchase?.expected_on ?? '',
        extra_costs: purchase ? trimNumber(purchase.extra_costs) : '0',
        note: purchase?.note ?? '',
        lines: purchase
            ? purchase.lines.map((line): Line => ({
                  item_id: line.item_id,
                  quantity: trimNumber(line.quantity),
                  unit_price: line.unit_price,
                  tax_rate: trimNumber(line.tax_rate),
              }))
            : fromLow
              ? items.filter((item) => item.low).map(lineOf)
              : ([] as Line[]),
    });
    const { data, setData } = form;
    const errors = form.errors as Partial<Record<string, string>>;
    const net = (line: Line) =>
        round2((Number(line.quantity) || 0) * (Number(line.unit_price) || 0));
    const subtotal = round2(data.lines.reduce((sum, l) => sum + net(l), 0));
    const tax = round2(
        data.lines.reduce(
            (sum, l) =>
                sum + round2((net(l) * (Number(l.tax_rate) || 0)) / 100),
            0,
        ),
    );
    const title = t(purchase ? 'erp.purchases.edit' : 'erp.purchases.new');

    const setLine = (row: number, change: Partial<Line>) =>
        setData(
            'lines',
            data.lines.map((line, i) =>
                i === row ? { ...line, ...change } : line,
            ),
        );

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (purchase) {
            form.put(update.url({ purchase: purchase.id }));
        } else {
            form.post(store.url());
        }
    };

    if (suppliers.length === 0 || items.length === 0) {
        const missing = suppliers.length === 0 ? 'Supplier' : 'Items';

        return (
            <>
                <Head title={title} />
                <ErpPage title={title}>
                    <Empty
                        title={t(`erp.purchases.no${missing}`)}
                        action={
                            <Button asChild>
                                <Link
                                    href={
                                        suppliers.length === 0
                                            ? suppliersIndex()
                                            : stockIndex()
                                    }
                                >
                                    {t(
                                        suppliers.length === 0
                                            ? 'erp.suppliers.add'
                                            : 'nav.erpStock',
                                    )}
                                </Link>
                            </Button>
                        }
                    />
                </ErpPage>
            </>
        );
    }

    return (
        <>
            <Head title={title} />
            <ErpPage title={title} description={t('erp.purchases.editHelp')}>
                <form onSubmit={submit} className="grid gap-4">
                    <Panel>
                        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                            <Field
                                id="pu-supplier"
                                label={t('erp.purchases.supplier')}
                                error={errors.supplier_id}
                            >
                                <NativeSelect
                                    id="pu-supplier"
                                    required
                                    value={data.supplier_id}
                                    onChange={(e) =>
                                        setData('supplier_id', e.target.value)
                                    }
                                >
                                    <option value="" disabled>
                                        {t('erp.pick')}
                                    </option>
                                    {suppliers.map((supplier) => (
                                        <option
                                            key={supplier.id}
                                            value={supplier.id}
                                        >
                                            {supplier.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                            <Field
                                id="pu-ref"
                                label={t('erp.purchases.supplierRef')}
                                error={errors.supplier_ref}
                            >
                                <Input
                                    id="pu-ref"
                                    dir="ltr"
                                    maxLength={60}
                                    value={data.supplier_ref}
                                    onChange={(e) =>
                                        setData('supplier_ref', e.target.value)
                                    }
                                />
                            </Field>
                            {DAYS.map((name) => (
                                <Field
                                    key={name}
                                    id={`pu-${name}`}
                                    label={t(
                                        name === 'ordered_on'
                                            ? 'erp.purchases.orderedOn'
                                            : 'erp.purchases.expectedOn',
                                    )}
                                    hint={
                                        name === 'ordered_on'
                                            ? t('erp.purchases.orderedOnHint')
                                            : undefined
                                    }
                                    error={errors[name]}
                                >
                                    <Input
                                        id={`pu-${name}`}
                                        type="date"
                                        value={data[name]}
                                        onChange={(e) =>
                                            setData(name, e.target.value)
                                        }
                                    />
                                </Field>
                            ))}
                        </div>
                    </Panel>

                    <Panel title={t('erp.purchases.products')}>
                        <div className="divide-y">
                            {data.lines.map((line, i) => {
                                const item = items.find(
                                    (one) => one.id === line.item_id,
                                );
                                const problem = (field: string) =>
                                    errors[`lines.${i}.${field}`];

                                return (
                                    <div
                                        key={i}
                                        className="grid grid-cols-12 items-start gap-x-3 gap-y-2 py-3 first:pt-0"
                                    >
                                        <div className="col-span-12 self-center lg:col-span-4">
                                            <bdi className="font-medium">
                                                {item?.name ??
                                                    purchase?.lines.find(
                                                        (one) =>
                                                            one.item_id ===
                                                            line.item_id,
                                                    )?.description}
                                            </bdi>
                                            {item && (
                                                <p className="text-xs text-muted-foreground">
                                                    {t('erp.stock.leftOf', {
                                                        n: trimNumber(
                                                            item.on_hand,
                                                        ),
                                                    })}
                                                </p>
                                            )}
                                            <InputError
                                                message={problem('item_id')}
                                            />
                                        </div>
                                        <Field
                                            id={`pu-q-${i}`}
                                            label={t('erp.document.quantity')}
                                            error={problem('quantity')}
                                            className="col-span-4 lg:col-span-2"
                                        >
                                            <Input
                                                id={`pu-q-${i}`}
                                                inputMode="decimal"
                                                dir="ltr"
                                                required
                                                value={line.quantity}
                                                onChange={(e) =>
                                                    setLine(i, {
                                                        quantity:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </Field>
                                        <Field
                                            id={`pu-p-${i}`}
                                            label={t('erp.document.unitPrice')}
                                            error={problem('unit_price')}
                                            className="col-span-4 lg:col-span-2"
                                        >
                                            <Input
                                                id={`pu-p-${i}`}
                                                inputMode="decimal"
                                                dir="ltr"
                                                required
                                                value={line.unit_price}
                                                onChange={(e) =>
                                                    setLine(i, {
                                                        unit_price:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </Field>
                                        <Field
                                            id={`pu-t-${i}`}
                                            label={t('erp.document.taxPercent')}
                                            error={problem('tax_rate')}
                                            className="col-span-4 lg:col-span-1"
                                        >
                                            <Input
                                                id={`pu-t-${i}`}
                                                inputMode="decimal"
                                                dir="ltr"
                                                value={line.tax_rate}
                                                onChange={(e) =>
                                                    setLine(i, {
                                                        tax_rate:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </Field>
                                        <div className="col-span-12 flex items-center justify-end gap-1 lg:col-span-3 lg:pt-6">
                                            <Money
                                                amount={net(line)}
                                                currency={currency}
                                                className="text-sm font-medium"
                                            />
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                className="size-8 text-destructive"
                                                aria-label={t(
                                                    'erp.document.removeLine',
                                                )}
                                                onClick={() =>
                                                    setData(
                                                        'lines',
                                                        data.lines.filter(
                                                            (_, j) => j !== i,
                                                        ),
                                                    )
                                                }
                                            >
                                                <Trash2 />
                                            </Button>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                        {data.lines.length === 0 && (
                            <p className="py-4 text-sm text-muted-foreground">
                                {t('erp.purchases.noLines')}
                            </p>
                        )}
                        <NativeSelect
                            className="mt-3 w-auto max-w-full"
                            aria-label={t('erp.purchases.addProduct')}
                            value=""
                            onChange={(e) => {
                                const item = items.find(
                                    (one) => one.id === Number(e.target.value),
                                );

                                if (item) {
                                    setData('lines', [
                                        ...data.lines,
                                        lineOf(item),
                                    ]);
                                }
                            }}
                        >
                            <option value="">
                                {t('erp.purchases.addProduct')}
                            </option>
                            {items.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {t('erp.stock.nameWithLeft', {
                                        name: item.name,
                                        n: trimNumber(item.on_hand),
                                    })}
                                </option>
                            ))}
                        </NativeSelect>
                        <InputError message={errors.lines} />

                        <div className="mt-6 flex flex-wrap items-start justify-between gap-6">
                            <Field
                                id="pu-extra"
                                label={t('erp.purchases.extra')}
                                hint={t('erp.purchases.extraHint')}
                                error={errors.extra_costs}
                                className="max-w-xs"
                            >
                                <Input
                                    id="pu-extra"
                                    inputMode="decimal"
                                    dir="ltr"
                                    value={data.extra_costs}
                                    onChange={(e) =>
                                        setData('extra_costs', e.target.value)
                                    }
                                />
                            </Field>
                            <dl className="w-full max-w-sm space-y-2 text-sm">
                                <Total
                                    label={t('erp.document.subtotal')}
                                    amount={subtotal}
                                    currency={currency}
                                />
                                <Total
                                    label={t('erp.document.tax')}
                                    amount={tax}
                                    currency={currency}
                                />
                                <Total
                                    label={t('erp.document.total')}
                                    amount={round2(
                                        subtotal +
                                            tax +
                                            (Number(data.extra_costs) || 0),
                                    )}
                                    currency={currency}
                                    strong
                                />
                            </dl>
                        </div>
                    </Panel>

                    <Panel>
                        <Field
                            id="pu-note"
                            label={t('erp.contracts.note')}
                            hint={t('erp.purchases.noteHint')}
                            error={errors.note}
                        >
                            <Textarea
                                id="pu-note"
                                rows={2}
                                dir="auto"
                                maxLength={1000}
                                value={data.note}
                                onChange={(e) =>
                                    setData('note', e.target.value)
                                }
                            />
                        </Field>
                    </Panel>

                    <InputError message={errors.purchase} />
                    <div className="flex gap-2">
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <Spinner />}
                            {t('erp.document.saveDraft')}
                        </Button>
                        <Button variant="outline" asChild>
                            <Link
                                href={
                                    purchase
                                        ? show({ purchase: purchase.id })
                                        : purchasesIndex()
                                }
                            >
                                {t('common.cancel')}
                            </Link>
                        </Button>
                    </div>
                </form>
            </ErpPage>
        </>
    );
}

EditPurchase.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpPurchases', href: purchasesIndex() },
    ],
};
