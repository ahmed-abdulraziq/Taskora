import { useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Field, Panel } from '@/components/erp/bits';
import { KEEP } from '@/components/erp/dialogs';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { trimNumber } from '@/lib/erp';
import { update as updateRules } from '@/routes/erp/payroll/rules';
import { update as updateWagesFile } from '@/routes/erp/payroll/wages-file';
import type { PayBase, PayRules, PayrollSettings, WagesFile } from '@/types';

const KINDS = ['day', 'night', 'rest'] as const;
const BASES = ['basic', 'gross'] as const;
/** The company's numbers in the wages file, with their labels. */
const NUMBERS = [
    ['account', 'account'],
    ['establishment', 'establishment'],
    ['labor_id', 'laborId'],
] as const;

/** What an hour of overtime and a year of service are worth. */
export function PayRulesPanel({
    rules,
    country,
}: {
    rules: PayRules;
    country: PayrollSettings['country'];
}) {
    const { t } = useTranslation();
    const { overtime, service } = rules;
    const form = useForm({
        overtime: {
            hours: trimNumber(overtime.hours),
            base: overtime.base,
            day: trimNumber(overtime.day),
            night: trimNumber(overtime.night),
            rest: trimNumber(overtime.rest),
        },
        service: {
            award: service.award,
            base: service.base,
            bands: service.bands.map((band) => ({
                to: band.to ?? '',
                months: band.months,
            })),
            resigned: service.resigned,
            long_term: service.long_term ?? '',
        },
    });
    const errors = form.errors as Partial<Record<string, string>>;
    const under = (key: string) =>
        Object.entries(errors).find(([name]) => name.startsWith(key))?.[1];
    const setOvertime = (change: Partial<typeof form.data.overtime>) =>
        form.setData('overtime', { ...form.data.overtime, ...change });
    const setService = (change: Partial<typeof form.data.service>) =>
        form.setData('service', { ...form.data.service, ...change });
    const { bands, resigned } = form.data.service;

    return (
        <Panel title={t('erp.payRules.title')}>
            <form
                className="space-y-6"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.put(updateRules.url(), {
                        ...KEEP,
                        onSuccess: () => form.setDefaults(),
                    });
                }}
            >
                <fieldset className="grid gap-4">
                    <legend className="mb-1 text-sm font-semibold">
                        {t('erp.payroll.overtime')}
                    </legend>
                    <p className="text-xs text-muted-foreground">
                        {t('erp.payRules.overtimeHelp')}
                    </p>
                    <div className="grid grid-cols-2 gap-4 sm:grid-cols-3">
                        {KINDS.map((kind) => (
                            <Field
                                key={kind}
                                id={`rule-${kind}`}
                                label={t('erp.payRules.extra', {
                                    kind: t(
                                        `erp.payroll.overtimeKinds.${kind}`,
                                    ),
                                })}
                                error={errors[`overtime.${kind}`]}
                            >
                                <Input
                                    id={`rule-${kind}`}
                                    inputMode="decimal"
                                    dir="ltr"
                                    required
                                    value={form.data.overtime[kind]}
                                    onChange={(e) =>
                                        setOvertime({ [kind]: e.target.value })
                                    }
                                />
                            </Field>
                        ))}
                        <BaseField
                            id="rule-base"
                            label={t('erp.payRules.extraOf')}
                            value={form.data.overtime.base}
                            onChange={(base) => setOvertime({ base })}
                        />
                        <Field
                            id="rule-hours"
                            label={t('erp.payRules.hours')}
                            error={errors['overtime.hours']}
                        >
                            <Input
                                id="rule-hours"
                                inputMode="decimal"
                                dir="ltr"
                                required
                                value={form.data.overtime.hours}
                                onChange={(e) =>
                                    setOvertime({ hours: e.target.value })
                                }
                            />
                        </Field>
                    </div>
                </fieldset>

                <fieldset className="grid gap-4 border-t pt-4">
                    <legend className="sr-only">
                        {t('erp.settlement.award')}
                    </legend>
                    <p className="text-sm font-semibold" aria-hidden>
                        {t('erp.settlement.award')}
                    </p>
                    <div className="space-y-1">
                        <Label className="flex items-center gap-2">
                            <Checkbox
                                checked={form.data.service.award}
                                onCheckedChange={(on) =>
                                    setService({ award: on === true })
                                }
                            />
                            {t('erp.payRules.gives')}
                        </Label>
                        {country === 'EG' && (
                            <p className="ms-6 text-xs text-muted-foreground">
                                {t('erp.payRules.givesEG')}
                            </p>
                        )}
                    </div>
                    <div className="grid grid-cols-2 gap-4 sm:grid-cols-3">
                        <BaseField
                            id="rule-service-base"
                            label={t('erp.payRules.awardOf')}
                            value={form.data.service.base}
                            onChange={(base) => setService({ base })}
                        />
                        {country === 'EG' && (
                            <Field
                                id="rule-long"
                                label={t('erp.payRules.longTerm')}
                                error={errors['service.long_term']}
                            >
                                <Input
                                    id="rule-long"
                                    inputMode="decimal"
                                    dir="ltr"
                                    value={form.data.service.long_term}
                                    onChange={(e) =>
                                        setService({
                                            long_term: e.target.value,
                                        })
                                    }
                                />
                            </Field>
                        )}
                    </div>
                    <Rows
                        title={t('erp.payRules.bands')}
                        help={t(
                            country === 'EG'
                                ? 'erp.payRules.bandsHelpEG'
                                : 'erp.payRules.bandsHelp',
                        )}
                        error={under('service.bands')}
                        onAdd={() =>
                            setService({
                                bands: [...bands, { to: '', months: '' }],
                            })
                        }
                    >
                        {bands.map((band, i) => (
                            <Pair
                                key={i}
                                first={[t('erp.payRules.bandTo'), band.to]}
                                optional
                                second={[
                                    t('erp.payRules.bandMonths'),
                                    band.months,
                                ]}
                                onChange={(to, months) =>
                                    setService({
                                        bands: bands.map((one, j) =>
                                            j === i ? { to, months } : one,
                                        ),
                                    })
                                }
                                onRemove={() =>
                                    setService({
                                        bands: bands.filter((_, j) => j !== i),
                                    })
                                }
                            />
                        ))}
                    </Rows>
                    <Rows
                        title={t('erp.payRules.resigned')}
                        help={t('erp.payRules.resignedHelp')}
                        error={under('service.resigned')}
                        onAdd={() =>
                            setService({
                                resigned: [
                                    ...resigned,
                                    { years: '', percent: '', over: false },
                                ],
                            })
                        }
                    >
                        {resigned.map((step, i) => (
                            <Pair
                                key={i}
                                first={[
                                    t(
                                        step.over
                                            ? 'erp.payRules.yearsOver'
                                            : 'erp.payRules.yearsFrom',
                                    ),
                                    step.years,
                                ]}
                                second={[t('erp.payRules.share'), step.percent]}
                                onChange={(years, percent) =>
                                    setService({
                                        resigned: resigned.map((one, j) =>
                                            j === i
                                                ? { ...one, years, percent }
                                                : one,
                                        ),
                                    })
                                }
                                onRemove={() =>
                                    setService({
                                        resigned: resigned.filter(
                                            (_, j) => j !== i,
                                        ),
                                    })
                                }
                            />
                        ))}
                    </Rows>
                </fieldset>
                <Button
                    type="submit"
                    disabled={form.processing || !form.isDirty}
                >
                    {t('common.save')}
                </Button>
            </form>
        </Panel>
    );
}

