import { Head, Link, useForm } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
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
import { LegalFields } from '@/components/erp/legal-fields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index as companyClients } from '@/routes/clients';
import { index as erpHome } from '@/routes/erp';
import { index as clientsIndex, show, update } from '@/routes/erp/clients';
import { index as statements } from '@/routes/erp/statements';
import type { Amount, LegalDetails } from '@/types';

type Client = {
    id: number;
    name: string;
    contact_name: string | null;
    contact_email: string | null;
    legal: LegalDetails | null;
    payment_days: number | null;
    archived: boolean;
    outstanding: Amount;
    overdue: Amount;
};

type Props = {
    clients: Client[];
    currency: string;
    paymentDays: number;
    canManageClients: boolean;
};

/** Clients from the money side: registered details and what they owe. */
export default function ErpClients({
    clients,
    currency,
    paymentDays,
    canManageClients,
}: Props) {
    const { t } = useTranslation();
    const [editing, setEditing] = useState<Client | null>(null);
    const manage = canManageClients && (
        <Button variant="outline" asChild>
            <Link href={companyClients()}>{t('erp.clients.manage')}</Link>
        </Button>
    );

    return (
        <>
            <Head title={t('nav.erpClients')} />
            <ErpPage
                title={t('nav.erpClients')}
                description={t('erp.clients.description')}
                actions={manage}
            >
                {clients.length === 0 ? (
                    <Empty
                        title={t('erp.clients.emptyTitle')}
                        text={t('erp.clients.emptyText')}
                    />
                ) : (
                    <DataTable
                        head={[
                            { label: t('erp.document.client') },
                            { label: t('erp.legal.tax_number') },
                            { label: t('erp.clients.paymentDays') },
                            {
                                label: t('erp.overview.outstanding'),
                                numeric: true,
                            },
                            { label: t('erp.overview.overdue'), numeric: true },
                            { label: '' },
                        ]}
                    >
                        {clients.map((client) => (
                            <tr
                                key={client.id}
                                className={
                                    client.archived ? 'opacity-60' : undefined
                                }
                            >
                                <Cell className="min-w-40">
                                    <Link
                                        href={show({ client: client.id })}
                                        className="font-medium hover:underline"
                                        dir="auto"
                                    >
                                        {client.name}
                                    </Link>{' '}
                                    {client.archived && (
                                        <Pill tone="neutral">
                                            {t('erp.items.archived')}
                                        </Pill>
                                    )}
                                    {client.contact_email && (
                                        <p className="text-xs text-muted-foreground">
                                            <bdi>{client.contact_email}</bdi>
                                        </p>
                                    )}
                                </Cell>
                                <Cell>
                                    {client.legal?.tax_number ? (
                                        <bdi>{client.legal.tax_number}</bdi>
                                    ) : (
                                        <span className="text-muted-foreground">
                                            {t('erp.clients.missing')}
                                        </span>
                                    )}
                                </Cell>
                                <Cell>
                                    {t('erp.clients.days', {
                                        n: client.payment_days ?? paymentDays,
                                    })}
                                </Cell>
                                <Cell numeric>
                                    <Link
                                        href={statements(undefined, {
                                            query: { client_id: client.id },
                                        })}
                                        className="hover:underline"
                                    >
                                        <Money
                                            amount={client.outstanding}
                                            currency={currency}
                                        />
                                    </Link>
                                </Cell>
                                <Cell
                                    numeric
                                    className={
                                        Number(client.overdue) > 0
                                            ? 'font-medium text-red-700 dark:text-red-300'
                                            : 'text-muted-foreground'
                                    }
                                >
                                    <Money
                                        amount={client.overdue}
                                        currency={currency}
                                    />
                                </Cell>
                                <Cell className="w-12">
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        className="size-8"
                                        aria-label={t('erp.clients.edit')}
                                        onClick={() => setEditing(client)}
                                    >
                                        <Pencil />
                                    </Button>
                                </Cell>
                            </tr>
                        ))}
                    </DataTable>
                )}
            </ErpPage>
            {editing && (
                <ClientDialog
                    key={editing.id}
                    client={editing}
                    paymentDays={paymentDays}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}

function ClientDialog({
    client,
    paymentDays,
    onClose,
}: {
    client: Client;
    paymentDays: number;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm<{ legal: LegalDetails; payment_days: string }>({
        legal: client.legal ?? {},
        payment_days: client.payment_days?.toString() ?? '',
    });

    return (
        <FormDialog
            open
            wide
            onClose={onClose}
            title={client.name}
            description={t('erp.clients.formHelp')}
            processing={form.processing}
            onSubmit={() =>
                form.put(update.url({ client: client.id }), {
                    ...KEEP,
                    onSuccess: onClose,
                })
            }
        >
            <LegalFields
                value={form.data.legal}
                onChange={(legal) => form.setData('legal', legal)}
                errors={form.errors}
            />
            <Field
                id="client-days"
                label={t('erp.settings.paymentDays')}
                error={form.errors.payment_days}
                className="max-w-60"
            >
                <Input
                    id="client-days"
                    type="number"
                    min={0}
                    max={365}
                    placeholder={String(paymentDays)}
                    value={form.data.payment_days}
                    onChange={(e) =>
                        form.setData('payment_days', e.target.value)
                    }
                />
            </Field>
        </FormDialog>
    );
}

ErpClients.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpClients', href: clientsIndex() },
    ],
};
