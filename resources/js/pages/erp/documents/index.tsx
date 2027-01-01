import { Head, Link, router, setLayoutProps } from '@inertiajs/react';
import { Clock, Plus } from 'lucide-react';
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
    StatePill,
    useErpFormat,
} from '@/components/erp/bits';
import { documentCrumbs } from '@/components/erp/crumbs';
import { StatementRepeats } from '@/components/erp/statement-repeat';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { create, show } from '@/routes/erp/documents';
import { index as quotes } from '@/routes/erp/quotes';
import { builder, index as statements } from '@/routes/erp/statements';
import type {
    ErpDocumentRow,
    ErpDocumentType,
    Paginated,
    StatementRepeatRow,
} from '@/types';

type Filters = {
    status?: string | null;
    client_id?: number | string | null;
    search?: string | null;
};
type Props = {
    type: ErpDocumentType;
    documents: Paginated<ErpDocumentRow>;
    filters: Filters;
    clients: { id: number; name: string }[];
    repeats: StatementRepeatRow[];
};

const STATUSES = {
    quote: ['draft', 'issued', 'accepted', 'rejected', 'void'],
    statement: ['draft', 'issued', 'void'],
} as const;

/** Quotes or statements of dues, newest first. */
export default function Documents({
    type,
    documents,
    filters,
    clients,
    repeats,
}: Props) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const [search, setSearch] = useState(filters.search ?? '');
    const section = type === 'quote' ? 'quotes' : 'statements';
    const list = type === 'quote' ? quotes : statements;
    const filtered = !!(filters.status || filters.client_id || filters.search);

    setLayoutProps({ breadcrumbs: documentCrumbs(type) });

    const apply = (next: Filters) => {
        const query = Object.fromEntries(
            Object.entries({ ...filters, ...next }).filter(([, v]) => v),
        );
        router.get(list.url(), query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        apply({ search: search.trim() });
    };

    return (
        <>
            <Head title={t(`erp.${section}.title`)} />
            <ErpPage
                title={t(`erp.${section}.title`)}
                description={t(`erp.${section}.description`)}
                actions={
                    <>
                        {type === 'statement' && (
                            <Button asChild>
                                <Link href={builder()}>
                                    <Clock />
                                    {t('erp.statements.fromHours')}
                                </Link>
                            </Button>
                        )}
                        <Button
                            variant={type === 'quote' ? 'default' : 'outline'}
                            asChild
                        >
                            <Link href={create(undefined, { query: { type } })}>
                                <Plus />
                                {t(`erp.${section}.new`)}
                            </Link>
                        </Button>
                    </>
                }
            >
                <form onSubmit={submit} className="flex flex-wrap gap-2">
                    <Input
                        type="search"
                        className="w-full sm:w-64"
                        placeholder={t('erp.document.search')}
                        aria-label={t('erp.document.search')}
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        onBlur={() =>
                            search.trim() !== (filters.search ?? '') &&
                            apply({ search: search.trim() })
                        }
                    />
                    <NativeSelect
                        className="w-auto max-w-48"
                        aria-label={t('erp.document.client')}
                        value={filters.client_id ?? ''}
                        onChange={(e) => apply({ client_id: e.target.value })}
                    >
                        <option value="">{t('erp.document.allClients')}</option>
                        {clients.map((client) => (
                            <option key={client.id} value={client.id}>
                                {client.name}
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
                        {STATUSES[type].map((status) => (
                            <option key={status} value={status}>
                                {t(`erp.states.${status}`)}
                            </option>
                        ))}
                    </NativeSelect>
                </form>

                {documents.data.length === 0 ? (
                    <Empty
                        title={t(
                            filtered
                                ? 'erp.noMatches'
                                : `erp.${section}.emptyTitle`,
                        )}
                        text={
                            filtered ? undefined : t(`erp.${section}.emptyText`)
                        }
                    />
                ) : (
                    <DataTable
                        head={[
                            { label: t('erp.document.number') },
                            { label: t('erp.document.client') },
                            { label: t('erp.document.state') },
                            { label: t('erp.document.issuedOn') },
                            {
                                label: t(
                                    type === 'quote'
                                        ? 'erp.document.validUntil'
                                        : 'erp.document.dueOn',
                                ),
                            },
                            { label: t('erp.document.total'), numeric: true },
                            ...(type === 'statement'
                                ? [
                                      {
                                          label: t('erp.document.balance'),
                                          numeric: true,
                                      },
                                  ]
                                : []),
                        ]}
                    >
                        {documents.data.map((row) => (
                            <tr key={row.id} className="hover:bg-muted/40">
                                <Cell className="min-w-36">
                                    <Link
                                        href={show({ document: row.id })}
                                        className="font-medium hover:underline"
                                    >
                                        <bdi className="whitespace-nowrap">
                                            {row.number ??
                                                t('erp.document.noNumber')}
                                        </bdi>
                                    </Link>
                                    {row.title && (
                                        <p
                                            className="text-xs text-muted-foreground"
                                            dir="auto"
                                        >
                                            {row.title}
                                        </p>
                                    )}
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
                                <Cell className="whitespace-nowrap">
                                    {date(row.due_on) || '—'}
                                </Cell>
                                <Cell numeric>
                                    <Money
                                        amount={row.total}
                                        currency={row.currency}
                                    />
                                </Cell>
                                {type === 'statement' && (
                                    <Cell numeric>
                                        {row.status === 'issued' ? (
                                            <Money
                                                amount={row.balance}
                                                currency={row.currency}
                                            />
                                        ) : (
                                            '—'
                                        )}
                                    </Cell>
                                )}
                            </tr>
                        ))}
                    </DataTable>
                )}
                <Pager page={documents} />
                {repeats.length > 0 && <StatementRepeats rows={repeats} />}
            </ErpPage>
        </>
    );
}
