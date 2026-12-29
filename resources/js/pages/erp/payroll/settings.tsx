import { Head, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    ErpPage,
    Field,
    Money,
    Panel,
    Pill,
    useErpFormat,
} from '@/components/erp/bits';
import { confirmDelete, FormDialog, KEEP } from '@/components/erp/dialogs';
import { PayRulesPanel, WagesFilePanel } from '@/components/erp/pay-rules';
import { RatesNotice } from '@/components/erp/payroll';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index as erpHome } from '@/routes/erp';
import {
    index as payrollIndex,
    settings as payrollSettings,
} from '@/routes/erp/payroll';
import { destroy, review, store } from '@/routes/erp/payroll/rates';
import { update } from '@/routes/erp/payroll/settings';
import type {
    PayrollRate,
    PayrollScheme,
    PayrollSettings as Settings,
    TaxRates,
} from '@/types';

type Scheme = { value: PayrollScheme; is_tax: boolean };
type Props = {
    settings: Settings;
    schemes: Scheme[];
    /** Latest first. */
    rates: PayrollRate[];
    /** Banks by the letters the wages file wants. */
    banks: string[];
    today: string;
};

/** How salaries are worked out, and the dated rates they use. */
export default function PayrollSettings({
    settings,
    schemes,
    rates,
    banks,
    today,
}: Props) {
    const { t } = useTranslation();
    const [adding, setAdding] = useState<Scheme | null>(null);
    const [reviewing, setReviewing] = useState(false);
    const of = (scheme: PayrollScheme) =>
        rates.filter((rate) => rate.scheme === scheme);

    return (
        <>
            <Head title={t('erp.payroll.settings')} />
            <ErpPage
                title={t('erp.payroll.settings')}
                description={t('erp.payroll.settingsHelp')}
            >
                <div className="grid max-w-3xl gap-5">
                    <RatesNotice
                        settings={settings}
                        onReview={() => setReviewing(true)}
                    />
                    <Rules settings={settings} />
                    {schemes.map((scheme) => {
                        const own = of(scheme.value);
                        // The latest one that has begun.
                        const current = own.find(
                            (rate) => rate.effective_from <= today,
                        );

                        return (
                            <Panel
                                key={scheme.value}
                                title={t(`erp.schemes.${scheme.value}`)}
                                action={
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => setAdding(scheme)}
                                    >
                                        <Plus />
                                        {t('erp.payroll.addRate')}
                                    </Button>
                                }
                            >
                                {own.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        {t('erp.payroll.noRates')}
                                    </p>
                                ) : (
                                    <ul className="divide-y">
                                        {own.map((rate) => (
                                            <Rate
                                                key={rate.id}
                                                rate={rate}
                                                current={rate === current}
                                                upcoming={
                                                    rate.effective_from > today
                                                }
                                            />
                                        ))}
                                    </ul>
                                )}
                            </Panel>
                        );
                    })}
                    <PayRulesPanel
                        key={settings.country}
                        rules={settings.pay_rules}
                        country={settings.country}
                    />
                    {settings.country === 'SA' && (
                        <WagesFilePanel
                            saved={settings.wages_file}
                            banks={banks}
                        />
                    )}
                </div>
            </ErpPage>

            {adding && (
                <RateDialog
                    scheme={adding}
                    latest={of(adding.value)[0] ?? null}
                    onClose={() => setAdding(null)}
                />
            )}
            {reviewing && <ReviewDialog onClose={() => setReviewing(false)} />}
        </>
    );
}