function BaseField({
    id,
    label,
    value,
    onChange,
}: {
    id: string;
    label: string;
    value: PayBase;
    onChange: (base: PayBase) => void;
}) {
    const { t } = useTranslation();

    return (
        <Field id={id} label={label}>
            <NativeSelect
                id={id}
                value={value}
                onChange={(e) => onChange(e.target.value as PayBase)}
            >
                {BASES.map((base) => (
                    <option key={base} value={base}>
                        {t(`erp.payRules.bases.${base}`)}
                    </option>
                ))}
            </NativeSelect>
        </Field>
    );
}

function Rows({
    title,
    help,
    error,
    onAdd,
    children,
}: {
    title: string;
    help: string;
    error?: string;
    onAdd: () => void;
    children: ReactNode;
}) {
    const { t } = useTranslation();

    return (
        <div role="group" aria-label={title} className="grid gap-2">
            <p className="text-sm font-medium">{title}</p>
            <p className="text-xs text-muted-foreground">{help}</p>
            {children}
            <InputError message={error} />
            <Button
                type="button"
                size="sm"
                variant="outline"
                className="w-fit"
                onClick={onAdd}
            >
                <Plus />
                {t('erp.payroll.addRow')}
            </Button>
        </div>
    );
}

function Pair({
    first,
    second,
    optional = false,
    onChange,
    onRemove,
}: {
    first: [label: string, value: string];
    second: [label: string, value: string];
    /** The first may be empty, for "the rest". */
    optional?: boolean;
    onChange: (first: string, second: string) => void;
    onRemove: () => void;
}) {
    const { t } = useTranslation();
    const input = (
        [label, value]: [string, string],
        required: boolean,
        change: (value: string) => void,
    ) => (
        <Label className="grid min-w-0 flex-1 gap-1 text-xs font-normal text-muted-foreground">
            {label}
            <Input
                inputMode="decimal"
                dir="ltr"
                required={required}
                className="text-foreground"
                value={value}
                onChange={(e) => change(e.target.value)}
            />
        </Label>
    );

    return (
        <div className="flex max-w-lg items-end gap-2">
            {input(first, !optional, (value) => onChange(value, second[1]))}
            {input(second, true, (value) => onChange(first[1], value))}
            <Button
                type="button"
                variant="ghost"
                size="icon"
                className="shrink-0"
                aria-label={t('erp.payroll.removeRow')}
                onClick={onRemove}
            >
                <Trash2 className="size-4" />
            </Button>
        </div>
    );
}

