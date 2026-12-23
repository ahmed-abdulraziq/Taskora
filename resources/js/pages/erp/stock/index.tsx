import { Head, Link, useForm } from '@inertiajs/react';
import { ClipboardList, History, PackageMinus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Cell,
    DataTable,
    Empty,
    ErpPage,
    Field,
    Money,
    Pill,
} from '@/components/erp/bits';
import { FormDialog, KEEP } from '@/components/erp/dialogs';
import { Quantity } from '@/components/erp/stock';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { trimNumber } from '@/lib/erp';
import { index as erpHome } from '@/routes/erp';
import { index as itemsIndex } from '@/routes/erp/items';
import { create as newPurchase } from '@/routes/erp/purchases';
import {
    count,
    index as stockIndex,
    movements,
    takeOut,
} from '@/routes/erp/stock';
import { useCompany } from '@/hooks/use-company';
import type { Amount, StockItem } from '@/types';

const OUT_REASONS = ['used', 'damaged'] as const;

type Props = {
    stock: { items: StockItem[]; value: Amount; low: number };
    /** Products whose quantity isn't kept yet. */
    untracked: number;
    projects: { id: number; name: string }[];
    currency: string;
    today: string;
};

/** What's in stock, what it's worth, and what is running low. */
export default function Stock({
    stock,
    untracked,
    projects,
    currency,
    today,
}: Props) {
    const { t } = useTranslation();
    const { company } = useCompany();
    const [counting, setCounting] = useState(false);
    const [taking, setTaking] = useState<StockItem | null>(null);
    const [search, setSearch] = useState('');
    const word = search.trim().toLowerCase();
    const shown = stock.items.filter((item) =>
        `${item.name} ${item.sku ?? ''}`.toLowerCase().includes(word),
    );
    const canItems = company?.permissions.includes('erp.sales');

    return (
        <>
            <Head title={t('nav.erpStock')} />
            <ErpPage
                title={t('nav.erpStock')}
                description={t('erp.stock.description')}
                actions={
                    <>
                        <Button variant="outline" asChild>
                            <Link href={movements()}>
                                <History />
                                {t('erp.stock.movements')}
                            </Link>
                        </Button>
                        {stock.items.length > 0 && (
                            <Button onClick={() => setCounting(true)}>
                                <ClipboardList />
                                {t('erp.stock.count')}
                            </Button>
                        )}
                    </>
                }
            >
                {untracked > 0 && stock.items.length > 0 && (
                    <p className="rounded-lg bg-muted px-3 py-2 text-sm">
                        {t('erp.stock.untracked', { n: untracked })}{' '}
                        {canItems && (
                            <Link
                                href={itemsIndex()}
                                className="font-medium underline underline-offset-4"
                            >
                                {t('erp.stock.openItems')}
                            </Link>
                        )}
                    </p>
                )}
                {stock.items.length === 0 ? (
                    <Empty
                        title={t('erp.stock.emptyTitle')}
                        text={t('erp.stock.emptyText')}
                        action={
                            canItems && (
                                <Button asChild>
                                    <Link href={itemsIndex()}>
                                        {t('erp.stock.openItems')}
                                    </Link>
                                </Button>
                            )
                        }
                    />
                ) : (
                    <>
                        <dl className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <div className="rounded-2xl border bg-card p-4">
                                <dt className="text-sm text-muted-foreground">
                                    {t('erp.stock.value')}
                                </dt>
                                <dd className="mt-1 text-lg font-semibold sm:text-2xl">
                                    <Money
                                        amount={stock.value}
                                        currency={currency}
                                    />
                                </dd>
                            </div>
                            <div className="rounded-2xl border bg-card p-4">
                                <dt className="text-sm text-muted-foreground">
                                    {t('erp.stock.low')}
                                </dt>
                                <dd className="mt-1 flex items-center gap-3 text-lg font-semibold sm:text-2xl">
                                    {stock.low}
                                    {stock.low > 0 && (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            asChild
                                        >
                                            <Link
                                                href={newPurchase(undefined, {
                                                    query: { low: 1 },
                                                })}
                                            >
                                                {t('erp.stock.orderThem')}
                                            </Link>
                                        </Button>
                                    )}
                                </dd>
                            </div>
                        </dl>
                        <Input
                            type="search"
                            className="max-w-xs"
                            placeholder={t('erp.stock.search')}
                            aria-label={t('erp.stock.search')}
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                        />
                        <DataTable
                            head={[
                                { label: t('erp.items.name') },
                                {
                                    label: t('erp.stock.onHand'),
                                    numeric: true,
                                },
                                {
                                    label: t('erp.stock.unitCost'),
                                    numeric: true,
                                },
                                {
                                    label: t('erp.stock.worth'),
                                    numeric: true,
                                },
                                { label: '' },
                            ]}
                        >
                            {shown.map((item) => (
                                <tr key={item.id}>
                                    <Cell className="min-w-44">
                                        <Link
                                            href={movements(undefined, {
                                                query: { item_id: item.id },
                                            })}
                                            className="font-medium hover:underline"
                                        >
                                            <bdi>{item.name}</bdi>
                                        </Link>{' '}
                                        {item.low && (
                                            <Pill tone="warn">
                                                {t('erp.stock.isLow')}
                                            </Pill>
                                        )}
                                        {item.sku && (
                                            <p className="text-xs text-muted-foreground">
                                                <bdi>{item.sku}</bdi>
                                            </p>
                                        )}
                                    </Cell>
                                    <Cell numeric className="font-medium">
                                        <Quantity
                                            n={item.on_hand}
                                            unit={item.unit}
                                        />
                                    </Cell>
                                    <Cell numeric>
                                        {item.unit_cost === null ? (
                                            '—'
                                        ) : (
                                            <Money
                                                amount={item.unit_cost}
                                                currency={currency}
                                            />
                                        )}
                                    </Cell>
                                    <Cell numeric>
                                        <Money
                                            amount={item.stock_value}
                                            currency={currency}
                                        />
                                    </Cell>
                                    <Cell>
                                        <div className="flex justify-end">
                                            {Number(item.on_hand) > 0 && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() =>
                                                        setTaking(item)
                                                    }
                                                >
                                                    <PackageMinus />
                                                    {t('erp.stock.takeOut')}
                                                </Button>
                                            )}
                                        </div>
                                    </Cell>
                                </tr>
                            ))}
                        </DataTable>
                        {shown.length === 0 && (
                            <p className="text-sm text-muted-foreground">
                                {t('erp.noMatches')}
                            </p>
                        )}
                    </>
                )}
            </ErpPage>
            {counting && (
                <CountDialog
                    items={stock.items}
                    currency={currency}
                    today={today}
                    onClose={() => setCounting(false)}
                />
            )}
            {taking && (
                <TakeOutDialog
                    item={taking}
                    projects={projects}
                    today={today}
                    onClose={() => setTaking(null)}
                />
            )}
        </>
    );
}

