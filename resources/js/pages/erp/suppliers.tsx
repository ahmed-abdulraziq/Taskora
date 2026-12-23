import { Head, Link, router, useForm } from '@inertiajs/react';
import { Archive, ArchiveRestore, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Cell,
    DataTable,
    Empty,
    ErpPage,
    Facts,
    Field,
    Money,
    Pill,
} from '@/components/erp/bits';
import { confirmDelete, FormDialog, KEEP } from '@/components/erp/dialogs';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { index as erpHome } from '@/routes/erp';
import { index as purchasesIndex } from '@/routes/erp/purchases';
import {
    archive,
    destroy,
    index as suppliersIndex,
    store,
    update,
} from '@/routes/erp/suppliers';
import type { Amount, Supplier } from '@/types';

type Row = Supplier & { total: Amount; balance: Amount };

const LINES = [
    ['contact_name', 'text', 'auto'],
    ['phone', 'tel', 'ltr'],
    ['email', 'email', 'ltr'],
    ['tax_number', 'text', 'ltr'],
] as const;
const LONG = ['address', 'note'] as const;

/** Who the company buys from, and what it owes each. */
export default function Suppliers({
    suppliers,
    currency,
}: {
    suppliers: Row[];
    currency: string;
}) {
    const { t } = useTranslation();
    const [editing, setEditing] = useState<Supplier | 'new' | null>(null);

    return (
        <>
            <Head title={t('nav.erpSuppliers')} />
            <ErpPage
                title={t('nav.erpSuppliers')}
                description={t('erp.suppliers.description')}
                actions={
                    <Button onClick={() => setEditing('new')}>
                        <Plus />
                        {t('erp.suppliers.add')}
                    </Button>
                }
            >
                {suppliers.length === 0 ? (
                    <Empty
                        title={t('erp.suppliers.emptyTitle')}
                        text={t('erp.suppliers.emptyText')}
                    />
                ) : (
                    <DataTable
                        head={[
                            { label: t('erp.suppliers.name') },
                            { label: t('erp.suppliers.total'), numeric: true },
                            { label: t('erp.suppliers.owed'), numeric: true },
                            { label: '' },
                        ]}
                    >
                        {suppliers.map((it) => (
                            <tr
                                key={it.id}
                                className={
                                    it.archived ? 'opacity-60' : undefined
                                }
                            >
                                <Cell className="min-w-44">
                                    <Link
                                        href={purchasesIndex(undefined, {
                                            query: { supplier_id: it.id },
                                        })}
                                        className="font-medium hover:underline"
                                    >
                                        <bdi>{it.name}</bdi>
                                    </Link>{' '}
                                    {it.archived && (
                                        <Pill tone="neutral">
                                            {t('erp.items.archived')}
                                        </Pill>
                                    )}
                                    <p className="text-xs text-muted-foreground">
                                        <Facts
                                            of={[
                                                it.contact_name,
                                                it.phone,
                                                it.email,
                                            ]}
                                        />
                                    </p>
                                </Cell>
                                <Cell numeric>
                                    <Money
                                        amount={it.total}
                                        currency={currency}
                                    />
                                </Cell>
                                <Cell numeric className="font-medium">
                                    <Money
                                        amount={it.balance}
                                        currency={currency}
                                    />
                                </Cell>
                                <Cell>
                                    <div className="flex justify-end">
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            className="size-8"
                                            aria-label={t('erp.suppliers.edit')}
                                            onClick={() => setEditing(it)}
                                        >
                                            <Pencil />
                                        </Button>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            className="size-8"
                                            aria-label={t(
                                                it.archived
                                                    ? 'erp.items.restore'
                                                    : 'erp.items.archive',
                                            )}
                                            onClick={() =>
                                                router.post(
                                                    archive.url({
                                                        supplier: it.id,
                                                    }),
                                                    { archived: !it.archived },
                                                    KEEP,
                                                )
                                            }
                                        >
                                            {it.archived ? (
                                                <ArchiveRestore />
                                            ) : (
                                                <Archive />
                                            )}
                                        </Button>
                                        {Number(it.total) === 0 && (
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
                                                            'erp.suppliers.confirmDelete',
                                                            { name: it.name },
                                                        ),
                                                        destroy.url({
                                                            supplier: it.id,
                                                        }),
                                                    )
                                                }
                                            >
                                                <Trash2 />
                                            </Button>
                                        )}
                                    </div>
                                </Cell>
                            </tr>
                        ))}
                    </DataTable>
                )}
            </ErpPage>
            {editing && (
                <SupplierDialog
                    supplier={editing === 'new' ? null : editing}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}

function SupplierDialog({
    supplier,
    onClose,
}: {
    supplier: Supplier | null;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({
        name: supplier?.name ?? '',
        contact_name: supplier?.contact_name ?? '',
        phone: supplier?.phone ?? '',
        email: supplier?.email ?? '',
        tax_number: supplier?.tax_number ?? '',
        address: supplier?.address ?? '',
        note: supplier?.note ?? '',
    });

    const submit = () => {
        const done = { ...KEEP, onSuccess: onClose };

        if (supplier) {
            form.patch(update.url({ supplier: supplier.id }), done);
        } else {
            form.post(store.url(), done);
        }
    };

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t(supplier ? 'erp.suppliers.edit' : 'erp.suppliers.add')}
            description={t('erp.suppliers.formHelp')}
            processing={form.processing}
            onSubmit={submit}
        >
            <Field
                id="su-name"
                label={t('erp.suppliers.name')}
                error={form.errors.name}
            >
                <Input
                    id="su-name"
                    dir="auto"
                    required
                    autoFocus
                    maxLength={160}
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                />
            </Field>
            <div className="grid grid-cols-2 gap-4">
                {LINES.map(([name, type, dir]) => (
                    <Field
                        key={name}
                        id={`su-${name}`}
                        label={t(`erp.suppliers.${name}`)}
                        error={form.errors[name]}
                    >
                        <Input
                            id={`su-${name}`}
                            type={type}
                            dir={dir}
                            value={form.data[name]}
                            onChange={(e) => form.setData(name, e.target.value)}
                        />
                    </Field>
                ))}
            </div>
            {LONG.map((name) => (
                <Field
                    key={name}
                    id={`su-${name}`}
                    label={t(`erp.suppliers.${name}`)}
                    error={form.errors[name]}
                >
                    <Textarea
                        id={`su-${name}`}
                        rows={2}
                        dir="auto"
                        value={form.data[name]}
                        onChange={(e) => form.setData(name, e.target.value)}
                    />
                </Field>
            ))}
        </FormDialog>
    );
}

Suppliers.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpSuppliers', href: suppliersIndex() },
    ],
};
