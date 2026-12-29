import { Head, Link, router } from '@inertiajs/react';
import { Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    ErpPage,
    Facts,
    Money,
    Panel,
    useErpFormat,
} from '@/components/erp/bits';
import { ACT, confirmDelete } from '@/components/erp/dialogs';
import { PayoutDialog } from '@/components/erp/payout';
import { PayrollPill, RatesNotice } from '@/components/erp/payroll';
import {
    SettlementDialog,
    SettlementSummary,
} from '@/components/erp/settlement';
import { Button } from '@/components/ui/button';
import { index as erpHome } from '@/routes/erp';
import {
    index as contractsIndex,
    show as showPerson,
} from '@/routes/erp/contracts';
import { approve, destroy, pay, reopen } from '@/routes/erp/settlements';
import type {
    LeavingReason,
    PayrollSettings,
    Settlement,
    SettlementStart,
} from '@/types';

type Props = {
    settlement: Settlement;
    suggested: SettlementStart;
    reasons: LeavingReason[];
    /** Whether their last salary is approved in payroll. */
    salary_done: boolean;
    settings: PayrollSettings;
};

/** What someone who left is owed, from a draft up to paying it. */
export default function SettlementPage({
    settlement,
    suggested,
    reasons,
    salary_done: salaryDone,
    settings,
}: Props) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const [editing, setEditing] = useState(false);
    const [paying, setPaying] = useState(false);
    const params = { settlement: settlement.id };
    const draft = settlement.status === 'draft';
    const can = settlement.can.change;
    const name = settlement.user?.name ?? settlement.person_name;

    const act = (url: string, question: string) => {
        if (window.confirm(question)) {
            router.post(url, {}, ACT);
        }
    };

    return (
        <>
            <Head title={`${t('erp.settlement.title')}: ${name}`} />
            <ErpPage
                title={t('erp.settlement.title')}
                description={
                    <span className="flex flex-wrap items-center gap-2">
                        <PayrollPill status={settlement.status} />
                        {settlement.user ? (
                            <Link
                                href={showPerson({ user: settlement.user.id })}
                                className="font-medium text-foreground underline underline-offset-4"
                            >
                                <bdi>{name}</bdi>
                            </Link>
                        ) : (
                            <bdi>{name}</bdi>
                        )}
                        <span>
                            <Facts
                                of={[
                                    settlement.job_title,
                                    settlement.approver &&
                                        t('erp.payroll.approvedBy', {
                                            name: settlement.approver.name,
                                            date: date(settlement.approved_on),
                                        }),
                                    settlement.paid_on &&
                                        t('erp.payroll.paidOn', {
                                            date: date(settlement.paid_on),
                                        }),
                                    settlement.method &&
                                        t(
                                            `erp.payments.methods.${settlement.method}`,
                                        ),
                                    settlement.reference,
                                ]}
                            />
                        </span>
                    </span>
                }
                actions={
                    can && (
                        <>
                            {draft && (
                                <>
                                    <Button
                                        variant="outline"
                                        onClick={() => setEditing(true)}
                                    >
                                        <Pencil />
                                        {t('erp.document.edit')}
                                    </Button>
                                    <Button
                                        onClick={() =>
                                            act(
                                                approve.url(params),
                                                t(
                                                    'erp.settlement.confirmApprove',
                                                ),
                                            )
                                        }
                                    >
                                        {t('erp.payroll.approve')}
                                    </Button>
                                </>
                            )}
                            {settlement.status === 'approved' && (
                                <>
                                    <Button
                                        variant="outline"
                                        onClick={() =>
                                            act(
                                                reopen.url(params),
                                                t(
                                                    'erp.settlement.confirmReopen',
                                                ),
                                            )
                                        }
                                    >
                                        {t('erp.payroll.reopen')}
                                    </Button>
                                    <Button onClick={() => setPaying(true)}>
                                        {t('erp.payroll.pay')}
                                    </Button>
                                </>
                            )}
                        </>
                    )
                }
            >
                {draft && <RatesNotice settings={settings} />}
                {settlement.status !== 'paid' && (
                    <ul className="space-y-1 rounded-lg bg-muted px-3 py-2 text-sm empty:hidden">
                        {settlement.facts.due_on && (
                            <li>
                                {t('erp.settlement.due', {
                                    date: date(settlement.facts.due_on),
                                })}
                            </li>
                        )}
                        {!salaryDone && <li>{t('erp.settlement.noSalary')}</li>}
                        {Number(settlement.facts.owed) > 0 && (
                            <li>
                                {t('erp.settlement.owed')}{' '}
                                <Money
                                    amount={settlement.facts.owed}
                                    currency={settlement.currency}
                                />
                            </li>
                        )}
                    </ul>
                )}
                <Panel className="max-w-2xl">
                    <SettlementSummary settlement={settlement} />
                    {settlement.note && (
                        <p
                            dir="auto"
                            className="mt-4 border-t pt-3 text-sm whitespace-pre-line"
                        >
                            {settlement.note}
                        </p>
                    )}
                </Panel>
                {draft && can && (
                    <Button
                        variant="ghost"
                        size="sm"
                        className="w-fit text-destructive"
                        onClick={() =>
                            confirmDelete(
                                t('erp.settlement.confirmDelete'),
                                destroy.url(params),
                            )
                        }
                    >
                        <Trash2 />
                        {t('erp.payroll.delete')}
                    </Button>
                )}
            </ErpPage>
            {editing && (
                <SettlementDialog
                    contractId={settlement.contract_id}
                    settlement={settlement}
                    start={suggested}
                    reasons={reasons}
                    onClose={() => setEditing(false)}
                />
            )}
            {paying && (
                <PayoutDialog
                    url={pay.url(params)}
                    amount={settlement.total}
                    currency={settlement.currency}
                    help={t('erp.settlement.payHelp')}
                    onClose={() => setPaying(false)}
                />
            )}
        </>
    );
}

SettlementPage.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpContracts', href: contractsIndex() },
    ],
};
