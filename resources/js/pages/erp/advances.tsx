import { Head, router, useForm } from '@inertiajs/react';
import { ChevronDown, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Empty,
    ErpPage,
    Facts,
    Field,
    Money,
    Pager,
    Pill,
    useErpFormat,
    ViewTabs,
} from '@/components/erp/bits';
import {
    ACT,
    confirmDelete,
    FormDialog,
    KEEP,
    ReasonDialog,
} from '@/components/erp/dialogs';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { addMonths } from '@/lib/calendar';
import { formatMoney, trimNumber } from '@/lib/erp';
import { cn } from '@/lib/utils';
import { index as erpHome } from '@/routes/erp';
import {
    approve,
    cancel,
    index as advancesIndex,
    pay,
    reject,
    store,
} from '@/routes/erp/advances';
import {
    destroy as destroyRepayment,
    store as storeRepayment,
} from '@/routes/erp/advances/repayments';
import type { Advance, AdvanceStatus, Paginated } from '@/types';

const VIEWS = ['mine', 'review', 'all'] as const;
const STATUSES = [
    'submitted',
    'approved',
    'paid',
    'settled',
    'rejected',
    'cancelled',
] as const;
const TONES = {
    submitted: 'warn',
    approved: 'info',
    paid: 'info',
    settled: 'good',
    rejected: 'bad',
    cancelled: 'neutral',
} as const;
const PAY_METHODS = ['transfer', 'cash', 'cheque', 'other'] as const;
const REPAY_METHODS = ['salary', 'cash', 'transfer', 'other'] as const;

type View = (typeof VIEWS)[number];
type Props = {
    advances: Paginated<Advance>;
    filters: { view: View; status: AdvanceStatus | null };
    runs: boolean;
    waiting: number;
    outstanding: string;
    currency: string;
    today: string;
};
type Step = { advance: Advance; what: 'approve' | 'reject' | 'pay' | 'repay' };

/** Everyone's own advances, and all of them for whoever runs them. */
export default function Advances({
    advances,
    filters,
    runs,
    waiting,
    outstanding,
    currency,
    today,
}: Props) {
    const { t } = useTranslation();
    const [asking, setAsking] = useState(false);
    const [step, setStep] = useState<Step | null>(null);
    const close = () => setStep(null);

    const go = (next: Partial<Props['filters']>) => {
        const query = Object.fromEntries(
            Object.entries({ ...filters, ...next }).filter(([, v]) => v),
        );
        router.get(advancesIndex.url(), query, {
            preserveScroll: true,
            preserveState: true,
        });
    };

    return (
        <>
            <Head title={t('nav.erpAdvances')} />
            <ErpPage
                title={t('nav.erpAdvances')}
                description={t('erp.advances.description')}
                actions={
                    <Button onClick={() => setAsking(true)}>
                        <Plus />
                        {t('erp.advances.ask')}
                    </Button>
                }
            >
                <div className="flex flex-wrap items-center gap-2">
                    {runs && (
                        <ViewTabs
                            views={VIEWS.map((value) => ({
                                value,
                                label: t(`erp.advances.views.${value}`),
                            }))}
                            value={filters.view}
                            waiting={waiting}
                            onChange={(view) => go({ view, status: null })}
                        />
                    )}
                    {filters.view !== 'review' && (
                        <NativeSelect
                            className="w-auto"
                            aria-label={t('erp.document.state')}
                            value={filters.status ?? ''}
                            onChange={(e) =>
                                go({
                                    status: (e.target.value ||
                                        null) as AdvanceStatus | null,
                                })
                            }
                        >
                            <option value="">
                                {t('erp.document.allStates')}
                            </option>
                            {STATUSES.map((status) => (
                                <option key={status} value={status}>
                                    {t(`erp.advances.states.${status}`)}
                                </option>
                            ))}
                        </NativeSelect>
                    )}
                    <p className="ms-auto text-sm">
                        <span className="text-muted-foreground">
                            {t(
                                filters.view === 'mine'
                                    ? 'erp.advances.iOwe'
                                    : 'erp.advances.allOwe',
                            )}
                        </span>{' '}
                        <Money
                            amount={outstanding}
                            currency={currency}
                            className="font-semibold"
                        />
                    </p>
                </div>

                {advances.data.length === 0 ? (
                    <Empty
                        title={t(
                            filters.view === 'review'
                                ? 'erp.advances.nothingWaiting'
                                : 'erp.advances.emptyTitle',
                        )}
                    />
                ) : (
                    <ul className="divide-y rounded-2xl border bg-card">
                        {advances.data.map((advance) => (
                            <Row
                                key={advance.id}
                                advance={advance}
                                showPerson={filters.view !== 'mine'}
                                onStep={(what) => setStep({ advance, what })}
                            />
                        ))}
                    </ul>
                )}
                <Pager page={advances} />
            </ErpPage>

            {asking && (
                <TermsDialog
                    advance={null}
                    currency={currency}
                    today={today}
                    onClose={() => setAsking(false)}
                />
            )}
            {step?.what === 'approve' && (
                <TermsDialog
                    advance={step.advance}
                    currency={step.advance.currency}
                    today={today}
                    onClose={close}
                />
            )}
            {(step?.what === 'pay' || step?.what === 'repay') && (
                <MoneyDialog
                    advance={step.advance}
                    repaying={step.what === 'repay'}
                    today={today}
                    onClose={close}
                />
            )}
            <ReasonDialog
                url={
                    step?.what === 'reject'
                        ? reject.url({ advance: step.advance.id })
                        : ''
                }
                field="note"
                open={step?.what === 'reject'}
                onClose={close}
                title={t('erp.advances.rejectTitle')}
                description={t('erp.people.noteHelp')}
                label={t('erp.people.note')}
                submitLabel={t('erp.people.reject')}
            />
        </>
    );
}

