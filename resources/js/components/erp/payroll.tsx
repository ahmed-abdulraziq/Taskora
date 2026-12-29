import { Link } from '@inertiajs/react';
import { Download, ShieldAlert, ShieldCheck, Trash2 } from 'lucide-react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Facts, Money, Pill, useErpFormat } from '@/components/erp/bits';
import { useDays } from '@/components/erp/people';
import { Button } from '@/components/ui/button';
import { trimNumber } from '@/lib/erp';
import { settings as payrollSettings } from '@/routes/erp/payroll';
import { pdf } from '@/routes/erp/payslips';
import type {
    Contract,
    ContractAlert,
    PayrollSettings,
    PayrollStatus,
    Payslip,
    PayslipLine,
} from '@/types';

const STATUS_TONES = {
    draft: 'neutral',
    approved: 'info',
    paid: 'good',
} as const;

export function PayrollPill({ status }: { status: PayrollStatus }) {
    const { t } = useTranslation();

    return (
        <Pill tone={STATUS_TONES[status]}>
            {t(`erp.payroll.states.${status}`)}
        </Pill>
    );
}

const ALERT_TONES: Record<ContractAlert['kind'], 'warn' | 'bad'> = {
    none: 'bad',
    finished: 'bad',
    inactive: 'bad',
    ending: 'warn',
    probation: 'warn',
    no_iban: 'warn',
    id_ending: 'warn',
    id_expired: 'bad',
};

/** What a contract or an employee's details need someone to do. */
export function ContractAlerts({ alerts }: { alerts: ContractAlert[] }) {
    const { t } = useTranslation();
    const { date } = useErpFormat();

    return alerts.map((alert) => (
        <Pill key={alert.kind} tone={ALERT_TONES[alert.kind]}>
            {t(`erp.contracts.alerts.${alert.kind}`, {
                date: date(alert.date),
            })}
        </Pill>
    ));
}

/**
 * Whether an accountant checked the rates. Said wherever someone is about
 * to pay by them.
 */
export function RatesNotice({
    settings,
    onReview,
}: {
    settings: PayrollSettings;
    /** On the settings page, where it's recorded. */
    onReview?: () => void;
}) {
    const { t } = useTranslation();
    const { date } = useErpFormat();

    if (settings.country && settings.reviewer) {
        return onReview ? (
            <p className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                <ShieldCheck className="size-4 text-emerald-600" />
                {t('erp.payroll.reviewed', {
                    name: settings.reviewer,
                    date: date(settings.reviewed_on),
                })}
            </p>
        ) : null;
    }

    return (
        <div
            role="note"
            className="flex flex-wrap items-center gap-3 rounded-2xl border border-amber-500/40 bg-amber-500/10 p-4 text-sm"
        >
            <ShieldAlert className="size-5 shrink-0 text-amber-700 dark:text-amber-300" />
            <div className="me-auto min-w-0 flex-1 basis-60">
                <p className="font-medium">
                    {t(
                        settings.country
                            ? 'erp.payroll.notReviewed'
                            : 'erp.payroll.noCountry',
                    )}
                </p>
                <p className="text-muted-foreground">
                    {t(
                        settings.country
                            ? 'erp.payroll.notReviewedHelp'
                            : 'erp.payroll.noCountryHelp',
                    )}
                </p>
            </div>
            {settings.country && onReview && (
                <Button size="sm" onClick={onReview}>
                    {t('erp.payroll.review')}
                </Button>
            )}
            {!onReview && (
                <Button size="sm" variant="outline" asChild>
                    <Link href={payrollSettings()}>
                        {t('erp.payroll.openSettings')}
                    </Link>
                </Button>
            )}
        </div>
    );
}

/** The parts of a contract's monthly pay, adding up to its total. */
export function ContractPay({ contract }: { contract: Contract }) {
    const { t } = useTranslation();
    const parts = (['basic', 'housing', 'transport', 'other'] as const).filter(
        (part) => Number(contract[part]) > 0,
    );

    return (
        <dl className="max-w-md space-y-1 text-sm">
            {parts.map((part) => (
                <Amount key={part} label={t(`erp.payroll.lines.${part}`)}>
                    <Money
                        amount={contract[part]}
                        currency={contract.currency}
                    />
                </Amount>
            ))}
            <Amount label={t('erp.contracts.gross')} strong>
                <Money amount={contract.gross} currency={contract.currency} />
            </Amount>
        </dl>
    );
}

function Amount({
    label,
    strong = false,
    children,
}: {
    label: ReactNode;
    strong?: boolean;
    children: ReactNode;
}) {
    return (
        <div
            className={
                strong
                    ? 'flex gap-3 border-t pt-1.5 font-semibold'
                    : 'flex gap-3'
            }
        >
            <dt className="me-auto min-w-0">{label}</dt>
            <dd className="flex items-center gap-1">{children}</dd>
        </div>
    );
}

