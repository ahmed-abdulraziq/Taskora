import { useForm } from '@inertiajs/react';
import { Download, Plus, Trash2 } from 'lucide-react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Field, Money, useErpFormat } from '@/components/erp/bits';
import { FormDialog, KEEP } from '@/components/erp/dialogs';
import { useDays } from '@/components/erp/people';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { trimNumber } from '@/lib/erp';
import { cn } from '@/lib/utils';
import { pdf, store, update } from '@/routes/erp/settlements';
import type {
    LeavingReason,
    Settlement,
    SettlementLine,
    SettlementStart,
} from '@/types';

const LINE_KINDS = ['addition', 'deduction'] as const;

/** Why someone left, and what the award and their leave are worked out on. */
export function SettlementDialog({
    contractId,
    settlement,
    start,
    reasons,
    onClose,
}: {
    contractId: number;
    /** The draft being changed; none for a new one. */
    settlement?: Settlement;
    start: SettlementStart;
    reasons: LeavingReason[];
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const days = useDays();
    const form = useForm({
        reason: settlement?.reason ?? ('' as LeavingReason | ''),
        service_from: settlement?.service_from ?? start.service_from,
        excluded_days: String(settlement?.excluded_days ?? 0),
        leave_days: String(settlement?.leave_days ?? start.leave_days),
        lines: (settlement?.lines ?? []) as SettlementLine[],
        note: settlement?.note ?? '',
    });
    const errors = form.errors as Partial<Record<string, string>>;
    const lineError = Object.entries(errors).find(([key]) =>
        key.startsWith('lines'),
    )?.[1];
    const setLine = (row: number, change: Partial<SettlementLine>) =>
        form.setData(
            'lines',
            form.data.lines.map((line, i) =>
                i === row ? { ...line, ...change } : line,
            ),
        );
    const submit = () => {
        const options = { ...KEEP, onSuccess: onClose };

        if (settlement) {
            form.put(update.url({ settlement: settlement.id }), options);
        } else {
            form.post(store.url({ contract: contractId }), options);
        }
    };

    return (
        <FormDialog
            open
            wide
            onClose={onClose}
            title={t('erp.settlement.title')}
            description={t('erp.settlement.formHelp', {
                date: date(start.left_on),
            })}
            submitLabel={t('erp.settlement.workOut')}
            processing={form.processing}
            onSubmit={submit}
            error={errors.contract ?? errors.settlement}
        >
            <Field
                id="se-reason"
                label={t('erp.settlement.reason')}
                error={errors.reason}
                hint={
                    form.data.reason
                        ? t(`erp.settlement.reasonHints.${form.data.reason}`)
                        : undefined
                }
            >
                <NativeSelect
                    id="se-reason"
                    required
                    value={form.data.reason}
                    onChange={(e) =>
                        form.setData('reason', e.target.value as LeavingReason)
                    }
                >
                    <option value="" disabled>
                        {t('erp.pick')}
                    </option>
                    {reasons.map((one) => (
                        <option key={one} value={one}>
                            {t(`erp.settlement.reasons.${one}`)}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
            <div className="grid gap-4 sm:grid-cols-3">
                <Field
                    id="se-from"
                    label={t('erp.settlement.serviceFrom')}
                    error={errors.service_from}
                    hint={
                        form.data.reason === 'after_sixty'
                            ? t('erp.settlement.sixtyHint')
                            : undefined
                    }
                >
                    <Input
                        id="se-from"
                        type="date"
                        required
                        max={start.left_on}
                        value={form.data.service_from}
                        onChange={(e) =>
                            form.setData('service_from', e.target.value)
                        }
                    />
                </Field>
                <Field
                    id="se-excluded"
                    label={t('erp.settlement.excluded')}
                    error={errors.excluded_days}
                    hint={
                        start.unpaid_days > 0
                            ? t('erp.settlement.unpaidHint', {
                                  days: days(start.unpaid_days),
                              })
                            : t('erp.settlement.excludedHint')
                    }
                >
                    <Input
                        id="se-excluded"
                        inputMode="numeric"
                        dir="ltr"
                        value={form.data.excluded_days}
                        onChange={(e) =>
                            form.setData('excluded_days', e.target.value)
                        }
                    />
                </Field>
                <Field
                    id="se-leave"
                    label={t('erp.settlement.leaveDays')}
                    error={errors.leave_days}
                    hint={
                        start.leave_type
                            ? t('erp.settlement.leaveHint', {
                                  name: start.leave_type,
                                  days: days(start.leave_days),
                              })
                            : undefined
                    }
                >
                    <Input
                        id="se-leave"
                        inputMode="decimal"
                        dir="ltr"
                        value={form.data.leave_days}
                        onChange={(e) =>
                            form.setData('leave_days', e.target.value)
                        }
                    />
                </Field>
            </div>
            <fieldset className="grid gap-2">
                <legend className="text-sm font-medium">
                    {t('erp.settlement.lines')}
                </legend>
                <p className="text-xs text-muted-foreground">
                    {t('erp.settlement.linesHelp')}
                </p>
                {form.data.lines.map((line, i) => (
                    <div
                        key={i}
                        className="grid grid-cols-[1fr_auto] gap-2 sm:grid-cols-[8rem_1fr_8rem_auto]"
                    >
                        <NativeSelect
                            aria-label={t('erp.payroll.lineKind')}
                            value={line.kind}
                            onChange={(e) =>
                                setLine(i, {
                                    kind: e.target
                                        .value as SettlementLine['kind'],
                                })
                            }
                        >
                            {LINE_KINDS.map((kind) => (
                                <option key={kind} value={kind}>
                                    {t(`erp.payroll.lines.${kind}`)}
                                </option>
                            ))}
                        </NativeSelect>
                        <Input
                            dir="auto"
                            required
                            maxLength={160}
                            aria-label={t('erp.payroll.lineLabel')}
                            placeholder={t('erp.payroll.lineLabel')}
                            className="col-span-2 row-start-2 sm:col-span-1 sm:row-start-auto"
                            value={line.label}
                            onChange={(e) =>
                                setLine(i, { label: e.target.value })
                            }
                        />
                        <Input
                            inputMode="decimal"
                            dir="ltr"
                            required
                            aria-label={t('erp.settlement.amount')}
                            placeholder={t('erp.settlement.amount')}
                            className="col-span-2 row-start-3 sm:col-span-1 sm:row-start-auto"
                            value={line.amount}
                            onChange={(e) =>
                                setLine(i, { amount: e.target.value })
                            }
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            className="col-start-2 row-start-1 sm:col-start-auto sm:row-start-auto"
                            aria-label={t('erp.payroll.removeRow')}
                            onClick={() =>
                                form.setData(
                                    'lines',
                                    form.data.lines.filter((_, j) => j !== i),
                                )
                            }
                        >
                            <Trash2 className="size-4" />
                        </Button>
                    </div>
                ))}
                {lineError && (
                    <p className="text-sm text-destructive">{lineError}</p>
                )}
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    className="w-fit"
                    onClick={() =>
                        form.setData('lines', [
                            ...form.data.lines,
                            { kind: 'addition', label: '', amount: '' },
                        ])
                    }
                >
                    <Plus />
                    {t('erp.payroll.addRow')}
                </Button>
            </fieldset>
            <Field
                id="se-note"
                label={t('erp.contracts.note')}
                error={errors.note}
                hint={t('erp.contracts.noteHint')}
            >
                <Textarea
                    id="se-note"
                    rows={2}
                    maxLength={1000}
                    dir="auto"
                    value={form.data.note}
                    onChange={(e) => form.setData('note', e.target.value)}
                />
            </Field>
        </FormDialog>
    );
}

function Line({
    label,
    note,
    strong = false,
    minus = false,
    amount,
    currency,
}: {
    label: ReactNode;
    note?: ReactNode;
    strong?: boolean;
    minus?: boolean;
    amount: string;
    currency: string;
}) {
    return (
        <div
            className={cn(
                'flex gap-3 py-2',
                strong && 'border-t pt-3 text-base font-semibold',
            )}
        >
            <dt className="me-auto min-w-0">
                <bdi>{label}</bdi>
                {note && (
                    <span className="block text-xs text-muted-foreground">
                        {note}
                    </span>
                )}
            </dt>
            <dd>
                <Money
                    amount={minus ? `-${amount}` : amount}
                    currency={currency}
                />
            </dd>
        </div>
    );
}

/** What someone who left is owed, and how each amount was reached. */
export function SettlementSummary({
    settlement: it,
}: {
    settlement: Settlement;
}) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const days = useDays();
    const { facts } = it;
    const facing: [string, ReactNode][] = [
        [t('erp.settlement.reason'), t(`erp.settlement.reasons.${it.reason}`)],
        [
            t('erp.settlement.service'),
            t('erp.contracts.period', {
                from: date(it.service_from),
                to: date(it.left_on),
            }),
        ],
        [
            t('erp.settlement.length'),
            t('erp.settlement.yearsDays', {
                years: facts.years,
                days: facts.days,
            }),
        ],
        [
            t('erp.settlement.wage'),
            <Money key="wage" amount={it.wage} currency={it.currency} />,
        ],
    ];

    return (
        <div className="space-y-4 text-sm">
            <dl className="grid grid-cols-2 gap-x-6 gap-y-3">
                {facing.map(([label, value]) => (
                    <div key={label}>
                        <dt className="text-xs text-muted-foreground">
                            {label}
                        </dt>
                        <dd>{value}</dd>
                    </div>
                ))}
            </dl>
            <dl className="border-t pt-1">
                <Line
                    label={t('erp.settlement.award')}
                    note={
                        facts.steps.length === 0
                            ? t('erp.settlement.noAward')
                            : [
                                  ...facts.steps.map((step) =>
                                      t('erp.settlement.step', {
                                          years: trimNumber(step.years),
                                          months: trimNumber(step.months),
                                      }),
                                  ),
                                  facts.percent !== '100' &&
                                      t('erp.settlement.share', {
                                          percent: Number(
                                              facts.percent,
                                          ).toFixed(
                                              facts.percent.includes('.')
                                                  ? 2
                                                  : 0,
                                          ),
                                      }),
                              ]
                                  .filter(Boolean)
                                  .join(t('erp.comma'))
                    }
                    amount={it.award}
                    currency={it.currency}
                />
                <Line
                    label={t('erp.settlement.leave')}
                    note={days(it.leave_days)}
                    amount={it.leave_pay}
                    currency={it.currency}
                />
                {it.lines.map((line, i) => (
                    <Line
                        key={i}
                        label={line.label}
                        minus={line.kind === 'deduction'}
                        amount={line.amount}
                        currency={it.currency}
                    />
                ))}
                {Number(it.advances) > 0 && (
                    <Line
                        label={t('erp.settlement.advances')}
                        minus
                        amount={it.advances}
                        currency={it.currency}
                    />
                )}
                <Line
                    label={t('erp.settlement.total')}
                    strong
                    amount={it.total}
                    currency={it.currency}
                />
            </dl>
            <div className="flex flex-wrap items-center gap-3">
                <p className="me-auto min-w-0 flex-1 basis-60 text-muted-foreground">
                    {t('erp.settlement.salaryApart')}
                </p>
                <Button size="sm" variant="outline" asChild>
                    <a href={pdf.url({ settlement: it.id })}>
                        <Download />
                        PDF
                    </a>
                </Button>
            </div>
        </div>
    );
}