function Row({
    advance,
    showPerson,
    onStep,
}: {
    advance: Advance;
    showPerson: boolean;
    onStep: (what: Step['what']) => void;
}) {
    const { t } = useTranslation();
    const { date, month } = useErpFormat();
    const [more, setMore] = useState(false);
    const { can, status } = advance;
    const out = status === 'paid' || status === 'settled';

    return (
        <li className="space-y-3 p-4">
            <div className="flex flex-wrap items-start gap-x-4 gap-y-2">
                <div className="me-auto min-w-0 flex-1 basis-60 space-y-1">
                    <p className="flex flex-wrap items-center gap-2">
                        {showPerson && (
                            <span className="font-medium" dir="auto">
                                {advance.user?.name ??
                                    t('erp.people.someoneGone')}
                            </span>
                        )}
                        <Money
                            amount={advance.amount}
                            currency={advance.currency}
                            className={cn(
                                'font-semibold',
                                showPerson && 'font-normal',
                            )}
                        />
                        <Pill tone={TONES[status]}>
                            {t(`erp.advances.states.${status}`)}
                        </Pill>
                    </p>
                    <p className="text-sm text-muted-foreground">
                        <Facts
                            of={[
                                t('erp.advances.installmentsFrom', {
                                    n: advance.installments,
                                    month: month(advance.first_month),
                                }),
                                advance.paid_on &&
                                    t('erp.advances.paidOn', {
                                        date: date(advance.paid_on),
                                    }),
                            ]}
                        />
                    </p>
                    {advance.reason && (
                        <p className="text-sm" dir="auto">
                            {advance.reason}
                        </p>
                    )}
                    {advance.review_note && (
                        <p className="text-sm" dir="auto">
                            {advance.reviewer
                                ? `${advance.reviewer.name}: ${advance.review_note}`
                                : advance.review_note}
                        </p>
                    )}
                </div>
                {status === 'paid' && (
                    <div className="text-end">
                        <p className="text-xs text-muted-foreground">
                            {t('erp.advances.left')}
                        </p>
                        <Money
                            amount={advance.balance}
                            currency={advance.currency}
                            className="font-semibold"
                        />
                    </div>
                )}
                <div className="flex w-full flex-wrap gap-2 empty:hidden sm:w-auto">
                    {can.review && (
                        <>
                            <Button size="sm" onClick={() => onStep('approve')}>
                                {t('erp.people.approve')}
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => onStep('reject')}
                            >
                                {t('erp.people.reject')}
                            </Button>
                        </>
                    )}
                    {can.pay && (
                        <Button size="sm" onClick={() => onStep('pay')}>
                            {t('erp.advances.pay')}
                        </Button>
                    )}
                    {can.repay && (
                        <Button size="sm" onClick={() => onStep('repay')}>
                            {t('erp.advances.repay')}
                        </Button>
                    )}
                    {can.cancel && (
                        <Button
                            size="sm"
                            variant="ghost"
                            onClick={() =>
                                window.confirm(
                                    t('erp.advances.confirmCancel'),
                                ) &&
                                router.post(
                                    cancel.url({ advance: advance.id }),
                                    {},
                                    ACT,
                                )
                            }
                        >
                            {t('erp.advances.cancel')}
                        </Button>
                    )}
                    {out && (
                        <Button
                            size="sm"
                            variant="ghost"
                            aria-expanded={more}
                            onClick={() => setMore(!more)}
                        >
                            {t('erp.advances.schedule')}
                            <ChevronDown
                                className={more ? 'rotate-180' : undefined}
                            />
                        </Button>
                    )}
                </div>
            </div>
            {more && <Schedule advance={advance} />}
        </li>
    );
}

