import { Head, router, useForm } from '@inertiajs/react';
import { Archive, ArchiveRestore, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Cell,
    DataTable,
    Empty,
    ErpPage,
    Facts,
    Field,
    Panel,
    Pill,
} from '@/components/erp/bits';
import { ACT, confirmDelete, FormDialog, KEEP } from '@/components/erp/dialogs';
import { PersonName, useDays } from '@/components/erp/people';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { trimNumber } from '@/lib/erp';
import { index as erpHome } from '@/routes/erp';
import {
    balances as balancesPage,
    index as leaveIndex,
} from '@/routes/erp/leave';
import { update as updateAllowance } from '@/routes/erp/leave/allowances';
import { destroy, store, update } from '@/routes/erp/leave/types';
import type { ErpPerson, LeaveBalance, LeaveType } from '@/types';

const TICKS = ['paid', 'counts_weekends'] as const;

type Row = { person: ErpPerson; balances: LeaveBalance[] };
const STEP_PARTS = ['days', 'percent'] as const;

type Props = { year: number; types: LeaveType[]; rows: Row[]; runs: boolean };
type Editing = { person: ErpPerson; type: LeaveType; balance: LeaveBalance };

/** What each person has left of each leave, and the types themselves. */
export default function Balances({ year, types, rows, runs }: Props) {
    const { t } = useTranslation();
    const days = useDays();
    const [editing, setEditing] = useState<Editing | null>(null);
    const [type, setType] = useState<LeaveType | 'new' | null>(null);
    // A type with no limit has no balance, only what was taken.
    const shown = types.filter((one) => !one.archived);

    return (
        <>
            <Head title={t('erp.leave.balancesTitle')} />
            <ErpPage
                title={t('erp.leave.balancesTitle')}
                description={t(
                    runs
                        ? 'erp.leave.balancesHelp'
                        : 'erp.leave.balancesHelpManager',
                )}
                actions={
                    <NativeSelect
                        className="w-auto"
                        aria-label={t('erp.leave.year')}
                        value={year}
                        onChange={(e) =>
                            router.get(balancesPage.url(), {
                                year: e.target.value,
                            })
                        }
                    >
                        {[-2, -1, 0, 1]
                            .map((n) => new Date().getFullYear() + n)
                            .concat(year)
                            .filter((one, i, all) => all.indexOf(one) === i)
                            .sort((a, b) => a - b)
                            .map((one) => (
                                <option key={one} value={one}>
                                    {one}
                                </option>
                            ))}
                    </NativeSelect>
                }
            >
                {rows.length === 0 ? (
                    <Empty title={t('erp.people.noTeam')} />
                ) : (
                    <DataTable
                        head={[
                            { label: t('erp.people.person') },
                            ...shown.map((one) => ({
                                label: one.name,
                                numeric: true,
                            })),
                        ]}
                    >
                        {rows.map(({ person, balances }) => (
                            <tr key={person.id}>
                                <Cell className="min-w-48">
                                    <PersonName
                                        person={person}
                                        note={person.department}
                                    />
                                </Cell>
                                {shown.map((one) => {
                                    const balance = balances.find(
                                        (b) => b.type_id === one.id,
                                    );

                                    return (
                                        <Cell key={one.id} numeric>
                                            {balance && (
                                                <BalanceCell
                                                    balance={balance}
                                                    label={`${person.name}, ${one.name}`}
                                                    onEdit={
                                                        runs
                                                            ? () =>
                                                                  setEditing({
                                                                      person,
                                                                      type: one,
                                                                      balance,
                                                                  })
                                                            : undefined
                                                    }
                                                />
                                            )}
                                        </Cell>
                                    );
                                })}
                            </tr>
                        ))}
                    </DataTable>
                )}

                {runs && (
                    <Panel
                        title={t('erp.leave.typesTitle')}
                        action={
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => setType('new')}
                            >
                                <Plus />
                                {t('erp.leave.addType')}
                            </Button>
                        }
                    >
                        <p className="mb-3 text-sm text-muted-foreground">
                            {t('erp.leave.typesHelp')}
                        </p>
                        <ul className="divide-y">
                            {types.map((one) => (
                                <li
                                    key={one.id}
                                    className="flex items-center gap-3 py-2.5"
                                >
                                    <div className="me-auto min-w-0">
                                        <p className="flex flex-wrap items-center gap-2 font-medium">
                                            <span dir="auto">{one.name}</span>
                                            {one.archived && (
                                                <Pill tone="neutral">
                                                    {t('erp.items.archived')}
                                                </Pill>
                                            )}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            <Facts
                                                of={[
                                                    one.yearly_days === null
                                                        ? t('erp.leave.noLimit')
                                                        : t(
                                                              'erp.leave.yearly',
                                                              {
                                                                  days: days(
                                                                      one.yearly_days,
                                                                  ),
                                                              },
                                                          ),
                                                    t(
                                                        one.paid
                                                            ? 'erp.leave.paid'
                                                            : 'erp.leave.unpaid',
                                                    ),
                                                    one.parent_id !== null &&
                                                        t('erp.leave.offOf', {
                                                            name: types.find(
                                                                (p) =>
                                                                    p.id ===
                                                                    one.parent_id,
                                                            )?.name,
                                                        }),
                                                    ...one.pay_steps.map(
                                                        (step) =>
                                                            t(
                                                                'erp.payslips.daysAt',
                                                                {
                                                                    days: days(
                                                                        step.days,
                                                                    ),
                                                                    percent:
                                                                        trimNumber(
                                                                            step.percent,
                                                                        ),
                                                                },
                                                            ),
                                                    ),
                                                    one.counts_weekends &&
                                                        t(
                                                            'erp.leave.countsWeekends',
                                                        ),
                                                ]}
                                            />
                                        </p>
                                    </div>
                                    <TypeActions
                                        type={one}
                                        onEdit={() => setType(one)}
                                    />
                                </li>
                            ))}
                        </ul>
                    </Panel>
                )}
            </ErpPage>

            {editing && (
                <AllowanceDialog
                    {...editing}
                    year={year}
                    onClose={() => setEditing(null)}
                />
            )}
            {type && (
                <TypeDialog
                    type={type === 'new' ? null : type}
                    types={types}
                    onClose={() => setType(null)}
                />
            )}
        </>
    );
}

