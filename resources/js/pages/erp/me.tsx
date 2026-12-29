import { Head, Link } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import {
    ErpPage,
    Facts,
    Money,
    Panel,
    useErpFormat,
} from '@/components/erp/bits';
import {
    BalanceBar,
    ClockCard,
    LeavePill,
    useDays,
} from '@/components/erp/people';
import { Button } from '@/components/ui/button';
import { formatDuration } from '@/lib/duration';
import { index as erpHome, me } from '@/routes/erp';
import { index as advances } from '@/routes/erp/advances';
import { index as attendance, setup } from '@/routes/erp/attendance';
import { index as expenses } from '@/routes/erp/expenses';
import { index as home } from '@/routes/erp/home';
import { index as leave } from '@/routes/erp/leave';
import { index as payslips } from '@/routes/erp/payslips';
import type { MyErp } from '@/types';

/** Everything in the ERP that is the person's own, on one page. */
export default function Me({ mine }: { mine: MyErp }) {
    const { t } = useTranslation();
    const days = useDays();
    const { date, month } = useErpFormat();
    const { totals } = mine.attendance;
    const review = [
        ['leave', mine.review.leave, leave],
        ['home', mine.review.home, home],
        ['devices', mine.review.devices, setup],
        ['advances', mine.review.advances, advances],
        ['expenses', mine.review.expenses, expenses],
    ] as const;
    const waiting = review.filter(([, count]) => count > 0);

    return (
        <>
            <Head title={t('nav.erpMe')} />
            <ErpPage
                title={t('nav.erpMe')}
                description={t('erp.me.description')}
            >
                {waiting.length > 0 && (
                    <Panel title={t('erp.me.waiting')}>
                        <div className="flex flex-wrap gap-2">
                            {waiting.map(([kind, count, page]) => (
                                <Button
                                    key={kind}
                                    variant="outline"
                                    size="sm"
                                    asChild
                                >
                                    <Link
                                        href={page(
                                            {},
                                            { query: { view: 'review' } },
                                        )}
                                    >
                                        {t(`erp.me.review.${kind}`)}
                                        <span className="rounded-full bg-primary px-1.5 text-xs text-primary-foreground">
                                            {count}
                                        </span>
                                    </Link>
                                </Button>
                            ))}
                        </div>
                    </Panel>
                )}

                {mine.attendance.enabled && (
                    <ClockCard
                        open={mine.attendance.open}
                        today={mine.attendance.today}
                        check={mine.attendance.check}
                    />
                )}

                <div className="grid gap-4 lg:grid-cols-2">
                    <Panel
                        title={t('erp.me.balances')}
                        action={
                            <More
                                href={leave({}, { query: { view: 'mine' } })}
                                label={t('erp.leave.ask')}
                            />
                        }
                    >
                        <div className="grid gap-4">
                            {mine.leave.balances.map((balance) => (
                                <BalanceBar
                                    key={balance.type_id}
                                    name={balance.name}
                                    balance={balance}
                                />
                            ))}
                        </div>
                    </Panel>

                    <Panel title={t('erp.me.nextLeave')}>
                        {mine.leave.next.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('erp.me.noLeave')}
                            </p>
                        ) : (
                            <ul className="divide-y">
                                {mine.leave.next.map((request) => (
                                    <li
                                        key={request.id}
                                        className="flex items-center gap-3 py-2.5 first:pt-0 last:pb-0"
                                    >
                                        <div className="me-auto min-w-0">
                                            <p className="text-sm font-medium">
                                                {date(request.starts_on)}
                                            </p>
                                            <p className="text-sm text-muted-foreground">
                                                <Facts
                                                    of={[
                                                        request.type.name,
                                                        days(request.days),
                                                    ]}
                                                />
                                            </p>
                                        </div>
                                        <LeavePill status={request.status} />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>

                    {mine.attendance.enabled && (
                        <Panel
                            title={t('erp.me.month')}
                            action={
                                <More
                                    href={attendance()}
                                    label={t('erp.me.details')}
                                />
                            }
                        >
                            <dl className="grid grid-cols-2 gap-4 sm:grid-cols-4">
                                <Figure
                                    label={t('erp.attendance.present')}
                                    value={totals.present}
                                />
                                <Figure
                                    label={t('erp.attendance.late')}
                                    value={totals.late}
                                />
                                <Figure
                                    label={t('erp.attendance.absent')}
                                    value={totals.absent}
                                />
                                <Figure
                                    label={t('erp.attendance.hours')}
                                    value={formatDuration(totals.seconds)}
                                />
                            </dl>
                        </Panel>
                    )}

                    <Panel title={t('erp.me.money')}>
                        <ul className="divide-y text-sm">
                            {mine.payslip && (
                                <MoneyRow
                                    href={payslips()}
                                    label={t('erp.me.salary', {
                                        month: month(mine.payslip.month),
                                    })}
                                    amount={mine.payslip.net}
                                    currency={mine.payslip.currency}
                                    note={t(
                                        `erp.payslips.states.${mine.payslip.status}`,
                                    )}
                                />
                            )}
                            <MoneyRow
                                href={advances({}, { query: { view: 'mine' } })}
                                label={t('erp.me.advanceLeft')}
                                amount={mine.advances.outstanding}
                                currency={mine.currency}
                            />
                            <MoneyRow
                                href={expenses({}, { query: { view: 'mine' } })}
                                label={t('erp.me.toReimburse')}
                                amount={mine.expenses.to_reimburse}
                                currency={mine.currency}
                                note={
                                    mine.expenses.waiting > 0
                                        ? t('erp.me.expensesWaiting', {
                                              n: mine.expenses.waiting,
                                          })
                                        : undefined
                                }
                            />
                        </ul>
                    </Panel>
                </div>
            </ErpPage>
        </>
    );
}

type Href = Parameters<typeof Link>[0]['href'];

function More({ href, label }: { href: Href; label: string }) {
    return (
        <Link href={href} className="text-sm text-primary hover:underline">
            {label}
        </Link>
    );
}

function Figure({ label, value }: { label: string; value: ReactNode }) {
    return (
        <div>
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="text-lg font-semibold whitespace-nowrap tabular-nums">
                <bdi>{value}</bdi>
            </dd>
        </div>
    );
}

function MoneyRow({
    href,
    label,
    amount,
    currency,
    note,
}: {
    href: Href;
    label: string;
    amount: string;
    currency: string;
    note?: string;
}) {
    return (
        <li>
            <Link
                href={href}
                className="flex items-center gap-3 py-2.5 hover:text-primary"
            >
                <span className="me-auto">
                    {label}
                    {note && (
                        <span className="block text-xs text-muted-foreground">
                            {note}
                        </span>
                    )}
                </span>
                <Money
                    amount={amount}
                    currency={currency}
                    className="font-semibold"
                />
                <ChevronLeft className="size-4 text-muted-foreground ltr:rotate-180" />
            </Link>
        </li>
    );
}

Me.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpMe', href: me() },
    ],
};