/** What is due each month, and what came back so far. */
function Schedule({ advance }: { advance: Advance }) {
    const { t } = useTranslation();
    const { date, month } = useErpFormat();

    return (
        <div className="grid gap-4 rounded-xl bg-muted/50 p-3 text-sm sm:grid-cols-2">
            <div>
                <h3 className="mb-1.5 font-medium">
                    {t('erp.advances.installments')}
                </h3>
                <ul className="space-y-1">
                    {advance.schedule.map((part) => {
                        const paid = Number(part.repaid);
                        const full = paid >= Number(part.amount);

                        return (
                            <li key={part.month} className="flex gap-3">
                                <span className="me-auto">
                                    {month(part.month)}
                                </span>
                                {paid > 0 && (
                                    <span className="text-xs text-emerald-700 dark:text-emerald-300">
                                        {full
                                            ? t('erp.advances.repaid')
                                            : t('erp.advances.repaidPart', {
                                                  amount: formatMoney(
                                                      part.repaid,
                                                      '',
                                                  ).trim(),
                                              })}
                                    </span>
                                )}
                                <Money
                                    amount={part.amount}
                                    currency={advance.currency}
                                />
                            </li>
                        );
                    })}
                </ul>
            </div>
            <div>
                <h3 className="mb-1.5 font-medium">
                    {t('erp.advances.repayments')}
                </h3>
                {advance.repayments.length === 0 ? (
                    <p className="text-muted-foreground">
                        {t('erp.advances.noRepayments')}
                    </p>
                ) : (
                    <ul className="space-y-1">
                        {advance.repayments.map((repayment) => (
                            <li
                                key={repayment.id}
                                className="flex items-center gap-3"
                            >
                                <span className="me-auto">
                                    <Facts
                                        of={[
                                            date(repayment.repaid_on),
                                            t(
                                                `erp.advances.methods.${repayment.method}`,
                                            ),
                                            repayment.note,
                                        ]}
                                    />
                                </span>
                                <Money
                                    amount={repayment.amount}
                                    currency={advance.currency}
                                />
                                {advance.can.remove_repayment &&
                                    !repayment.by_payroll && (
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            className="size-7 text-destructive"
                                            aria-label={t(
                                                'erp.advances.removeRepayment',
                                            )}
                                            onClick={() =>
                                                confirmDelete(
                                                    t(
                                                        'erp.advances.confirmRemove',
                                                    ),
                                                    destroyRepayment.url({
                                                        advance: advance.id,
                                                        repayment: repayment.id,
                                                    }),
                                                )
                                            }
                                        >
                                            <Trash2 className="size-3.5" />
                                        </Button>
                                    )}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </div>
    );
}

/** Asking for an advance, or approving one with the same terms or fewer. */
function TermsDialog({
    advance,
    currency,
    today,
    onClose,
}: {
    advance: Advance | null;
    currency: string;
    today: string;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const { month } = useErpFormat();
    const form = useForm({
        amount: advance ? trimNumber(advance.amount) : '',
        installments: String(advance?.installments ?? 1),
        first_month:
            advance?.first_month ??
            addMonths(`${today.slice(0, 7)}-01`, 1).slice(0, 7),
        reason: '',
    });
    const errors = form.errors as Partial<Record<string, string>>;
    const { amount, installments, first_month } = form.data;
    const each = Number(amount) / Number(installments);
    // A month input isn't there in every browser, so a list instead.
    const months = Array.from({ length: 12 }, (_, i) =>
        addMonths(`${today.slice(0, 7)}-01`, i).slice(0, 7),
    );
    const choices = months.includes(first_month)
        ? months
        : [first_month, ...months];

    return (
        <FormDialog
            open
            onClose={onClose}
            title={
                advance
                    ? t('erp.advances.approveTitle', {
                          name: advance.user?.name ?? '',
                      })
                    : t('erp.advances.ask')
            }
            description={t(
                advance ? 'erp.advances.approveHelp' : 'erp.advances.askHelp',
            )}
            submitLabel={t(advance ? 'erp.people.approve' : 'erp.people.send')}
            processing={form.processing}
            onSubmit={() =>
                form.post(
                    advance
                        ? approve.url({ advance: advance.id })
                        : store.url(),
                    { ...KEEP, onSuccess: onClose },
                )
            }
            error={errors.advance}
        >
            <div className="grid gap-4 sm:grid-cols-3">
                <Field
                    id="ad-amount"
                    label={t('erp.expenses.amountIn', { currency })}
                    error={errors.amount}
                >
                    <Input
                        id="ad-amount"
                        inputMode="decimal"
                        dir="ltr"
                        required
                        autoFocus
                        value={amount}
                        onChange={(e) => form.setData('amount', e.target.value)}
                    />
                </Field>
                <Field
                    id="ad-parts"
                    label={t('erp.advances.installmentsCount')}
                    error={errors.installments}
                >
                    <Input
                        id="ad-parts"
                        type="number"
                        min={1}
                        max={36}
                        required
                        value={installments}
                        onChange={(e) =>
                            form.setData('installments', e.target.value)
                        }
                    />
                </Field>
                <Field
                    id="ad-first"
                    label={t('erp.advances.firstMonth')}
                    error={errors.first_month}
                >
                    <NativeSelect
                        id="ad-first"
                        value={first_month}
                        onChange={(e) =>
                            form.setData('first_month', e.target.value)
                        }
                    >
                        {choices.map((one) => (
                            <option key={one} value={one}>
                                {month(one)}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            </div>
            {Number.isFinite(each) && each > 0 && (
                <p
                    className="rounded-lg bg-muted px-3 py-2 text-sm"
                    role="status"
                >
                    {t('erp.advances.eachMonth')}{' '}
                    <Money amount={each} currency={currency} />
                </p>
            )}
            {!advance && (
                <Field
                    id="ad-reason"
                    label={t('erp.leave.reason')}
                    error={errors.reason}
                    hint={t('erp.advances.privacy')}
                >
                    <Textarea
                        id="ad-reason"
                        rows={2}
                        maxLength={500}
                        dir="auto"
                        value={form.data.reason}
                        onChange={(e) => form.setData('reason', e.target.value)}
                    />
                </Field>
            )}
        </FormDialog>
    );
}

/** Money going out as the advance, or coming back from it. */
function MoneyDialog({
    advance,
    repaying,
    today,
    onClose,
}: {
    advance: Advance;
    repaying: boolean;
    today: string;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const next = advance.schedule.find(
        (part) => Number(part.repaid) < Number(part.amount),
    );
    const form = useForm({
        day: today,
        amount: next
            ? trimNumber((Number(next.amount) - Number(next.repaid)).toFixed(2))
            : '',
        method: repaying ? 'salary' : 'transfer',
        text: '',
    });
    const errors = form.errors as Partial<Record<string, string>>;
    const name = advance.user?.name ?? t('erp.people.someoneGone');

    const submit = () => {
        form.transform(({ day, amount, method, text }) =>
            repaying
                ? { repaid_on: day, amount, method, note: text }
                : { paid_on: day, method, reference: text },
        );
        form.post(
            (repaying ? storeRepayment : pay).url({ advance: advance.id }),
            { ...KEEP, onSuccess: onClose },
        );
    };

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t(repaying ? 'erp.advances.repay' : 'erp.advances.pay')}
            description={
                <>
                    <bdi>{name}</bdi>
                    {': '}
                    <Money
                        amount={repaying ? advance.balance : advance.amount}
                        currency={advance.currency}
                    />
                    <span className="mt-1 block">
                        {t(
                            repaying
                                ? 'erp.advances.repayHelp'
                                : 'erp.advances.payHelp',
                        )}
                    </span>
                </>
            }
            processing={form.processing}
            onSubmit={submit}
            error={errors.advance}
        >
            <div className="grid grid-cols-2 gap-4">
                {repaying && (
                    <Field
                        id="mo-amount"
                        label={t('erp.expenses.amountIn', {
                            currency: advance.currency,
                        })}
                        error={errors.amount}
                    >
                        <Input
                            id="mo-amount"
                            inputMode="decimal"
                            dir="ltr"
                            required
                            autoFocus
                            value={form.data.amount}
                            onChange={(e) =>
                                form.setData('amount', e.target.value)
                            }
                        />
                    </Field>
                )}
                <Field
                    id="mo-day"
                    label={t('erp.leave.day')}
                    error={errors.repaid_on ?? errors.paid_on}
                >
                    <Input
                        id="mo-day"
                        type="date"
                        required
                        max={today}
                        value={form.data.day}
                        onChange={(e) => form.setData('day', e.target.value)}
                    />
                </Field>
                <Field
                    id="mo-method"
                    label={t('erp.advances.method')}
                    error={errors.method}
                >
                    <NativeSelect
                        id="mo-method"
                        value={form.data.method}
                        onChange={(e) => form.setData('method', e.target.value)}
                    >
                        {(repaying ? REPAY_METHODS : PAY_METHODS).map((one) => (
                            <option key={one} value={one}>
                                {t(`erp.advances.methods.${one}`)}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    id="mo-text"
                    label={t(
                        repaying ? 'erp.people.note' : 'erp.advances.reference',
                    )}
                    error={errors.note ?? errors.reference}
                >
                    <Input
                        id="mo-text"
                        dir="auto"
                        maxLength={120}
                        value={form.data.text}
                        onChange={(e) => form.setData('text', e.target.value)}
                    />
                </Field>
            </div>
        </FormDialog>
    );
}

Advances.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpAdvances', href: advancesIndex() },
    ],
};
