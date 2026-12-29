import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Cell,
    DataTable,
    Empty,
    ErpPage,
    Money,
    useErpFormat,
    ViewTabs,
} from '@/components/erp/bits';
import { ContractAlerts } from '@/components/erp/payroll';
import { PersonName } from '@/components/erp/people';
import { Input } from '@/components/ui/input';
import { index as erpHome } from '@/routes/erp';
import { index as contractsIndex, show } from '@/routes/erp/contracts';
import type { Contract, ContractAlert } from '@/types';

type Row = {
    person: {
        id: number;
        name: string;
        avatar_url: string | null;
        department: string | null;
    };
    active: boolean;
    job_title: string | null;
    contract: Contract | null;
    alerts: ContractAlert[];
};

const VIEWS = ['all', 'attention'] as const;

/** Everyone's contracts, with what needs someone first in sight. */
export default function Contracts({ people }: { people: Row[] }) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const [view, setView] = useState<(typeof VIEWS)[number]>('all');
    const [search, setSearch] = useState('');
    const wanted = search.trim().toLowerCase();
    const rows = people.filter(
        (row) =>
            (view === 'all' || row.alerts.length > 0) &&
            (row.person.name.toLowerCase().includes(wanted) ||
                !!row.job_title?.toLowerCase().includes(wanted)),
    );
    const attention = people.filter((row) => row.alerts.length > 0).length;

    return (
        <>
            <Head title={t('nav.erpContracts')} />
            <ErpPage
                title={t('nav.erpContracts')}
                description={t('erp.contracts.description')}
            >
                <div className="flex flex-wrap items-center gap-2">
                    <ViewTabs
                        views={VIEWS.map((value) => ({
                            value,
                            label: t(`erp.contracts.views.${value}`, {
                                n: value === 'all' ? people.length : attention,
                            }),
                        }))}
                        value={view}
                        onChange={setView}
                    />
                    <Input
                        type="search"
                        className="w-full sm:ms-auto sm:w-64"
                        placeholder={t('erp.contracts.search')}
                        aria-label={t('erp.contracts.search')}
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                    />
                </div>
                {rows.length === 0 ? (
                    <Empty title={t('erp.contracts.nobody')} />
                ) : (
                    <DataTable
                        head={[
                            { label: t('erp.people.person') },
                            { label: t('erp.contracts.contract') },
                            { label: t('erp.contracts.gross'), numeric: true },
                            { label: t('erp.contracts.attention') },
                        ]}
                    >
                        {rows.map(({ person, contract, ...row }) => (
                            <tr key={person.id} className="hover:bg-muted/40">
                                <Cell>
                                    <Link
                                        href={show({ user: person.id })}
                                        className="block min-w-36 hover:underline"
                                    >
                                        <PersonName
                                            person={person}
                                            note={
                                                row.active
                                                    ? row.job_title
                                                    : t('erp.contracts.left')
                                            }
                                        />
                                    </Link>
                                </Cell>
                                <Cell className="whitespace-nowrap">
                                    {contract ? (
                                        <>
                                            {t(
                                                `erp.contracts.kinds.${contract.kind}`,
                                            )}
                                            <span className="block text-xs text-muted-foreground">
                                                {contract.ends_on
                                                    ? t('erp.contracts.until', {
                                                          date: date(
                                                              contract.ends_on,
                                                          ),
                                                      })
                                                    : t('erp.contracts.from', {
                                                          date: date(
                                                              contract.starts_on,
                                                          ),
                                                      })}
                                            </span>
                                        </>
                                    ) : (
                                        <span className="text-muted-foreground">
                                            {t('erp.contracts.noContract')}
                                        </span>
                                    )}
                                </Cell>
                                <Cell numeric>
                                    {contract && (
                                        <Money
                                            amount={contract.gross}
                                            currency={contract.currency}
                                        />
                                    )}
                                </Cell>
                                <Cell>
                                    <span className="flex flex-wrap gap-1.5">
                                        <ContractAlerts alerts={row.alerts} />
                                    </span>
                                </Cell>
                            </tr>
                        ))}
                    </DataTable>
                )}
            </ErpPage>
        </>
    );
}

Contracts.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpContracts', href: contractsIndex() },
    ],
};
