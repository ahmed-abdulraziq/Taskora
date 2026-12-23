import { Head, router, useForm } from '@inertiajs/react';
import {
    Clock,
    FileText,
    HandCoins,
    Landmark,
    Receipt,
    TreePalm,
    TrendingUp,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { ErpPage, Field, Panel } from '@/components/erp/bits';
import { KEEP } from '@/components/erp/dialogs';
import { LegalFields } from '@/components/erp/legal-fields';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { trimNumber } from '@/lib/erp';
import { disable, enable, settings as erpSettings } from '@/routes/erp';
import { update } from '@/routes/erp/settings';
import type { ErpSettings } from '@/types';

type Props = {
    settings: ErpSettings;
    currencies: string[];
    currencyLocked: boolean;
    can: { switch: boolean; finance: boolean };
};

/** Turning the ERP on, and how it works for the company once it is. */
export default function Settings(props: Props) {
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('nav.erpSettings')} />
            {props.settings.enabled ? <Form {...props} /> : <Intro />}
        </>
    );
}

function Intro() {
    const { t } = useTranslation();
    const points = [
        ['quotes', FileText],
        ['statements', Clock],
        ['expenses', Receipt],
        ['profit', TrendingUp],
        ['leave', TreePalm],
        ['advances', HandCoins],
    ] as const;

    return (
        <div className="mx-auto flex w-full max-w-3xl flex-col items-center gap-6 p-4 py-10 text-center md:p-10">
            <span className="flex size-14 items-center justify-center rounded-2xl bg-primary/10 text-primary">
                <Landmark className="size-7" />
            </span>
            <div className="space-y-2">
                <h1 className="text-2xl font-semibold">
                    {t('erp.intro.title')}
                </h1>
                <p className="text-muted-foreground">{t('erp.intro.text')}</p>
            </div>
            <ul className="grid w-full gap-3 text-start sm:grid-cols-2">
                {points.map(([key, Icon]) => (
                    <li key={key} className="rounded-2xl border bg-card p-4">
                        <p className="flex items-center gap-2 font-medium">
                            <Icon className="size-4 text-primary" />
                            {t(`erp.intro.${key}`)}
                        </p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {t(`erp.intro.${key}Text`)}
                        </p>
                    </li>
                ))}
            </ul>
            <div className="space-y-2">
                <Button size="lg" onClick={() => router.post(enable.url())}>
                    {t('erp.intro.enable')}
                </Button>
                <p className="text-sm text-muted-foreground">
                    {t('erp.intro.note')}
                </p>
            </div>
        </div>
    );
}

