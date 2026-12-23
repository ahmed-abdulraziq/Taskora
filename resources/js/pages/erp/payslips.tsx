import { Head } from '@inertiajs/react';
import { ChevronDown, Paperclip } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Empty,
    ErpPage,
    Facts,
    Money,
    Pager,
    Panel,
    Pill,
    useErpFormat,
} from '@/components/erp/bits';
import {
    ContractPay,
    PayrollPill,
    PayslipDetails,
} from '@/components/erp/payroll';
import { SettlementSummary } from '@/components/erp/settlement';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { index as erpHome } from '@/routes/erp';
import { file as contractFile } from '@/routes/erp/contracts';
import { index as payslipsIndex } from '@/routes/erp/payslips';
import type { Contract, Paginated, Payslip, Settlement } from '@/types';

/** A person's own contract and payslips. */
export default function Payslips({
    contracts,
    payslips,
    settlements,
}: {
    contracts: Contract[];
    payslips: Paginated<Payslip>;
    settlements: Settlement[];
}) {
    const { t } = useTranslation();
    const { date, month } = useErpFormat();
    const [open, setOpen] = useState<number | null>(
        payslips.current_page === 1 ? (payslips.data[0]?.id ?? null) : null,
    );
    const current =
        contracts.find((one) => one.state === 'active') ?? contracts[0];

    return (
        <>
            <Head title={t('nav.erpPayslips')} />
            <ErpPage
                title={t('nav.erpPayslips')}
                description={t('erp.payslips.description')}
            >
                {current && (
                    <Panel
                        title={t('erp.payslips.myContract')}
                        action={
                            current.file_name && (
                                <Button size="sm" variant="outline" asChild>
                                    <a
                                        href={contractFile.url({
                                            contract: current.id,
                                        })}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <Paperclip />
                                        {t('erp.contracts.openFile')}
                                    </a>
                                </Button>
                            )
                        }
                    >
                        <p className="mb-3 text-sm text-muted-foreground">
                            <Facts
                                of={[
                                    current.job_title,
                                    t(`erp.contracts.kinds.${current.kind}`),
                                    t('erp.contracts.from', {
                                        date: date(current.starts_on),
                                    }),
                                    current.ends_on &&
                                        t('erp.contracts.until', {
                                            date: date(current.ends_on),
                                        }),
                                ]}
                            />
                        </p>
                        <ContractPay contract={current} />
                    </Panel>
                )}

                {settlements.map((settlement) => (
                    <Panel
                        key={settlement.id}
                        title={t('erp.settlement.title')}
                        action={<PayrollPill status={settlement.status} />}
                    >
                        <SettlementSummary settlement={settlement} />
                    </Panel>
                ))}

                {payslips.data.length === 0 ? (
                    <Empty
                        title={t('erp.payslips.emptyTitle')}
                        text={t('erp.payslips.emptyText')}
                    />
                ) : (
                    <ul className="divide-y rounded-2xl border bg-card">
                        {payslips.data.map((slip) => (
                            <li key={slip.id} className="space-y-3 p-4">
                                <button
                                    type="button"
                                    className="flex w-full flex-wrap items-center gap-3 text-start"
                                    aria-expanded={open === slip.id}
                                    onClick={() =>
                                        setOpen(
                                            open === slip.id ? null : slip.id,
                                        )
                                    }
                                >
                                    <span className="font-medium">
                                        {month(slip.month)}
                                    </span>
                                    <Pill
                                        tone={
                                            slip.status === 'paid'
                                                ? 'good'
                                                : 'info'
                                        }
                                    >
                                        {t(
                                            `erp.payslips.states.${slip.status}`,
                                        )}
                                    </Pill>
                                    <Money
                                        amount={slip.net}
                                        currency={slip.currency}
                                        className="ms-auto font-semibold"
                                    />
                                    <ChevronDown
                                        className={cn(
                                            'size-4 text-muted-foreground',
                                            open === slip.id && 'rotate-180',
                                        )}
                                    />
                                </button>
                                {open === slip.id && (
                                    <PayslipDetails slip={slip} />
                                )}
                            </li>
                        ))}
                    </ul>
                )}
                <Pager page={payslips} />
            </ErpPage>
        </>
    );
}

Payslips.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpPayslips', href: payslipsIndex() },
    ],
};
