import { Head, router, useForm } from '@inertiajs/react';
import { Archive, ArchiveRestore, Pencil, Plus, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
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
import { confirmDelete, FormDialog, KEEP } from '@/components/erp/dialogs';
import { SheetImportButton } from '@/components/imports/sheet-import';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { trimNumber } from '@/lib/erp';
import { index as erpHome } from '@/routes/erp';
import {
    archive,
    destroy,
    index as itemsIndex,
    store,
    update,
} from '@/routes/erp/items';
import type { CatalogItem, ErpSettings } from '@/types';

const KINDS = ['service', 'product'] as const;

type Props = { items: CatalogItem[]; settings: ErpSettings };

/** The services and products a quote or a statement picks from. */
export default function Items({ items, settings }: Props) {
    const { t } = useTranslation();
    const [editing, setEditing] = useState<CatalogItem | 'new' | null>(null);
    const [search, setSearch] = useState('');
    const word = search.trim().toLowerCase();
    const shown = items.filter((item) =>
        `${item.name} ${item.sku ?? ''}`.toLowerCase().includes(word),
    );

    return (
        <>
            <Head title={t('nav.erpItems')} />
            <ErpPage
                title={t('nav.erpItems')}
                description={t('erp.items.description')}
                actions={
                    <>
                        <SheetImportButton target="items" />
                        <Button onClick={() => setEditing('new')}>
                            <Plus />
                            {t('erp.items.add')}
                        </Button>
                    </>
                }
            >
                {items.length === 0 ? (
                    <Empty
                        title={t('erp.items.emptyTitle')}
                        text={t('erp.items.emptyText')}
                    />
                ) : (
                    <>
                        <Input
                            type="search"
                            className="max-w-xs"
                            placeholder={t('erp.items.search')}
                            aria-label={t('erp.items.search')}
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                        />
                        <DataTable
                            head={[
                                { label: t('erp.items.name') },
                                { label: t('erp.items.kind') },
                                { label: t('erp.items.sku') },
                                {
                                    label: t('erp.items.price'),
                                    numeric: true,
                                },
                                ...(settings.tax_registered
                                    ? [
                                          {
                                              label: t('erp.document.tax'),
                                              numeric: true,
                                          },
                                      ]
                                    : []),
                                ...(settings.uses_stock
                                    ? [
                                          {
                                              label: t('erp.stock.onHand'),
                                              numeric: true,
                                          },
                                      ]
                                    : []),
                                { label: '' },
                            ]}
                        >
                            {shown.map((item) => (
                                <tr
                                    key={item.id}
                                    className={
                                        item.archived ? 'opacity-60' : undefined
                                    }
                                >
                                    <Cell className="min-w-48">
                                        <span
                                            className="font-medium"
                                            dir="auto"
                                        >
                                            {item.name}
                                        </span>{' '}
                                        {item.archived && (
                                            <Pill tone="neutral">
                                                {t('erp.items.archived')}
                                            </Pill>
                                        )}
                                        {item.description && (
                                            <p
                                                className="line-clamp-2 text-xs text-muted-foreground"
                                                dir="auto"
                                            >
                                                {item.description}
                                            </p>
                                        )}
                                    </Cell>
                                    <Cell>
                                        {t(`erp.items.kinds.${item.kind}`)}
                                    </Cell>
                                    <Cell>
                                        <bdi>{item.sku ?? '—'}</bdi>
                                    </Cell>
                                    <Cell numeric>
                                        <Money
                                            amount={item.price}
                                            currency={settings.currency}
                                        />
                                        {item.unit && (
                                            <span className="text-muted-foreground">{` / ${item.unit}`}</span>
                                        )}
                                    </Cell>
                                    {settings.tax_registered && (
                                        <Cell numeric>
                                            <bdi>{`${trimNumber(item.tax_rate ?? settings.tax_rate)}%`}</bdi>
                                        </Cell>
                                    )}
                                    {settings.uses_stock && (
                                        <Cell numeric>
                                            <bdi>
                                                {item.tracks_stock
                                                    ? trimNumber(item.on_hand)
                                                    : '—'}
                                            </bdi>
                                        </Cell>
                                    )}
                                    <Cell>
                                        <div className="flex justify-end">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                className="size-8"
                                                aria-label={t('erp.items.edit')}
                                                onClick={() => setEditing(item)}
                                            >
                                                <Pencil />
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                className="size-8"
                                                aria-label={t(
                                                    item.archived
                                                        ? 'erp.items.restore'
                                                        : 'erp.items.archive',
                                                )}
                                                onClick={() =>
                                                    router.post(
                                                        archive.url({
                                                            catalogItem:
                                                                item.id,
                                                        }),
                                                        {
                                                            archived:
                                                                !item.archived,
                                                        },
                                                        KEEP,
                                                    )
                                                }
                                            >
                                                {item.archived ? (
                                                    <ArchiveRestore />
                                                ) : (
                                                    <Archive />
                                                )}
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                className="size-8 text-destructive"
                                                aria-label={t(
                                                    'erp.items.delete',
                                                )}
                                                onClick={() =>
                                                    confirmDelete(
                                                        t(
                                                            'erp.items.confirmDelete',
                                                            { name: item.name },
                                                        ),
                                                        destroy.url({
                                                            catalogItem:
                                                                item.id,
                                                        }),
                                                    )
                                                }
                                            >
                                                <Trash2 />
                                            </Button>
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
            <ItemDialog
                item={editing === 'new' ? null : editing}
                open={editing !== null}
                onClose={() => setEditing(null)}
                settings={settings}
            />
        </>
    );
}

function ItemDialog({
    item,
    open,
    onClose,
    settings,
}: {
    item: CatalogItem | null;
    open: boolean;
    onClose: () => void;
    settings: ErpSettings;
}) {
    const { t } = useTranslation();
    const form = useForm({
        kind: 'service',
        name: '',
        sku: '',
        unit: '',
        price: '',
        tax_rate: '',
        description: '',
        tracks_stock: false,
        low_at: '',
    });

    // Fill the form each time the dialog opens.
    useEffect(() => {
        if (open) {
            form.clearErrors();
            form.setData({
                kind: item?.kind ?? 'service',
                name: item?.name ?? '',
                sku: item?.sku ?? '',
                unit: item?.unit ?? '',
                price: item?.price ?? '',
                tax_rate: item?.tax_rate ? trimNumber(item.tax_rate) : '',
                description: item?.description ?? '',
                // A new product's quantity is kept unless they say not to.
                tracks_stock: item ? item.tracks_stock : settings.uses_stock,
                low_at: item?.low_at ? trimNumber(item.low_at) : '',
            });
        }
        // Only when it opens, or for another item.
    }, [open, item?.id]);

    const submit = () => {
        const done = { ...KEEP, onSuccess: onClose };

        if (item) {
            form.patch(update.url({ catalogItem: item.id }), done);
        } else {
            form.post(store.url(), done);
        }
    };

    return (
        <FormDialog
            open={open}
            onClose={onClose}
            title={t(item ? 'erp.items.edit' : 'erp.items.add')}
            description={t('erp.items.formHelp')}
            processing={form.processing}
            onSubmit={submit}
        >
            <Field
                id="item-name"
                label={t('erp.items.name')}
                error={form.errors.name}
            >
                <Input
                    id="item-name"
                    dir="auto"
                    required
                    autoFocus
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                />
            </Field>
            <div className="grid grid-cols-2 gap-4">
                <Field
                    id="item-kind"
                    label={t('erp.items.kind')}
                    error={form.errors.kind}
                >
                    <NativeSelect
                        id="item-kind"
                        value={form.data.kind}
                        onChange={(e) => form.setData('kind', e.target.value)}
                    >
                        {KINDS.map((kind) => (
                            <option key={kind} value={kind}>
                                {t(`erp.items.kinds.${kind}`)}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    id="item-unit"
                    label={t('erp.items.unit')}
                    error={form.errors.unit}
                >
                    <Input
                        id="item-unit"
                        dir="auto"
                        placeholder={t('erp.items.unitHint')}
                        value={form.data.unit}
                        onChange={(e) => form.setData('unit', e.target.value)}
                    />
                </Field>
                <Field
                    id="item-price"
                    label={t('erp.items.priceIn', {
                        currency: settings.currency,
                    })}
                    error={form.errors.price}
                >
                    <Input
                        id="item-price"
                        inputMode="decimal"
                        dir="ltr"
                        required
                        value={form.data.price}
                        onChange={(e) => form.setData('price', e.target.value)}
                    />
                </Field>
                {settings.tax_registered && (
                    <Field
                        id="item-tax"
                        label={t('erp.document.taxPercent')}
                        error={form.errors.tax_rate}
                    >
                        <Input
                            id="item-tax"
                            inputMode="decimal"
                            dir="ltr"
                            placeholder={trimNumber(settings.tax_rate)}
                            value={form.data.tax_rate}
                            onChange={(e) =>
                                form.setData('tax_rate', e.target.value)
                            }
                        />
                    </Field>
                )}
                <Field
                    id="item-sku"
                    label={t('erp.items.sku')}
                    error={form.errors.sku}
                >
                    <Input
                        id="item-sku"
                        dir="ltr"
                        value={form.data.sku}
                        onChange={(e) => form.setData('sku', e.target.value)}
                    />
                </Field>
            </div>
            {settings.uses_stock && form.data.kind === 'product' && (
                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="grid content-start gap-1.5">
                        <Label className="flex items-center gap-2">
                            <Checkbox
                                checked={form.data.tracks_stock}
                                onCheckedChange={(on) =>
                                    form.setData('tracks_stock', on === true)
                                }
                            />
                            {t('erp.items.tracksStock')}
                        </Label>
                        <p className="text-xs text-muted-foreground">
                            {t('erp.items.tracksStockHelp')}
                        </p>
                        <InputError message={form.errors.tracks_stock} />
                    </div>
                    {form.data.tracks_stock && (
                        <Field
                            id="item-low"
                            label={t('erp.items.lowAt')}
                            hint={t('erp.items.lowAtHelp')}
                            error={form.errors.low_at}
                        >
                            <Input
                                id="item-low"
                                inputMode="decimal"
                                dir="ltr"
                                value={form.data.low_at}
                                onChange={(e) =>
                                    form.setData('low_at', e.target.value)
                                }
                            />
                        </Field>
                    )}
                </div>
            )}
            <Field
                id="item-description"
                label={t('erp.items.details')}
                error={form.errors.description}
            >
                <Textarea
                    id="item-description"
                    rows={3}
                    dir="auto"
                    value={form.data.description}
                    onChange={(e) =>
                        form.setData('description', e.target.value)
                    }
                />
            </Field>
        </FormDialog>
    );
}

Items.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpItems', href: itemsIndex() },
    ],
};