function Form({ settings, currencies, currencyLocked, can }: Props) {
    const { t } = useTranslation();
    const form = useForm({
        currency: settings.currency,
        tax_registered: settings.tax_registered,
        tax_rate: trimNumber(settings.tax_rate),
        payment_days: String(settings.payment_days),
        quote_valid_days: String(settings.quote_valid_days),
        terms: settings.terms ?? '',
        legal: settings.legal,
        leads_see_profit: settings.leads_see_profit,
        uses_stock: settings.uses_stock,
        remind_clients: settings.remind_clients,
        locked_until: settings.locked_until ?? '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(update.url(), KEEP);
    };

    const turnOff = () => {
        if (window.confirm(t('erp.settings.confirmOff'))) {
            router.post(disable.url());
        }
    };

    return (
        <ErpPage
            title={t('nav.erpSettings')}
            description={t('erp.settings.description')}
        >
            <form onSubmit={submit} className="grid max-w-3xl gap-4">
                <Panel title={t('erp.settings.legal')}>
                    <p className="mb-4 text-sm text-muted-foreground">
                        {t('erp.settings.legalHelp')}
                    </p>
                    <LegalFields
                        value={form.data.legal}
                        onChange={(legal) => form.setData('legal', legal)}
                        errors={form.errors}
                    />
                </Panel>

                <Panel title={t('erp.settings.money')}>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            id="currency"
                            label={t('erp.settings.currency')}
                            error={form.errors.currency}
                            hint={
                                currencyLocked
                                    ? t('erp.settings.currencyLocked')
                                    : undefined
                            }
                        >
                            <NativeSelect
                                id="currency"
                                value={form.data.currency}
                                disabled={currencyLocked}
                                onChange={(e) =>
                                    form.setData('currency', e.target.value)
                                }
                            >
                                {currencies.map((currency) => (
                                    <option key={currency} value={currency}>
                                        {currency}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Field
                            id="tax-rate"
                            label={t('erp.settings.taxRate')}
                            error={form.errors.tax_rate}
                        >
                            <Input
                                id="tax-rate"
                                inputMode="decimal"
                                dir="ltr"
                                value={form.data.tax_rate}
                                disabled={!form.data.tax_registered}
                                onChange={(e) =>
                                    form.setData('tax_rate', e.target.value)
                                }
                            />
                        </Field>
                        <Tick
                            id="tax-registered"
                            label={t('erp.settings.taxRegistered')}
                            hint={t('erp.settings.taxRegisteredHelp')}
                            checked={form.data.tax_registered}
                            onChange={(on) =>
                                form.setData('tax_registered', on)
                            }
                        />
                    </div>
                </Panel>

                <Panel title={t('erp.settings.documents')}>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            id="payment-days"
                            label={t('erp.settings.paymentDays')}
                            error={form.errors.payment_days}
                        >
                            <Input
                                id="payment-days"
                                type="number"
                                min={0}
                                max={365}
                                value={form.data.payment_days}
                                onChange={(e) =>
                                    form.setData('payment_days', e.target.value)
                                }
                            />
                        </Field>
                        <Field
                            id="valid-days"
                            label={t('erp.settings.quoteValidDays')}
                            error={form.errors.quote_valid_days}
                        >
                            <Input
                                id="valid-days"
                                type="number"
                                min={1}
                                max={365}
                                value={form.data.quote_valid_days}
                                onChange={(e) =>
                                    form.setData(
                                        'quote_valid_days',
                                        e.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field
                            id="terms"
                            label={t('erp.settings.terms')}
                            error={form.errors.terms}
                            hint={t('erp.settings.termsHelp')}
                            className="sm:col-span-2"
                        >
                            <Textarea
                                id="terms"
                                rows={4}
                                dir="auto"
                                value={form.data.terms}
                                onChange={(e) =>
                                    form.setData('terms', e.target.value)
                                }
                            />
                        </Field>
                        <div className="sm:col-span-2">
                            <Tick
                                id="remind-clients"
                                label={t('erp.settings.remindClients')}
                                hint={t('erp.settings.remindClientsHelp')}
                                checked={form.data.remind_clients}
                                onChange={(on) =>
                                    form.setData('remind_clients', on)
                                }
                            />
                        </div>
                    </div>
                </Panel>

                <Panel title={t('erp.settings.products')}>
                    <Tick
                        id="uses-stock"
                        label={t('erp.settings.usesStock')}
                        hint={t('erp.settings.usesStockHelp')}
                        checked={form.data.uses_stock}
                        onChange={(on) => form.setData('uses_stock', on)}
                    />
                </Panel>

                {can.finance && (
                    <Panel title={t('erp.settings.control')}>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Tick
                                id="leads-profit"
                                label={t('erp.settings.leadsSeeProfit')}
                                hint={t('erp.settings.leadsSeeProfitHelp')}
                                checked={form.data.leads_see_profit}
                                onChange={(on) =>
                                    form.setData('leads_see_profit', on)
                                }
                            />
                            <Field
                                id="locked-until"
                                label={t('erp.settings.lockedUntil')}
                                hint={t('erp.settings.lockedUntilHelp')}
                                error={form.errors.locked_until}
                            >
                                <Input
                                    id="locked-until"
                                    type="date"
                                    value={form.data.locked_until}
                                    onChange={(e) =>
                                        form.setData(
                                            'locked_until',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                        </div>
                    </Panel>
                )}

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Button type="submit" disabled={form.processing}>
                        {form.processing && <Spinner />}
                        {t('common.save')}
                    </Button>
                    {can.switch && (
                        <Button
                            type="button"
                            variant="ghost"
                            className="text-destructive"
                            onClick={turnOff}
                        >
                            {t('erp.settings.turnOff')}
                        </Button>
                    )}
                </div>
            </form>
        </ErpPage>
    );
}

function Tick({
    id,
    label,
    hint,
    checked,
    onChange,
}: {
    id: string;
    label: string;
    hint: string;
    checked: boolean;
    onChange: (on: boolean) => void;
}) {
    return (
        <div className="flex items-start gap-2.5">
            <Checkbox
                id={id}
                className="mt-0.5"
                checked={checked}
                onCheckedChange={(on) => onChange(on === true)}
            />
            <div className="grid gap-1">
                <Label htmlFor={id}>{label}</Label>
                <p className="text-xs text-muted-foreground">{hint}</p>
            </div>
        </div>
    );
}

Settings.layout = {
    breadcrumbs: [{ title: 'nav.erpSettings', href: erpSettings() }],
};
