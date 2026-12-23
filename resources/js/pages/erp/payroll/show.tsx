import { Head, router, useForm } from '@inertiajs/react';
import { ChevronDown, Download, Plus, RefreshCw, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import {
    ErpPage,
    Facts,
    Field,
    Money,
    Pill,
    useErpFormat,
} from '@/components/erp/bits';
import { ACT, confirmDelete, FormDialog, KEEP } from '@/components/erp/dialogs';
import {
    PayrollPill,
    PayslipDetails,
    RatesNotice,
} from '@/components/erp/payroll';
import { PersonName } from '@/components/erp/people';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { isoDay, trimNumber } from '@/lib/erp';
import { cn } from '@/lib/utils';
import { index as erpHome } from '@/routes/erp';
import {
    approve,
    destroy,
    exportMethod,
    index as payrollIndex,
    pay,
    refresh,
    reopen,
} from '@/routes/erp/payroll';
import { update as setAdvance } from '@/routes/erp/payslips/advance';
import {
    destroy as removeLine,
    store as addLine,
} from '@/routes/erp/payslips/lines';
import type { Payroll, PayrollSettings, Payslip } from '@/types';

type Props = {
    payroll: Payroll;
    payslips: Payslip[];
    settings: PayrollSettings;
};
const PAY_METHODS = ['transfer', 'cash', 'cheque', 'other'] as const;
const MANUAL_KINDS = ['addition', 'deduction'] as const;

type Asking = { slip: Payslip; what: 'line' | 'advance' };

/** One month's salaries, person by person, up to paying them. */
export default function PayrollShow({ payroll, payslips, settings }: Props) {
    const { t } = useTranslation();
    const { date, month } = useErpFormat();
    const [open, setOpen] = useState<number | null>(null);
    const [asking, setAsking] = useState<Asking | null>(null);
    const [paying, setPaying] = useState(false);
    const [busy, setBusy] = useState(false);
    const params = { payroll: payroll.id };
    const title = t('erp.payroll.title', { month: month(payroll.month) });
    const draft = payroll.status === 'draft';

    const act = (url: string, question?: string) => {
        if (!question || window.confirm(question)) {
            router.post(
                url,
                {},
                {
                    ...ACT,
                    onStart: () => setBusy(true),
                    onFinish: () => setBusy(false),
                },
            );
        }
    };

    return (
        <>
            <Head title={title} />
            <ErpPage
                title={title}
                description={
                    <span className="flex flex-wrap items-center gap-2">
                        <PayrollPill status={payroll.status} />
                        <span>
                            <Facts
                                of={[
                                    payroll.approver &&
                                        t('erp.payroll.approvedBy', {
                                            name: payroll.approver.name,
                                            date: date(payroll.approved_on),
                                        }),
                                    payroll.paid_on &&
                                        t('erp.payroll.paidOn', {
                                            date: date(payroll.paid_on),
                                        }),
                                    payroll.method &&
                                        t(
                                            `erp.payments.methods.${payroll.method}`,
                                        ),
                                    payroll.reference,
                                ]}
                            />
                        </span>
                    </span>
                }
                actions={
                    <>
                        <Button variant="outline" asChild>
                            <a href={exportMethod.url(params)}>
                                <Download />
                                {t('erp.payroll.export')}
                            </a>
                        </Button>
                        {draft && (
                            <>
                                <Button
                                    variant="outline"
                                    disabled={busy}
                                    onClick={() => act(refresh.url(params))}
                                >
                                    <RefreshCw />
                                    {t('erp.payroll.refresh')}
                                </Button>
                                <Button
                                    disabled={busy}
                                    onClick={() =>
                                        act(
                                            approve.url(params),
                                            t(
                                                payroll.month_over
                                                    ? 'erp.payroll.confirmApprove'
                                                    : 'erp.payroll.confirmApproveEarly',
                                            ),
                                        )
                                    }
                                >
                                    {t('erp.payroll.approve')}
                                </Button>
                            </>
                        )}
                        {payroll.status === 'approved' && (
                            <>
                                <Button
                                    variant="outline"
                                    disabled={busy}
                                    onClick={() =>
                                        act(
                                            reopen.url(params),
                                            t('erp.payroll.confirmReopen'),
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
                }
            >
                {draft && <RatesNotice settings={settings} />}
                {draft && payroll.counted_to && !payroll.month_over && (
                    <p className="rounded-lg bg-muted px-3 py-2 text-sm">
                        {t('erp.payroll.countedTo', {
                            date: date(payroll.counted_to),
                        })}
                    </p>
                )}

                <dl className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    {(
                        [
                            [t('erp.payslips.gross'), payroll.gross],
                            [
                                t('erp.payslips.deductionsTotal'),
                                payroll.deductions,
                            ],
                            [t('erp.payslips.net'), payroll.net],
                            [t('erp.payroll.employer'), payroll.employer],
                        ] as const
                    ).map(([label, amount], i) => (
                        <Total key={label} label={label} strong={i === 2}>
                            <Money
                                amount={amount}
                                currency={payroll.currency}
                            />
                        </Total>
                    ))}
                </dl>

                <ul className="divide-y rounded-2xl border bg-card">
                    {payslips.map((slip) => (
                        <Row
                            key={slip.id}
                            slip={slip}
                            open={open === slip.id}
                            onToggle={() =>
                                setOpen(open === slip.id ? null : slip.id)
                            }
                            onAsk={(what) => setAsking({ slip, what })}
                        />
                    ))}
                </ul>

                {draft && (
                    <Button
                        variant="ghost"
                        size="sm"
                        className="w-fit text-destructive"
                        onClick={() =>
                            confirmDelete(
                                t('erp.payroll.confirmDelete'),
                                destroy.url(params),
                            )
                        }
                    >
                        <Trash2 />
                        {t('erp.payroll.delete')}
                    </Button>
                )}
            </ErpPage>

            {asking?.what === 'line' && (
                <LineDialog
                    slip={asking.slip}
                    onClose={() => setAsking(null)}
                />
            )}
            {asking?.what === 'advance' && (
                <AdvanceDialog
                    slip={asking.slip}
                    onClose={() => setAsking(null)}
                />
            )}
            {paying && (
                <PayDialog payroll={payroll} onClose={() => setPaying(false)} />
            )}
        </>
    );
}

function Total({
    label,
    strong,
    children,
}: {
    label: string;
    strong: boolean;
    children: ReactNode;
}) {
    return (
        <div
            className={cn(
                'rounded-2xl border bg-card p-4',
                strong && 'border-primary/40 bg-primary/5',
            )}
        >
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="mt-1 font-semibold sm:text-lg">{children}</dd>
        </div>
    );
}

function Row({
    slip,
    open,
    onToggle,
    onAsk,
}: {
    slip: Payslip;
    open: boolean;
    onToggle: () => void;
    onAsk: (what: Asking['what']) => void;
}) {
    const { t } = useTranslation();
    const { facts } = slip;
    const person = slip.user ?? { name: slip.person_name, avatar_url: null };
    // One postponed to nothing has no line, but can come back.
    const hasAdvance =
        slip.advance_amount !== null ||
        slip.lines.some((line) => line.kind === 'advance');

    return (
        <li className="space-y-3 p-4">
            <button
                type="button"
                className="flex w-full flex-wrap items-center gap-x-4 gap-y-2 text-start"
                aria-expanded={open}
                onClick={onToggle}
            >
                <span className="min-w-0 flex-1 basis-28">
                    <PersonName person={person} note={slip.job_title} />
                </span>
                <span className="flex flex-wrap gap-1.5 empty:hidden">
                    {facts.warnings.map((warning) => (
                        <Pill
                            key={warning}
                            tone={warning === 'inactive' ? 'warn' : 'bad'}
                        >
                            {t(`erp.payroll.warnings.${warning}`)}
                        </Pill>
                    ))}
                    {facts.absent_days > 0 && (
                        <Pill tone="neutral">
                            {t('erp.payroll.absent', { n: facts.absent_days })}
                        </Pill>
                    )}
                </span>
                <Money
                    amount={slip.net}
                    currency={slip.currency}
                    className="font-semibold"
                />
                <ChevronDown
                    className={cn(
                        'size-4 shrink-0 text-muted-foreground',
                        open && 'rotate-180',
                    )}
                />
            </button>
            {open && (
                <PayslipDetails
                    slip={slip}
                    onRemove={
                        slip.can.change
                            ? (line) =>
                                  confirmDelete(
                                      t('erp.payroll.confirmRemoveLine'),
                                      removeLine.url({
                                          payslip: slip.id,
                                          line: line.id,
                                      }),
                                  )
                            : undefined
                    }
                >
                    {slip.can.change && (
                        <>
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => onAsk('line')}
                            >
                                <Plus />
                                {t('erp.payroll.addLine')}
                            </Button>
                            {hasAdvance && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => onAsk('advance')}
                                >
                                    {t('erp.payroll.changeAdvance')}
                                </Button>
                            )}
                        </>
                    )}
                </PayslipDetails>
            )}
        </li>
    );
}

/** A bonus, or something taken off, this month only. */
function LineDialog({ slip, onClose }: { slip: Payslip; onClose: () => void }) {
    const { t } = useTranslation();
    const form = useForm({ kind: 'addition', label: '', amount: '' });
    const errors = form.errors as Partial<Record<string, string>>;

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t('erp.payroll.addLine')}
            description={
                <>
                    <bdi>{slip.user?.name ?? slip.person_name}</bdi>
                    {'. '}
                    {t('erp.payroll.addLineHelp')}
                </>
            }
            processing={form.processing}
            onSubmit={() =>
                form.post(addLine.url({ payslip: slip.id }), {
                    ...KEEP,
                    onSuccess: onClose,
                })
            }
            error={errors.payroll ?? errors.payslip}
        >
            <div className="grid grid-cols-2 gap-4">
                <Field
                    id="li-kind"
                    label={t('erp.payroll.lineKind')}
                    error={errors.kind}
                >
                    <NativeSelect
                        id="li-kind"
                        value={form.data.kind}
                        onChange={(e) => form.setData('kind', e.target.value)}
                    >
                        {MANUAL_KINDS.map((kind) => (
                            <option key={kind} value={kind}>
                                {t(`erp.payroll.lines.${kind}`)}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    id="li-amount"
                    label={t('erp.expenses.amountIn', {
                        currency: slip.currency,
                    })}
                    error={errors.amount}
                >
                    <Input
                        id="li-amount"
                        inputMode="decimal"
                        dir="ltr"
                        required
                        value={form.data.amount}
                        onChange={(e) => form.setData('amount', e.target.value)}
                    />
                </Field>
                <Field
                    id="li-label"
                    label={t('erp.payroll.lineLabel')}
                    error={errors.label}
                    hint={t('erp.payroll.lineLabelHint')}
                    className="col-span-2"
                >
                    <Input
                        id="li-label"
                        dir="auto"
                        required
                        maxLength={160}
                        value={form.data.label}
                        onChange={(e) => form.setData('label', e.target.value)}
                    />
                </Field>
            </div>
        </FormDialog>
    );
}

/** Another amount off for advances than the schedule says. */
function AdvanceDialog({
    slip,
    onClose,
}: {
    slip: Payslip;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const now = slip.lines
        .filter((line) => line.kind === 'advance')
        .reduce((sum, line) => sum + Number(line.amount), 0);
    const form = useForm({
        amount: trimNumber(slip.advance_amount ?? now.toFixed(2)),
    });
    const errors = form.errors as Partial<Record<string, string>>;
    const save = (amount: string | null) => {
        form.transform(() => ({ amount }));
        form.put(setAdvance.url({ payslip: slip.id }), {
            ...KEEP,
            onSuccess: onClose,
        });
    };

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t('erp.payroll.changeAdvance')}
            description={t('erp.payroll.changeAdvanceHelp')}
            processing={form.processing}
            onSubmit={() => save(form.data.amount || '0')}
            error={errors.payroll}
        >
            <Field
                id="av-amount"
                label={t('erp.expenses.amountIn', { currency: slip.currency })}
                error={errors.amount}
            >
                <Input
                    id="av-amount"
                    inputMode="decimal"
                    dir="ltr"
                    value={form.data.amount}
                    onChange={(e) => form.setData('amount', e.target.value)}
                />
            </Field>
            {slip.advance_amount !== null && (
                <Button
                    type="button"
                    variant="link"
                    size="sm"
                    className="w-fit px-0"
                    onClick={() => save(null)}
                >
                    {t('erp.payroll.advanceSchedule')}
                </Button>
            )}
        </FormDialog>
    );
}

function PayDialog({
    payroll,
    onClose,
}: {
    payroll: Payroll;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({
        paid_on: isoDay(),
        method: 'transfer',
        reference: '',
    });
    const errors = form.errors as Partial<Record<string, string>>;

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t('erp.payroll.pay')}
            description={
                <>
                    <Money amount={payroll.net} currency={payroll.currency} />
                    <span className="mt-1 block">
                        {t('erp.payroll.payHelp')}
                    </span>
                </>
            }
            submitLabel={t('erp.payroll.pay')}
            processing={form.processing}
            onSubmit={() =>
                form.post(pay.url({ payroll: payroll.id }), {
                    ...KEEP,
                    onSuccess: onClose,
                })
            }
            error={errors.payroll}
        >
            <div className="grid grid-cols-2 gap-4">
                <Field
                    id="pa-day"
                    label={t('erp.leave.day')}
                    error={errors.paid_on}
                >
                    <Input
                        id="pa-day"
                        type="date"
                        required
                        value={form.data.paid_on}
                        onChange={(e) =>
                            form.setData('paid_on', e.target.value)
                        }
                    />
                </Field>
                <Field
                    id="pa-method"
                    label={t('erp.advances.method')}
                    error={errors.method}
                >
                    <NativeSelect
                        id="pa-method"
                        value={form.data.method}
                        onChange={(e) => form.setData('method', e.target.value)}
                    >
                        {PAY_METHODS.map((one) => (
                            <option key={one} value={one}>
                                {t(`erp.payments.methods.${one}`)}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    id="pa-ref"
                    label={t('erp.advances.reference')}
                    error={errors.reference}
                    className="col-span-2"
                >
                    <Input
                        id="pa-ref"
                        dir="auto"
                        maxLength={120}
                        value={form.data.reference}
                        onChange={(e) =>
                            form.setData('reference', e.target.value)
                        }
                    />
                </Field>
            </div>
        </FormDialog>
    );
}

PayrollShow.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpPayroll', href: payrollIndex() },
    ],
};