/** A payslip line by line, with where each amount came from. */
export function PayslipDetails({
    slip,
    onRemove,
    children,
}: {
    slip: Payslip;
    onRemove?: (line: PayslipLine) => void;
    children?: ReactNode;
}) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const days = useDays();
    const { facts } = slip;

    const why = (line: PayslipLine): string | null => {
        switch (line.kind) {
            case 'absence':
                return days(facts.absent_days);
            case 'unpaid_leave':
                return days(facts.unpaid_days);
            case 'sick_leave':
                return facts.reduced_days
                    .map((part) =>
                        t('erp.payslips.daysAt', {
                            days: days(part.days),
                            percent: trimNumber(part.percent),
                        }),
                    )
                    .join(t('erp.comma'));
            case 'overtime':
                return t('erp.payslips.hours', {
                    n: Object.values(slip.overtime).reduce(
                        (sum, hours) => sum + Number(hours),
                        0,
                    ),
                });
            case 'insurance':
                return facts.insurance && facts.insurance_wage
                    ? t('erp.payslips.rateOf', {
                          rate: trimNumber(facts.insurance.employee),
                          wage: Number(facts.insurance_wage).toLocaleString(
                              'en',
                          ),
                      })
                    : null;
            default:
                return null;
        }
    };

    const list = (side: PayslipLine['side']) =>
        slip.lines
            .filter((line) => line.side === side)
            .map((line) => {
                const note = why(line);

                return (
                    <Amount
                        key={line.id}
                        label={
                            <>
                                <bdi>
                                    {line.label ??
                                        t(`erp.payroll.lines.${line.kind}`)}
                                </bdi>
                                {note && (
                                    <span className="text-muted-foreground">
                                        {' '}
                                        (<bdi>{note}</bdi>)
                                    </span>
                                )}
                            </>
                        }
                    >
                        <Money amount={line.amount} currency={slip.currency} />
                        {line.manual && onRemove && (
                            <Button
                                variant="ghost"
                                size="icon"
                                className="size-6 text-destructive"
                                aria-label={t('erp.payroll.removeLine')}
                                onClick={() => onRemove(line)}
                            >
                                <Trash2 className="size-3.5" />
                            </Button>
                        )}
                    </Amount>
                );
            });
    const earned = list('earning');
    const taken = list('deduction');

    return (
        <div className="space-y-4 rounded-xl bg-muted/50 p-4 text-sm">
            <div className="grid gap-x-8 gap-y-4 md:grid-cols-2">
                <div>
                    <h3 className="mb-1.5 font-medium">
                        {t('erp.payslips.earnings')}
                    </h3>
                    <dl className="space-y-1">
                        {earned}
                        <Amount label={t('erp.payslips.gross')} strong>
                            <Money
                                amount={slip.gross}
                                currency={slip.currency}
                            />
                        </Amount>
                    </dl>
                </div>
                <div>
                    <h3 className="mb-1.5 font-medium">
                        {t('erp.payslips.deductions')}
                    </h3>
                    {taken.length === 0 ? (
                        <p className="text-muted-foreground">
                            {t('erp.payslips.noDeductions')}
                        </p>
                    ) : (
                        <dl className="space-y-1">
                            {taken}
                            <Amount
                                label={t('erp.payslips.deductionsTotal')}
                                strong
                            >
                                <Money
                                    amount={slip.deductions}
                                    currency={slip.currency}
                                />
                            </Amount>
                        </dl>
                    )}
                </div>
            </div>
            <div className="flex flex-wrap items-center gap-x-4 gap-y-2 border-t pt-3">
                <div className="me-auto min-w-0 space-y-0.5 text-muted-foreground">
                    {Number(slip.employer) > 0 && (
                        <p>
                            {t('erp.payslips.employer')}{' '}
                            <Money
                                amount={slip.employer}
                                currency={slip.currency}
                            />
                        </p>
                    )}
                    <p>
                        <Facts
                            of={[
                                t('erp.payslips.daysOf', {
                                    days: facts.days,
                                    basis: facts.basis,
                                }),
                                facts.late_days > 0 &&
                                    t('erp.payslips.late', {
                                        days: days(facts.late_days),
                                        minutes: facts.late_minutes,
                                    }),
                                slip.paid_on &&
                                    t('erp.payroll.paidOn', {
                                        date: date(slip.paid_on),
                                    }),
                            ]}
                        />
                    </p>
                </div>
                {children}
                <Button size="sm" variant="outline" asChild>
                    <a href={pdf.url({ payslip: slip.id })}>
                        <Download />
                        {t('erp.document.pdf')}
                    </a>
                </Button>
            </div>
        </div>
    );
}
