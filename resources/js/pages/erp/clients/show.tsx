import { Head, Link, router } from '@inertiajs/react';
import { BellRing, Download } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Cell,
    DataTable,
    ErpPage,
    Facts,
    Money,
    useErpFormat,
} from '@/components/erp/bits';
import { ACT } from '@/components/erp/dialogs';
import { PeriodPicker } from '@/components/erp/period';
import type { Period } from '@/components/erp/period';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { index as erpHome } from '@/routes/erp';
import { index as clientsIndex, pdf, remind, show } from '@/routes/erp/clients';
import { show as showDocument } from '@/routes/erp/documents';
import type { Amount } from '@/types';

const AGES = ['not_due', '1_30', '31_60', '61_90', 'over_90'] as const;

type Row = {
    day: string;
    kind: 'statement' | 'payment';
    id: number;
    document_id: number;
    number: string;
    title: string | null;
    method: 'transfer' | 'cash' | 'card' | 'cheque' | 'other' | null;
    due_on: string | null;
    billed: Amount | null;
    paid: Amount | null;
    balance: Amount;
};

type Props = {
    client: {
        id: number;
        name: string;
        contact_name: string | null;
        contact_email: string | null;
    };
    filters: Period;
    currency: string;
    account: {
        opening: Amount;
        billed: Amount;
        paid: Amount;
        closing: Amount;
        rows: Row[];
        ages: Record<(typeof AGES)[number], Amount>;
        owed: Amount;
        late: Amount;
        reminded_at: string | null;
    };
};

/** What one client was billed, paid and still owes. */
export default function ClientAccount({
    client,
    filters,
    currency,
    account,
}: Props) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const [sending, setSending] = useState(false);
    const late = Number(account.late) > 0;
    const money = (amount: Amount | null) =>
        amount !== null && <Money amount={amount} currency={currency} />;

    const send = () => {
        if (
            window.confirm(
                t('erp.account.confirmRemind', { email: client.contact_email }),
            )
        ) {
            router.post(
                remind.url({ client: client.id }),
                {},
                {
                    ...ACT,
                    onStart: () => setSending(true),
                    onFinish: () => setSending(false),
                },
            );
        }
    };

    return (
        <>
            <Head title={client.name} />
            <ErpPage
                title={client.name}
                description={
                    <Facts
                        of={[
                            client.contact_name,
                            client.contact_email ?? t('erp.account.noEmail'),
                            account.reminded_at &&
                                t('erp.account.remindedOn', {
                                    date: date(
                                        account.reminded_at.slice(0, 10),
                                    ),
                                }),
                        ]}
                    />
                }
                actions={
                    <>
                        <Button variant="outline" asChild>
                            <a
                                href={pdf.url(
                                    { client: client.id },
                                    { query: filters },
                                )}
                            >
                                <Download />
                                {t('erp.account.pdf')}
                            </a>
                        </Button>
                        {late && (
                            <Button
                                onClick={send}
                                disabled={sending || !client.contact_email}
                            >
                                <BellRing />
                                {t('erp.account.remind')}
                            </Button>
                        )}
                    </>
                }
            >
                <section className="grid gap-3">
                    <h2 className="text-base font-semibold">
                        {t('erp.account.owedNow')}{' '}
                        <Money amount={account.owed} currency={currency} />
                    </h2>
                    <dl className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
                        {AGES.map((age) => (
                            <div
                                key={age}
                                className="rounded-2xl border bg-card p-4"
                            >
                                <dt className="text-sm text-muted-foreground">
                                    {t(`erp.account.ages.${age}`)}
                                </dt>
                                <dd
                                    className={cn(
                                        'mt-1 font-semibold tabular-nums sm:text-lg',
                                        age !== 'not_due' &&
                                            Number(account.ages[age]) > 0 &&
                                            'text-red-700 dark:text-red-300',
                                    )}
                                >
                                    <Money
                                        amount={account.ages[age]}
                                        currency={currency}
                                    />
                                </dd>
                            </div>
                        ))}
                    </dl>
                </section>

                <PeriodPicker
                    value={filters}
                    onChange={(period) =>
                        router.get(show.url({ client: client.id }), period, {
                            preserveState: true,
                            preserveScroll: true,
                            replace: true,
                        })
                    }
                />

                <DataTable
                    head={[
                        { label: t('erp.account.day') },
                        { label: t('erp.account.about') },
                        { label: t('erp.account.billed'), numeric: true },
                        { label: t('erp.account.paid'), numeric: true },
                        { label: t('erp.account.balance'), numeric: true },
                    ]}
                    foot={
                        <tr>
                            <Cell />
                            <Cell>{t('erp.account.closing')}</Cell>
                            <Cell numeric>{money(account.billed)}</Cell>
                            <Cell numeric>{money(account.paid)}</Cell>
                            <Cell numeric>{money(account.closing)}</Cell>
                        </tr>
                    }
                >
                    <tr className="text-muted-foreground">
                        <Cell />
                        <Cell>{t('erp.account.opening')}</Cell>
                        <Cell />
                        <Cell />
                        <Cell numeric>{money(account.opening)}</Cell>
                    </tr>
                    {account.rows.map((row) => (
                        <tr key={`${row.kind}-${row.id}`}>
                            <Cell className="whitespace-nowrap">
                                {date(row.day)}
                            </Cell>
                            <Cell className="min-w-60">
                                <Link
                                    href={showDocument({
                                        document: row.document_id,
                                    })}
                                    className="font-medium hover:underline"
                                >
                                    {t(`erp.account.${row.kind}`, {
                                        number: row.number,
                                    })}
                                </Link>
                                <p className="text-xs text-muted-foreground">
                                    <Facts
                                        of={[
                                            row.method &&
                                                t(
                                                    `erp.payments.methods.${row.method}`,
                                                ),
                                            row.title,
                                            row.due_on &&
                                                t('erp.account.due', {
                                                    date: date(row.due_on),
                                                }),
                                        ]}
                                    />
                                </p>
                            </Cell>
                            <Cell numeric>{money(row.billed)}</Cell>
                            <Cell numeric>{money(row.paid)}</Cell>
                            <Cell numeric>{money(row.balance)}</Cell>
                        </tr>
                    ))}
                </DataTable>
            </ErpPage>
        </>
    );
}

ClientAccount.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpClients', href: clientsIndex() },
    ],
};