function Rules({ settings }: { settings: Settings }) {
    const { t } = useTranslation();
    const form = useForm({
        country: settings.country ?? '',
        day_basis: settings.day_basis,
        deducts_absence: settings.deducts_absence,
    });

    return (
        <form
            className="space-y-4 rounded-2xl border bg-card p-4"
            onSubmit={(event) => {
                event.preventDefault();
                form.put(update.url(), {
                    ...KEEP,
                    onSuccess: () => form.setDefaults(),
                });
            }}
        >
            <div className="grid gap-4 sm:grid-cols-2">
                <Field
                    id="ps-country"
                    label={t('erp.payroll.country')}
                    error={form.errors.country}
                    hint={t('erp.payroll.countryHint')}
                >
                    <NativeSelect
                        id="ps-country"
                        value={form.data.country}
                        onChange={(e) =>
                            form.setData(
                                'country',
                                e.target.value as 'SA' | 'EG' | '',
                            )
                        }
                    >
                        <option value="">{t('erp.payroll.countryNone')}</option>
                        {COUNTRIES.map((one) => (
                            <option key={one} value={one}>
                                {t(`erp.payroll.countries.${one}`)}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    id="ps-basis"
                    label={t('erp.payroll.dayBasis')}
                    error={form.errors.day_basis}
                    hint={t('erp.payroll.dayBasisHint')}
                >
                    <NativeSelect
                        id="ps-basis"
                        value={form.data.day_basis}
                        onChange={(e) =>
                            form.setData(
                                'day_basis',
                                e.target.value as '30' | 'calendar',
                            )
                        }
                    >
                        <option value="30">{t('erp.payroll.basis30')}</option>
                        <option value="calendar">
                            {t('erp.payroll.basisCalendar')}
                        </option>
                    </NativeSelect>
                </Field>
            </div>
            <div className="space-y-1">
                <Label className="flex items-center gap-2">
                    <Checkbox
                        checked={form.data.deducts_absence}
                        onCheckedChange={(on) =>
                            form.setData('deducts_absence', on === true)
                        }
                    />
                    {t('erp.payroll.deductsAbsence')}
                </Label>
                <p className="ms-6 text-xs text-muted-foreground">
                    {t(
                        settings.attendance_on
                            ? 'erp.payroll.deductsAbsenceHint'
                            : 'erp.payroll.attendanceOff',
                    )}
                </p>
            </div>
            <Button type="submit" disabled={form.processing || !form.isDirty}>
                {t('common.save')}
            </Button>
        </form>
    );
}

function Rate({
    rate,
    current,
    upcoming,
}: {
    rate: PayrollRate;
    current: boolean;
    upcoming: boolean;
}) {
    const { t } = useTranslation();
    const { date } = useErpFormat();

    return (
        <li className="flex items-start gap-3 py-3 first:pt-0 last:pb-0">
            <div className="min-w-0 flex-1 space-y-1.5 text-sm">
                <p className="flex flex-wrap items-center gap-2">
                    <span className="font-medium">
                        {t('erp.contracts.from', {
                            date: date(rate.effective_from),
                        })}
                    </span>
                    {(current || upcoming) && (
                        <Pill tone={current ? 'good' : 'info'}>
                            {t(
                                current
                                    ? 'erp.payroll.rateCurrent'
                                    : 'erp.payroll.rateUpcoming',
                            )}
                        </Pill>
                    )}
                </p>
                {rate.is_tax ? (
                    <Bands data={rate.data} />
                ) : (
                    <p className="flex flex-wrap gap-x-4 gap-y-1 text-muted-foreground">
                        <span>
                            {t('erp.payroll.onEmployee', {
                                rate: rate.data.employee,
                            })}
                        </span>
                        <span>
                            {t('erp.payroll.onEmployer', {
                                rate: rate.data.employer,
                            })}
                        </span>
                        {rate.data.min && (
                            <span>
                                {t('erp.payroll.wageMin')}{' '}
                                <Money amount={rate.data.min} currency="" />
                            </span>
                        )}
                        {rate.data.max && (
                            <span>
                                {t('erp.payroll.wageMax')}{' '}
                                <Money amount={rate.data.max} currency="" />
                            </span>
                        )}
                    </p>
                )}
            </div>
            <Button
                variant="ghost"
                size="icon"
                className="size-8 text-destructive"
                aria-label={t('erp.payroll.deleteRate')}
                onClick={() =>
                    confirmDelete(
                        t('erp.payroll.confirmDeleteRate'),
                        destroy.url({ payrollRate: rate.id }),
                    )
                }
            >
                <Trash2 className="size-4" />
            </Button>
        </li>
    );
}

function Bands({ data }: { data: TaxRates }) {
    const { t } = useTranslation();

    return (
        <div className="space-y-2 text-muted-foreground">
            <p className="flex flex-wrap gap-x-4 gap-y-1">
                <span>
                    {t('erp.payroll.exemption')}{' '}
                    <Money amount={data.exemption} currency="" />
                </span>
                <span>{t('erp.payroll.levyOf', { rate: data.levy })}</span>
            </p>
            <table className="w-full max-w-sm">
                <tbody>
                    {data.brackets.map((band, i) => (
                        <tr key={i}>
                            <td className="py-0.5">
                                {band.to === null ? (
                                    t('erp.payroll.bandRest')
                                ) : (
                                    <>
                                        {t('erp.payroll.bandTo')}{' '}
                                        <Money amount={band.to} currency="" />
                                    </>
                                )}
                            </td>
                            <td className="py-0.5 text-end tabular-nums">
                                <bdi>{band.percent}%</bdi>
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
            {data.floors.length > 0 && (
                <p className="text-xs">
                    {t('erp.payroll.floorsList')}{' '}
                    {data.floors
                        .map((step) =>
                            t('erp.payroll.floorItem', {
                                over: Number(step.over).toLocaleString('en'),
                                rate: step.percent,
                            }),
                        )
                        .join(' · ')}
                </p>
            )}
        </div>
    );
}

const COUNTRIES = ['SA', 'EG'] as const;
const INSURANCE_FIELDS = ['employee', 'employer', 'min', 'max'] as const;
const TAX_FIELDS = ['exemption', 'levy'] as const;

/** New rates from a day, starting from what the latest ones say. */
function RateDialog({
    scheme,
    latest,
    onClose,
}: {
    scheme: Scheme;
    latest: PayrollRate | null;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const insurance = latest && !latest.is_tax ? latest.data : null;
    const tax = latest?.is_tax ? latest.data : null;
    const form = useForm({
        effective_from: '',
        employee: insurance?.employee ?? '',
        employer: insurance?.employer ?? '',
        min: insurance?.min ?? '',
        max: insurance?.max ?? '',
        exemption: tax?.exemption ?? '',
        levy: tax?.levy ?? '0',
        brackets: (tax?.brackets ?? [{ to: null, percent: '' }]).map(
            (band): [string, string] => [band.to ?? '', band.percent],
        ),
        floors: (tax?.floors ?? []).map((step): [string, string] => [
            step.over,
            step.percent,
        ]),
    });
    const errors = form.errors as Partial<Record<string, string>>;
    const listError = (list: 'brackets' | 'floors') =>
        errors[list] ??
        Object.entries(errors).find(([key]) => key.startsWith(`${list}.`))?.[1];

    const submit = () => {
        form.transform((data) => ({
            scheme: scheme.value,
            effective_from: data.effective_from,
            ...(scheme.is_tax
                ? {
                      exemption: data.exemption,
                      levy: data.levy,
                      brackets: data.brackets.map(([to, percent]) => ({
                          to: to || null,
                          percent,
                      })),
                      floors: data.floors.map(([over, percent]) => ({
                          over,
                          percent,
                      })),
                  }
                : {
                      employee: data.employee,
                      employer: data.employer,
                      min: data.min || null,
                      max: data.max || null,
                  }),
        }));
        form.post(store.url(), { ...KEEP, onSuccess: onClose });
    };

    return (
        <FormDialog
            open
            wide={scheme.is_tax}
            onClose={onClose}
            title={t('erp.payroll.addRate')}
            description={
                <>
                    {t(`erp.schemes.${scheme.value}`)}
                    {'. '}
                    {t('erp.payroll.addRateHelp')}
                </>
            }
            processing={form.processing}
            onSubmit={submit}
        >
            <div className="grid grid-cols-2 gap-4">
                <Field
                    id="ra-from"
                    label={t('erp.payroll.rateFields.effective_from')}
                    error={errors.effective_from}
                    className="col-span-2"
                >
                    <Input
                        id="ra-from"
                        type="date"
                        required
                        value={form.data.effective_from}
                        onChange={(e) =>
                            form.setData('effective_from', e.target.value)
                        }
                    />
                </Field>
                {(scheme.is_tax ? TAX_FIELDS : INSURANCE_FIELDS).map((name) => (
                    <Field
                        key={name}
                        id={`ra-${name}`}
                        label={t(`erp.payroll.rateFields.${name}`)}
                        error={errors[name]}
                    >
                        <Input
                            id={`ra-${name}`}
                            inputMode="decimal"
                            dir="ltr"
                            required={name !== 'min' && name !== 'max'}
                            value={form.data[name]}
                            onChange={(e) => form.setData(name, e.target.value)}
                        />
                    </Field>
                ))}
            </div>
            {scheme.is_tax && (
                <>
                    <Pairs
                        title={t('erp.payroll.brackets')}
                        help={t('erp.payroll.bracketsHelp')}
                        first={t('erp.payroll.bandTo')}
                        rows={form.data.brackets}
                        optional
                        error={listError('brackets')}
                        onChange={(rows) => form.setData('brackets', rows)}
                    />
                    <Pairs
                        title={t('erp.payroll.floors')}
                        help={t('erp.payroll.floorsHelp')}
                        first={t('erp.payroll.floorOver')}
                        rows={form.data.floors}
                        error={listError('floors')}
                        onChange={(rows) => form.setData('floors', rows)}
                    />
                </>
            )}
        </FormDialog>
    );
}

/** Rows of an amount and a percent. */
function Pairs({
    title,
    help,
    first,
    rows,
    optional = false,
    error,
    onChange,
}: {
    title: string;
    help: string;
    first: string;
    rows: [string, string][];
    /** The amount may be empty, for "the rest". */
    optional?: boolean;
    error?: string;
    onChange: (rows: [string, string][]) => void;
}) {
    const { t } = useTranslation();
    const set = (row: number, next: [string, string]) =>
        onChange(rows.map((pair, i) => (i === row ? next : pair)));

    return (
        <fieldset className="grid gap-2">
            <legend className="text-sm font-semibold">{title}</legend>
            <p className="text-xs text-muted-foreground">{help}</p>
            {rows.map(([amount, percent], i) => (
                <div key={i} className="flex items-center gap-2">
                    <Input
                        inputMode="decimal"
                        dir="ltr"
                        aria-label={first}
                        placeholder={first}
                        required={!optional}
                        value={amount}
                        onChange={(e) => set(i, [e.target.value, percent])}
                    />
                    <Input
                        inputMode="decimal"
                        dir="ltr"
                        className="w-24 shrink-0"
                        aria-label={t('erp.payroll.percent')}
                        placeholder={t('erp.payroll.percent')}
                        required
                        value={percent}
                        onChange={(e) => set(i, [amount, e.target.value])}
                    />
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="shrink-0"
                        aria-label={t('erp.payroll.removeRow')}
                        onClick={() => onChange(rows.filter((_, j) => j !== i))}
                    >
                        <Trash2 className="size-4" />
                    </Button>
                </div>
            ))}
            <InputError message={error} />
            <Button
                type="button"
                size="sm"
                variant="outline"
                className="w-fit"
                onClick={() => onChange([...rows, ['', '']])}
            >
                <Plus />
                {t('erp.payroll.addRow')}
            </Button>
        </fieldset>
    );
}

function ReviewDialog({ onClose }: { onClose: () => void }) {
    const { t } = useTranslation();
    const form = useForm({ reviewer: '' });

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t('erp.payroll.review')}
            description={t('erp.payroll.reviewHelp')}
            processing={form.processing}
            onSubmit={() =>
                form.post(review.url(), { ...KEEP, onSuccess: onClose })
            }
        >
            <Field
                id="re-name"
                label={t('erp.payroll.reviewer')}
                error={form.errors.reviewer}
            >
                <Input
                    id="re-name"
                    dir="auto"
                    required
                    maxLength={120}
                    value={form.data.reviewer}
                    onChange={(e) => form.setData('reviewer', e.target.value)}
                />
            </Field>
        </FormDialog>
    );
}

PayrollSettings.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpPayroll', href: payrollIndex() },
        { title: 'erp.payroll.settings', href: payrollSettings() },
    ],
};
