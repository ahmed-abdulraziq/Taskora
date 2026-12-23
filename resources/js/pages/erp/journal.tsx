import { Head, router, useForm } from '@inertiajs/react';
import { Download, Hash, Info } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Cell,
    DataTable,
    Empty,
    ErpPage,
    Facts,
    Money,
    useErpFormat,
} from '@/components/erp/bits';
import { FormDialog, KEEP } from '@/components/erp/dialogs';
import { PeriodPicker } from '@/components/erp/period';
import type { Period } from '@/components/erp/period';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index as erpHome } from '@/routes/erp';
import { exportMethod, index as journalIndex } from '@/routes/erp/journal';
import { update as updateSettings } from '@/routes/erp/settings';
import type { Amount } from '@/types';

type Account = { key: string; name: string; code: string };

type Props = {
    filters: Period;
    currency: string;
    /** Salaries and advances are left out for whoever can't see them. */
    withSalaries: boolean;
    /** The whole period is closed, so its entries no longer change. */
    closed: boolean;
    totals: {
        account: string;
        code: string;
        name: string;
        debit: Amount;
        credit: Amount;
        balance: Amount;
    }[];
    count: number;
    /** The latest ones. */
    entries: {
        day: string;
        kind: string;
        kind_name: string;
        reference: string;
        about: string;
        lines: { account: string; amount: Amount }[];
    }[];
    accounts: Account[];
};

/** The period's double entries, for the company's accountant. */
export default function Journal({
    filters,
    currency,
    withSalaries,
    closed,
    totals,
    count,
    entries,
    accounts,
}: Props) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const [numbering, setNumbering] = useState(false);
    const named = Object.fromEntries(accounts.map((a) => [a.key, a]));
    const notes = [
        !closed && t('erp.journal.open'),
        !withSalaries && t('erp.journal.noSalaries'),
    ].filter(Boolean);
    const side = (amount: Amount) =>
        Number(amount) !== 0 && <Money amount={amount} currency={currency} />;

    return (
        <>
            <Head title={t('nav.erpJournal')} />
            <ErpPage
                title={t('nav.erpJournal')}
                description={t('erp.journal.description')}
                actions={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setNumbering(true)}
                        >
                            <Hash />
                            {t('erp.journal.numbers')}
                        </Button>
                        {count > 0 && (
                            <Button asChild>
                                <a
                                    href={exportMethod.url(undefined, {
                                        query: filters,
                                    })}
                                >
                                    <Download />
                                    {t('erp.journal.export')}
                                </a>
                            </Button>
                        )}
                    </>
                }
            >
                <PeriodPicker
                    value={filters}
                    onChange={(period) =>
                        router.get(journalIndex.url(), period, {
                            preserveState: true,
                            preserveScroll: true,
                            replace: true,
                        })
                    }
                />

                {notes.length > 0 && (
                    <ul className="grid gap-1 rounded-xl bg-muted p-3 text-sm">
                        {notes.map((note) => (
                            <li key={String(note)} className="flex gap-2">
                                <Info className="mt-0.5 size-4 shrink-0" />
                                {note}
                            </li>
                        ))}
                    </ul>
                )}

                {count === 0 ? (
                    <Empty
                        title={t('erp.journal.emptyTitle')}
                        text={t('erp.journal.emptyText')}
                    />
                ) : (
                    <>
                        <h2 className="text-base font-semibold">
                            {t('erp.journal.totals')}
                        </h2>
                        <DataTable
                            head={[
                                { label: t('erp.journal.number') },
                                { label: t('erp.journal.account') },
                                {
                                    label: t('erp.journal.debit'),
                                    numeric: true,
                                },
                                {
                                    label: t('erp.journal.credit'),
                                    numeric: true,
                                },
                                {
                                    label: t('erp.journal.balance'),
                                    numeric: true,
                                },
                            ]}
                        >
                            {totals.map((row) => (
                                <tr key={row.account}>
                                    <Cell>
                                        <bdi>{row.code}</bdi>
                                    </Cell>
                                    <Cell className="min-w-40 font-medium">
                                        {row.name}
                                    </Cell>
                                    <Cell numeric>{side(row.debit)}</Cell>
                                    <Cell numeric>{side(row.credit)}</Cell>
                                    <Cell numeric>
                                        <Money
                                            amount={row.balance}
                                            currency={currency}
                                        />
                                    </Cell>
                                </tr>
                            ))}
                        </DataTable>

                        <h2 className="text-base font-semibold">
                            {count > entries.length
                                ? t('erp.journal.latest', {
                                      n: entries.length,
                                      of: count,
                                  })
                                : t('erp.journal.entries')}
                        </h2>
                        <DataTable
                            head={[
                                { label: t('erp.journal.day') },
                                { label: t('erp.journal.entry') },
                                { label: t('erp.journal.account') },
                                {
                                    label: t('erp.journal.debit'),
                                    numeric: true,
                                },
                                {
                                    label: t('erp.journal.credit'),
                                    numeric: true,
                                },
                            ]}
                        >
                            {entries.map((entry, i) => (
                                <EntryRows
                                    key={i}
                                    entry={entry}
                                    day={date(entry.day)}
                                    named={named}
                                    currency={currency}
                                />
                            ))}
                        </DataTable>
                    </>
                )}
            </ErpPage>
            {numbering && (
                <NumbersDialog
                    accounts={accounts}
                    onClose={() => setNumbering(false)}
                />
            )}
        </>
    );
}