function BalanceCell({
    balance,
    label,
    onEdit,
}: {
    balance: LeaveBalance;
    label: string;
    onEdit?: () => void;
}) {
    const { t } = useTranslation();
    const days = useDays();

    if (balance.left === null) {
        return (
            <span className="text-muted-foreground">
                {balance.used > 0
                    ? t('erp.leave.used', { days: days(balance.used) })
                    : '—'}
            </span>
        );
    }

    const text = (
        <bdi>
            <span className="font-semibold">{balance.left}</span>
            <span className="text-muted-foreground">{` / ${balance.total}`}</span>
        </bdi>
    );

    return onEdit ? (
        <button
            type="button"
            className="rounded px-1 underline decoration-dotted underline-offset-4 hover:text-primary"
            aria-label={t('erp.leave.editBalance', { of: label })}
            onClick={onEdit}
        >
            {text}
        </button>
    ) : (
        text
    );
}

function TypeActions({
    type,
    onEdit,
}: {
    type: LeaveType;
    onEdit: () => void;
}) {
    const { t } = useTranslation();
    const params = { leaveType: type.id };

    return (
        <div className="flex shrink-0">
            <Button
                variant="ghost"
                size="icon"
                className="size-8"
                aria-label={t('erp.leave.editType')}
                onClick={onEdit}
            >
                <Pencil />
            </Button>
            <Button
                variant="ghost"
                size="icon"
                className="size-8"
                aria-label={t(
                    type.archived ? 'erp.items.restore' : 'erp.items.archive',
                )}
                onClick={() =>
                    router.patch(
                        update.url(params),
                        { ...type, archived: !type.archived },
                        ACT,
                    )
                }
            >
                {type.archived ? <ArchiveRestore /> : <Archive />}
            </Button>
            <Button
                variant="ghost"
                size="icon"
                className="size-8 text-destructive"
                aria-label={t('erp.leave.deleteType')}
                onClick={() =>
                    confirmDelete(
                        t('erp.leave.confirmDeleteType', { name: type.name }),
                        destroy.url(params),
                    )
                }
            >
                <Trash2 />
            </Button>
        </div>
    );
}

function AllowanceDialog({
    person,
    type,
    balance,
    year,
    onClose,
}: Editing & { year: number; onClose: () => void }) {
    const { t } = useTranslation();
    const days = useDays();
    const form = useForm({
        user_id: person.id,
        leave_type_id: type.id,
        year,
        days:
            balance.yearly !== null && balance.yearly !== type.yearly_days
                ? String(balance.yearly)
                : '',
        adjustment: balance.adjustment ? String(balance.adjustment) : '',
    });

    return (
        <FormDialog
            open
            onClose={onClose}
            title={`${person.name}: ${type.name} ${year}`}
            description={t('erp.leave.allowanceHelp')}
            processing={form.processing}
            onSubmit={() =>
                form.put(updateAllowance.url(), { ...KEEP, onSuccess: onClose })
            }
            error={form.errors.user_id}
        >
            <Field
                id="al-days"
                label={t('erp.leave.daysThisYear')}
                error={form.errors.days}
                hint={
                    type.yearly_days === null
                        ? undefined
                        : t('erp.leave.daysHint', {
                              days: days(type.yearly_days),
                          })
                }
            >
                <Input
                    id="al-days"
                    type="number"
                    step={0.5}
                    min={0}
                    max={366}
                    autoFocus
                    placeholder={String(type.yearly_days ?? '')}
                    value={form.data.days}
                    onChange={(e) => form.setData('days', e.target.value)}
                />
            </Field>
            <Field
                id="al-adjust"
                label={t('erp.leave.adjustment')}
                error={form.errors.adjustment}
                hint={t('erp.leave.adjustmentHint')}
            >
                <Input
                    id="al-adjust"
                    type="number"
                    step={0.5}
                    min={-366}
                    max={366}
                    value={form.data.adjustment}
                    onChange={(e) => form.setData('adjustment', e.target.value)}
                />
            </Field>
        </FormDialog>
    );
}