/** Writes what was counted; only what differs moves. */
function CountDialog({
    items,
    currency,
    today,
    onClose,
}: {
    items: StockItem[];
    currency: string;
    today: string;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({
        day: today,
        note: '',
        lines: items.map((item) => ({
            item_id: item.id,
            quantity: '',
            unit_cost: '',
        })),
    });
    const errors = form.errors as Partial<Record<string, string>>;
    const lineError = Object.entries(errors).find(([key]) =>
        key.startsWith('lines'),
    )?.[1];
    const setLine = (
        row: number,
        change: Partial<(typeof form.data.lines)[number]>,
    ) =>
        form.setData(
            'lines',
            form.data.lines.map((line, i) =>
                i === row ? { ...line, ...change } : line,
            ),
        );

    const submit = () => {
        form.transform((data) => ({
            ...data,
            // Left empty, a product wasn't counted.
            lines: data.lines.filter((line) => line.quantity.trim() !== ''),
        }));
        form.post(count.url(), { ...KEEP, onSuccess: onClose });
    };

    return (
        <FormDialog
            open
            wide
            onClose={onClose}
            title={t('erp.stock.count')}
            description={t('erp.stock.countHelp')}
            processing={form.processing}
            onSubmit={submit}
            error={lineError}
        >
            <div className="grid gap-4 sm:grid-cols-2">
                <Field
                    id="count-day"
                    label={t('erp.stock.day')}
                    error={errors.day}
                >
                    <Input
                        id="count-day"
                        type="date"
                        required
                        max={today}
                        value={form.data.day}
                        onChange={(e) => form.setData('day', e.target.value)}
                    />
                </Field>
                <Field
                    id="count-note"
                    label={t('erp.contracts.note')}
                    error={errors.note}
                >
                    <Input
                        id="count-note"
                        dir="auto"
                        maxLength={500}
                        value={form.data.note}
                        onChange={(e) => form.setData('note', e.target.value)}
                    />
                </Field>
            </div>
            <ul className="divide-y">
                {items.map((item, i) => (
                    <li
                        key={item.id}
                        className="flex flex-wrap items-center gap-2 py-2"
                    >
                        <span className="me-auto min-w-32 flex-1 text-sm">
                            <bdi className="font-medium">{item.name}</bdi>
                            {item.unit && (
                                <bdi className="ms-1 text-xs text-muted-foreground">
                                    {item.unit}
                                </bdi>
                            )}
                        </span>
                        <Input
                            inputMode="decimal"
                            dir="ltr"
                            className="w-24"
                            aria-label={t('erp.stock.countedOf', {
                                name: item.name,
                            })}
                            placeholder={trimNumber(item.on_hand)}
                            value={form.data.lines[i].quantity}
                            onChange={(e) =>
                                setLine(i, { quantity: e.target.value })
                            }
                        />
                        {item.unit_cost === null && (
                            <Input
                                inputMode="decimal"
                                dir="ltr"
                                className="w-36"
                                aria-label={t('erp.stock.costOf', {
                                    name: item.name,
                                })}
                                placeholder={t('erp.stock.costIn', {
                                    currency,
                                })}
                                value={form.data.lines[i].unit_cost}
                                onChange={(e) =>
                                    setLine(i, { unit_cost: e.target.value })
                                }
                            />
                        )}
                    </li>
                ))}
            </ul>
        </FormDialog>
    );
}

function TakeOutDialog({
    item,
    projects,
    today,
    onClose,
}: {
    item: StockItem;
    projects: Props['projects'];
    today: string;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({
        reason: 'used',
        quantity: '',
        day: today,
        project_id: '',
        note: '',
    });

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t('erp.stock.takeOut')}
            description={
                <>
                    <bdi>{item.name}</bdi>
                    {' · '}
                    {t('erp.stock.onHand')}{' '}
                    <Quantity n={item.on_hand} unit={item.unit} />
                </>
            }
            processing={form.processing}
            onSubmit={() =>
                form.post(takeOut.url({ catalogItem: item.id }), {
                    ...KEEP,
                    onSuccess: onClose,
                })
            }
        >
            <p className="text-sm text-muted-foreground">
                {t('erp.stock.takeOutHelp')}
            </p>
            <div className="grid grid-cols-2 gap-4">
                <Field
                    id="out-reason"
                    label={t('erp.stock.reason')}
                    error={form.errors.reason}
                >
                    <NativeSelect
                        id="out-reason"
                        value={form.data.reason}
                        onChange={(e) => form.setData('reason', e.target.value)}
                    >
                        {OUT_REASONS.map((reason) => (
                            <option key={reason} value={reason}>
                                {t(`erp.stock.reasons.${reason}`)}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    id="out-quantity"
                    label={t('erp.document.quantity')}
                    error={form.errors.quantity}
                >
                    <Input
                        id="out-quantity"
                        inputMode="decimal"
                        dir="ltr"
                        required
                        value={form.data.quantity}
                        onChange={(e) =>
                            form.setData('quantity', e.target.value)
                        }
                    />
                </Field>
                <Field
                    id="out-day"
                    label={t('erp.stock.day')}
                    error={form.errors.day}
                >
                    <Input
                        id="out-day"
                        type="date"
                        required
                        max={today}
                        value={form.data.day}
                        onChange={(e) => form.setData('day', e.target.value)}
                    />
                </Field>
                <Field
                    id="out-project"
                    label={t('erp.document.projectOptional')}
                    error={form.errors.project_id}
                >
                    <NativeSelect
                        id="out-project"
                        value={form.data.project_id}
                        onChange={(e) =>
                            form.setData('project_id', e.target.value)
                        }
                    >
                        <option value="">{t('erp.document.noProject')}</option>
                        {projects.map((project) => (
                            <option key={project.id} value={project.id}>
                                {project.name}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            </div>
            <Field
                id="out-note"
                label={t('erp.contracts.note')}
                error={form.errors.note}
            >
                <Input
                    id="out-note"
                    dir="auto"
                    maxLength={500}
                    value={form.data.note}
                    onChange={(e) => form.setData('note', e.target.value)}
                />
            </Field>
        </FormDialog>
    );
}

Stock.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpStock', href: stockIndex() },
    ],
};
