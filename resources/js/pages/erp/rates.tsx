import { Head, useForm } from '@inertiajs/react';
import { EyeOff, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Cell,
    DataTable,
    ErpPage,
    Field,
    Money,
    useErpFormat,
} from '@/components/erp/bits';
import { confirmDelete, FormDialog, KEEP } from '@/components/erp/dialogs';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { isoDay } from '@/lib/erp';
import { index as erpHome } from '@/routes/erp';
import {
    destroy as destroyCost,
    store as storeCost,
} from '@/routes/erp/cost-rates';
import { destroy, index as ratesIndex, store } from '@/routes/erp/rates';
import type { Amount } from '@/types';

const TARGETS = ['default', 'project', 'client', 'person'] as const;

type Target = 'default' | 'project' | 'client' | 'person';
type Option = { id: number; name: string };
type Options = { projects: Option[]; clients: Option[]; people: Option[] };
type Props = {
    currency: string;
    billRates: {
        id: number;
        target: Target;
        target_id: number | null;
        name: string | null;
        hourly_rate: Amount;
    }[];
    costRates:
        | {
              id: number;
              user_id: number;
              name: string;
              hourly_cost: Amount;
              effective_from: string;
          }[]
        | null;
    options: Options;
};

const LISTS = {
    project: 'projects',
    client: 'clients',
    person: 'people',
} as const;

/** What an hour is billed at, and what it costs, for those who may see it. */
export default function Rates({
    currency,
    billRates,
    costRates,
    options,
}: Props) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const [adding, setAdding] = useState<'bill' | 'cost' | null>(null);

    return (
        <>
            <Head title={t('nav.erpRates')} />
            <ErpPage
                title={t('nav.erpRates')}
                description={t('erp.rates.description')}
            >
                <section className="max-w-3xl space-y-3">
                    <div className="flex flex-wrap items-center gap-2">
                        <h2 className="me-auto text-base font-semibold">
                            {t('erp.rates.bill')}
                        </h2>
                        <Button size="sm" onClick={() => setAdding('bill')}>
                            <Plus />
                            {t('erp.rates.addBill')}
                        </Button>
                    </div>
                    <DataTable
                        head={[
                            { label: t('erp.rates.for') },
                            { label: t('erp.rates.perHour'), numeric: true },
                            { label: '' },
                        ]}
                    >
                        {billRates.map((rate) => (
                            <tr key={rate.id}>
                                <Cell>
                                    <span className="text-muted-foreground">
                                        {t(`erp.rates.targets.${rate.target}`)}
                                    </span>{' '}
                                    <strong className="font-medium" dir="auto">
                                        {rate.name}
                                    </strong>
                                </Cell>
                                <Cell numeric>
                                    <Money
                                        amount={rate.hourly_rate}
                                        currency={currency}
                                    />
                                </Cell>
                                <Cell className="w-12">
                                    <DeleteButton
                                        label={t('erp.rates.delete')}
                                        onClick={() =>
                                            confirmDelete(
                                                t('erp.rates.confirmDelete'),
                                                destroy.url({
                                                    billRate: rate.id,
                                                }),
                                            )
                                        }
                                    />
                                </Cell>
                            </tr>
                        ))}
                        {billRates.length === 0 && (
                            <tr>
                                <Cell className="text-muted-foreground">
                                    {t('erp.rates.none')}
                                </Cell>
                                <Cell />
                                <Cell />
                            </tr>
                        )}
                    </DataTable>
                </section>

                {costRates && (
                    <section className="max-w-3xl space-y-3">
                        <div className="flex flex-wrap items-center gap-2">
                            <div className="me-auto">
                                <h2 className="text-base font-semibold">
                                    {t('erp.rates.cost')}
                                </h2>
                                <p className="flex items-center gap-1.5 text-sm text-muted-foreground">
                                    <EyeOff className="size-3.5" />
                                    {t('erp.rates.costHidden')}
                                </p>
                            </div>
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => setAdding('cost')}
                            >
                                <Plus />
                                {t('erp.rates.addCost')}
                            </Button>
                        </div>
                        <DataTable
                            head={[
                                { label: t('erp.rates.person') },
                                { label: t('erp.rates.since') },
                                {
                                    label: t('erp.rates.costPerHour'),
                                    numeric: true,
                                },
                                { label: '' },
                            ]}
                        >
                            {costRates.map((rate) => (
                                <tr key={rate.id}>
                                    <Cell className="font-medium">
                                        <span dir="auto">{rate.name}</span>
                                    </Cell>
                                    <Cell className="whitespace-nowrap">
                                        {date(rate.effective_from)}
                                    </Cell>
                                    <Cell numeric>
                                        <Money
                                            amount={rate.hourly_cost}
                                            currency={currency}
                                        />
                                    </Cell>
                                    <Cell className="w-12">
                                        <DeleteButton
                                            label={t('erp.rates.delete')}
                                            onClick={() =>
                                                confirmDelete(
                                                    t(
                                                        'erp.rates.confirmDeleteCost',
                                                    ),
                                                    destroyCost.url({
                                                        costRate: rate.id,
                                                    }),
                                                )
                                            }
                                        />
                                    </Cell>
                                </tr>
                            ))}
                            {costRates.length === 0 && (
                                <tr>
                                    <Cell className="text-muted-foreground">
                                        {t('erp.rates.noCosts')}
                                    </Cell>
                                    <Cell />
                                    <Cell />
                                    <Cell />
                                </tr>
                            )}
                        </DataTable>
                    </section>
                )}
            </ErpPage>
            {adding === 'bill' && (
                <BillDialog
                    options={options}
                    currency={currency}
                    onClose={() => setAdding(null)}
                />
            )}
            {adding === 'cost' && (
                <CostDialog
                    people={options.people}
                    currency={currency}
                    onClose={() => setAdding(null)}
                />
            )}
        </>
    );
}