/** What a Saudi bank's wages file says about the company. */
export function WagesFilePanel({
    saved,
    banks,
}: {
    saved: WagesFile | null;
    banks: string[];
}) {
    const { t } = useTranslation();
    const form = useForm({
        bank: saved?.bank ?? '',
        account: saved?.account ?? '',
        establishment: saved?.establishment ?? '',
        labor_id: saved?.labor_id ?? '',
    });

    return (
        <Panel title={t('erp.payroll.wages.title')}>
            <form
                className="space-y-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.put(updateWagesFile.url(), {
                        ...KEEP,
                        onSuccess: () => form.setDefaults(),
                    });
                }}
            >
                <p className="text-sm text-muted-foreground">
                    {t('erp.payroll.wages.settingsHelp')}
                </p>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field
                        id="wf-bank"
                        label={t('erp.contracts.bank')}
                        error={form.errors.bank}
                    >
                        <NativeSelect
                            id="wf-bank"
                            required
                            value={form.data.bank}
                            onChange={(e) =>
                                form.setData('bank', e.target.value)
                            }
                        >
                            <option value="" disabled>
                                {t('erp.pick')}
                            </option>
                            {banks.map((bank) => (
                                <option key={bank} value={bank}>
                                    {t(`erp.payroll.wages.banks.${bank}`)}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    {NUMBERS.map(([name, label]) => (
                        <Field
                            key={name}
                            id={`wf-${name}`}
                            label={t(`erp.payroll.wages.${label}`)}
                            error={form.errors[name]}
                        >
                            <Input
                                id={`wf-${name}`}
                                dir="ltr"
                                required
                                autoComplete="off"
                                value={form.data[name]}
                                onChange={(e) =>
                                    form.setData(name, e.target.value)
                                }
                            />
                        </Field>
                    ))}
                </div>
                <Button
                    type="submit"
                    disabled={form.processing || !form.isDirty}
                >
                    {t('common.save')}
                </Button>
            </form>
        </Panel>
    );
}