function TypeDialog({
    type,
    types,
    onClose,
}: {
    type: LeaveType | null;
    types: LeaveType[];
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({
        name: type?.name ?? '',
        yearly_days: type?.yearly_days == null ? '' : String(type.yearly_days),
        paid: type?.paid ?? true,
        counts_weekends: type?.counts_weekends ?? false,
        parent_id: String(type?.parent_id ?? ''),
        pay_steps: (type?.pay_steps ?? []).map((step) => ({
            days: String(step.days),
            percent: trimNumber(step.percent),
        })),
    });
    const stepError = Object.entries(form.errors).find(([key]) =>
        key.startsWith('pay_steps'),
    )?.[1];
    const setSteps = (
        change: (
            steps: typeof form.data.pay_steps,
        ) => typeof form.data.pay_steps,
    ) => form.setData('pay_steps', change(form.data.pay_steps));
    const parents = types.filter(
        (one) => one.parent_id === null && one.id !== type?.id && !one.archived,
    );
    const options = { ...KEEP, onSuccess: onClose };

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t(type ? 'erp.leave.editType' : 'erp.leave.addType')}
            processing={form.processing}
            onSubmit={() =>
                type
                    ? form.patch(update.url({ leaveType: type.id }), options)
                    : form.post(store.url(), options)
            }
        >
            <Field
                id="lt-name"
                label={t('erp.leave.typeName')}
                error={form.errors.name}
            >
                <Input
                    id="lt-name"
                    dir="auto"
                    required
                    autoFocus
                    maxLength={80}
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                />
            </Field>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field
                    id="lt-days"
                    label={t('erp.leave.yearlyDays')}
                    error={form.errors.yearly_days}
                    hint={t('erp.leave.yearlyDaysHint')}
                >
                    <Input
                        id="lt-days"
                        type="number"
                        step={0.5}
                        min={0}
                        max={366}
                        value={form.data.yearly_days}
                        onChange={(e) =>
                            form.setData('yearly_days', e.target.value)
                        }
                    />
                </Field>
                <Field
                    id="lt-parent"
                    label={t('erp.leave.alsoOff')}
                    error={form.errors.parent_id}
                >
                    <NativeSelect
                        id="lt-parent"
                        value={form.data.parent_id}
                        onChange={(e) =>
                            form.setData('parent_id', e.target.value)
                        }
                    >
                        <option value="">{t('erp.leave.ownBalance')}</option>
                        {parents.map((one) => (
                            <option key={one.id} value={one.id}>
                                {one.name}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            </div>
            {form.data.paid && (
                <fieldset className="grid gap-2">
                    <legend className="text-sm font-medium">
                        {t('erp.leave.steps')}
                    </legend>
                    <p className="text-xs text-muted-foreground">
                        {t('erp.leave.stepsHelp')}
                    </p>
                    {form.data.pay_steps.map((step, i) => (
                        <div key={i} className="flex items-center gap-2">
                            {STEP_PARTS.map((name) => (
                                <Input
                                    key={name}
                                    inputMode="decimal"
                                    dir="ltr"
                                    required
                                    aria-label={t(`erp.leave.step.${name}`)}
                                    placeholder={t(`erp.leave.step.${name}`)}
                                    value={step[name]}
                                    onChange={(e) =>
                                        setSteps((steps) =>
                                            steps.map((one, j) =>
                                                j === i
                                                    ? {
                                                          ...one,
                                                          [name]: e.target
                                                              .value,
                                                      }
                                                    : one,
                                            ),
                                        )
                                    }
                                />
                            ))}
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="shrink-0"
                                aria-label={t('erp.payroll.removeRow')}
                                onClick={() =>
                                    setSteps((steps) =>
                                        steps.filter((_, j) => j !== i),
                                    )
                                }
                            >
                                <Trash2 className="size-4" />
                            </Button>
                        </div>
                    ))}
                    <InputError message={stepError} />
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        className="w-fit"
                        onClick={() =>
                            setSteps((steps) => [
                                ...steps,
                                { days: '', percent: '' },
                            ])
                        }
                    >
                        <Plus />
                        {t('erp.leave.addStep')}
                    </Button>
                </fieldset>
            )}
            {TICKS.map((key) => (
                <div key={key} className="flex items-center gap-2.5">
                    <Checkbox
                        id={`lt-${key}`}
                        checked={form.data[key]}
                        onCheckedChange={(on) => form.setData(key, on === true)}
                    />
                    <Label htmlFor={`lt-${key}`}>
                        {t(
                            key === 'paid'
                                ? 'erp.leave.paid'
                                : 'erp.leave.countsWeekends',
                        )}
                    </Label>
                </div>
            ))}
        </FormDialog>
    );
}

Balances.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpLeave', href: leaveIndex() },
        { title: 'erp.leave.balancesTitle', href: balancesPage() },
    ],
};