function DeleteButton({
    label,
    onClick,
}: {
    label: string;
    onClick: () => void;
}) {
    return (
        <Button
            variant="ghost"
            size="icon"
            className="size-8 text-destructive"
            aria-label={label}
            onClick={onClick}
        >
            <Trash2 />
        </Button>
    );
}

function Choices({ options }: { options: Option[] }) {
    return options.map((option) => (
        <option key={option.id} value={option.id}>
            {option.name}
        </option>
    ));
}

function BillDialog({
    options,
    currency,
    onClose,
}: {
    options: Options;
    currency: string;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm<{
        target: Target;
        target_id: string;
        hourly_rate: string;
    }>({ target: 'default', target_id: '', hourly_rate: '' });
    const { target } = form.data;

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t('erp.rates.addBill')}
            description={t('erp.rates.order')}
            processing={form.processing}
            onSubmit={() =>
                form.post(store.url(), { ...KEEP, onSuccess: onClose })
            }
        >
            <Field
                id="rate-target"
                label={t('erp.rates.for')}
                error={form.errors.target}
            >
                <NativeSelect
                    id="rate-target"
                    value={target}
                    onChange={(e) =>
                        form.setData({
                            ...form.data,
                            target: e.target.value as Target,
                            target_id: '',
                        })
                    }
                >
                    {TARGETS.map((key) => (
                        <option key={key} value={key}>
                            {t(`erp.rates.targets.${key}`)}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
            {target !== 'default' && (
                <Field
                    id="rate-target-id"
                    label={t(`erp.rates.targets.${target}`)}
                    error={form.errors.target_id}
                >
                    <NativeSelect
                        id="rate-target-id"
                        required
                        value={form.data.target_id}
                        onChange={(e) =>
                            form.setData('target_id', e.target.value)
                        }
                    >
                        <option value="">{t('erp.pick')}</option>
                        <Choices options={options[LISTS[target]]} />
                    </NativeSelect>
                </Field>
            )}
            <Field
                id="rate-amount"
                label={t('erp.rates.perHourIn', { currency })}
                error={form.errors.hourly_rate}
            >
                <Input
                    id="rate-amount"
                    inputMode="decimal"
                    dir="ltr"
                    required
                    value={form.data.hourly_rate}
                    onChange={(e) =>
                        form.setData('hourly_rate', e.target.value)
                    }
                />
            </Field>
        </FormDialog>
    );
}

function CostDialog({
    people,
    currency,
    onClose,
}: {
    people: Option[];
    currency: string;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({
        user_id: '',
        hourly_cost: '',
        effective_from: `${isoDay().slice(0, 4)}-01-01`,
    });

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t('erp.rates.addCost')}
            description={t('erp.rates.costHelp')}
            processing={form.processing}
            onSubmit={() =>
                form.post(storeCost.url(), { ...KEEP, onSuccess: onClose })
            }
        >
            <Field
                id="cost-person"
                label={t('erp.rates.person')}
                error={form.errors.user_id}
            >
                <NativeSelect
                    id="cost-person"
                    required
                    value={form.data.user_id}
                    onChange={(e) => form.setData('user_id', e.target.value)}
                >
                    <option value="">{t('erp.pick')}</option>
                    <Choices options={people} />
                </NativeSelect>
            </Field>
            <div className="grid grid-cols-2 gap-4">
                <Field
                    id="cost-amount"
                    label={t('erp.rates.costPerHourIn', { currency })}
                    error={form.errors.hourly_cost}
                >
                    <Input
                        id="cost-amount"
                        inputMode="decimal"
                        dir="ltr"
                        required
                        value={form.data.hourly_cost}
                        onChange={(e) =>
                            form.setData('hourly_cost', e.target.value)
                        }
                    />
                </Field>
                <Field
                    id="cost-from"
                    label={t('erp.rates.since')}
                    error={form.errors.effective_from}
                >
                    <Input
                        id="cost-from"
                        type="date"
                        required
                        value={form.data.effective_from}
                        onChange={(e) =>
                            form.setData('effective_from', e.target.value)
                        }
                    />
                </Field>
            </div>
        </FormDialog>
    );
}

Rates.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpRates', href: ratesIndex() },
    ],
};