function EntryRows({
    entry,
    day,
    named,
    currency,
}: {
    entry: Props['entries'][number];
    day: string;
    named: Record<string, Account>;
    currency: string;
}) {
    return entry.lines.map((line, i) => (
        <tr
            key={line.account}
            className={i < entry.lines.length - 1 ? 'border-b-0!' : undefined}
        >
            <Cell className="align-top whitespace-nowrap">
                {i === 0 && day}
            </Cell>
            <Cell className="min-w-44 align-top">
                {i === 0 && (
                    <>
                        <span className="font-medium">{entry.kind_name}</span>
                        <p className="text-xs text-muted-foreground">
                            <Facts of={[entry.reference, entry.about]} />
                        </p>
                    </>
                )}
            </Cell>
            <Cell className="min-w-40 align-top">
                {named[line.account]?.name}
            </Cell>
            <Cell numeric className="align-top">
                {Number(line.amount) > 0 && (
                    <Money amount={line.amount} currency={currency} />
                )}
            </Cell>
            <Cell numeric className="align-top">
                {Number(line.amount) < 0 && (
                    <Money
                        amount={String(line.amount).replace('-', '')}
                        currency={currency}
                    />
                )}
            </Cell>
        </tr>
    ));
}

function NumbersDialog({
    accounts,
    onClose,
}: {
    accounts: Account[];
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm<{ account_codes: Record<string, string> }>({
        account_codes: Object.fromEntries(accounts.map((a) => [a.key, a.code])),
    });
    const errors = Object.values(form.errors);

    return (
        <FormDialog
            open
            wide
            onClose={onClose}
            title={t('erp.journal.numbers')}
            description={t('erp.journal.numbersHelp')}
            processing={form.processing}
            error={errors[0]}
            onSubmit={() =>
                form.put(updateSettings.url(), { ...KEEP, onSuccess: onClose })
            }
        >
            <div className="grid gap-x-6 gap-y-2 sm:grid-cols-2">
                {accounts.map((account) => (
                    <div key={account.key} className="flex items-center gap-2">
                        <label
                            htmlFor={`code-${account.key}`}
                            className="me-auto text-sm"
                        >
                            {account.name}
                        </label>
                        <Input
                            id={`code-${account.key}`}
                            dir="ltr"
                            maxLength={20}
                            className="w-28 shrink-0"
                            value={form.data.account_codes[account.key]}
                            onChange={(e) =>
                                form.setData('account_codes', {
                                    ...form.data.account_codes,
                                    [account.key]: e.target.value,
                                })
                            }
                        />
                    </div>
                ))}
            </div>
        </FormDialog>
    );
}

Journal.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpJournal', href: journalIndex() },
    ],
};
