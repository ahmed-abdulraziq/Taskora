import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Handshake,
    Paperclip,
    Pencil,
    Plus,
    Trash2,
    Upload,
} from 'lucide-react';
import { useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Empty,
    ErpPage,
    Facts,
    Field,
    Money,
    Panel,
    Pill,
    useErpFormat,
} from '@/components/erp/bits';
import { ACT, confirmDelete, FormDialog, KEEP } from '@/components/erp/dialogs';
import { ContractAlerts, ContractPay } from '@/components/erp/payroll';
import { SettlementDialog } from '@/components/erp/settlement';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { addDays } from '@/lib/calendar';
import { trimNumber } from '@/lib/erp';
import { index as erpHome } from '@/routes/erp';
import {
    destroy,
    end,
    file as openFile,
    index as contractsIndex,
    store,
    update,
} from '@/routes/erp/contracts';
import {
    destroy as detach,
    store as attach,
} from '@/routes/erp/contracts/file';
import { update as savePerson } from '@/routes/erp/contracts/person';
import { settings as payrollSettings } from '@/routes/erp/payroll';
import { show as showSettlement } from '@/routes/erp/settlements';
import type {
    Contract,
    ContractAlert,
    EmployeeFile,
    LeavingReason,
    PayrollInsurance,
    SettlementStart,
} from '@/types';

type Props = {
    person: {
        id: number;
        name: string;
        avatar_url: string | null;
        department: string | null;
    };
    active: boolean;
    job_title: string | null;
    joined_on: string | null;
    contracts: Contract[];
    file: EmployeeFile;
    alerts: ContractAlert[];
    approved_to: string | null;
    can_change: boolean;
    currency: string;
    country: 'SA' | 'EG' | null;
    insurances: PayrollInsurance[];
    reasons: LeavingReason[];
    /** What a settlement starts from, once they left. */
    settle: (SettlementStart & { contract_id: number }) | null;
    today: string;
};

const STATE_TONES = {
    active: 'good',
    upcoming: 'info',
    finished: 'neutral',
} as const;
const KINDS = ['open', 'fixed'] as const;
const PARTS = ['basic', 'housing', 'transport', 'other'] as const;

/** One person's contracts, latest first, and where their salary goes. */
export default function ContractPerson(props: Props) {
    const { person, contracts, file, can_change: canChange } = props;
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const [form, setForm] = useState<{ contract: Contract | null } | null>(
        null,
    );
    const [ending, setEnding] = useState<Contract | null>(null);
    const [editing, setEditing] = useState(false);
    const [settling, setSettling] = useState(false);
    const { settle } = props;

    return (
        <>
            <Head title={person.name} />
            <ErpPage
                title={person.name}
                description={
                    <Facts
                        of={[
                            props.job_title,
                            person.department,
                            props.joined_on &&
                                t('erp.contracts.joined', {
                                    date: date(props.joined_on),
                                }),
                            !props.active && t('erp.contracts.left'),
                        ]}
                    />
                }
                actions={
                    canChange &&
                    props.active && (
                        <Button onClick={() => setForm({ contract: null })}>
                            <Plus />
                            {t(
                                contracts.length > 0
                                    ? 'erp.contracts.renew'
                                    : 'erp.contracts.add',
                            )}
                        </Button>
                    )
                }
            >
                {props.alerts.length > 0 && (
                    <div className="flex flex-wrap gap-1.5">
                        <ContractAlerts alerts={props.alerts} />
                    </div>
                )}
                {settle && canChange && (
                    <div className="flex flex-wrap items-center gap-3 rounded-2xl border bg-card p-4 text-sm">
                        <div className="me-auto min-w-0 flex-1 basis-60">
                            <p className="font-medium">
                                {t('erp.settlement.offer', {
                                    date: date(settle.left_on),
                                })}
                            </p>
                            <p className="text-muted-foreground">
                                {t('erp.settlement.offerHelp')}
                            </p>
                        </div>
                        <Button size="sm" onClick={() => setSettling(true)}>
                            {t('erp.settlement.start')}
                        </Button>
                    </div>
                )}
                {!canChange && (
                    <p className="rounded-lg bg-muted px-3 py-2 text-sm">
                        {t('erp.contracts.ownLocked')}
                    </p>
                )}

                <div className="grid items-start gap-4 lg:grid-cols-3">
                    <div className="space-y-4 lg:col-span-2">
                        {contracts.length === 0 ? (
                            <Empty
                                title={t('erp.contracts.emptyTitle')}
                                text={t('erp.contracts.emptyText')}
                            />
                        ) : (
                            contracts.map((contract) => (
                                <ContractCard
                                    key={contract.id}
                                    contract={contract}
                                    canChange={canChange}
                                    onEdit={() => setForm({ contract })}
                                    onEnd={() => setEnding(contract)}
                                />
                            ))
                        )}
                    </div>
                    <Panel
                        title={t('erp.contracts.details')}
                        action={
                            canChange && (
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => setEditing(true)}
                                >
                                    <Pencil />
                                    {t('erp.document.edit')}
                                </Button>
                            )
                        }
                    >
                        <dl className="space-y-3 text-sm">
                            <Detail
                                label={t('erp.contracts.idNumber')}
                                value={file.id_number}
                                ltr
                            />
                            <Detail
                                label={t('erp.contracts.idExpires')}
                                value={date(file.id_expires_on)}
                            />
                            <Detail
                                label={t('erp.contracts.bank')}
                                value={file.bank_name}
                            />
                            <Detail
                                label={t('erp.contracts.iban')}
                                value={
                                    file.iban?.replace(/(.{4})/g, '$1 ') ?? null
                                }
                                ltr
                            />
                        </dl>
                        <p className="mt-4 text-xs text-muted-foreground">
                            {t('erp.contracts.detailsPrivacy')}
                        </p>
                    </Panel>
                </div>
            </ErpPage>

            {form && (
                <ContractDialog
                    {...props}
                    contract={form.contract}
                    onClose={() => setForm(null)}
                />
            )}
            {ending && (
                <EndDialog
                    contract={ending}
                    today={props.today}
                    onClose={() => setEnding(null)}
                />
            )}
            {settling && settle && (
                <SettlementDialog
                    contractId={settle.contract_id}
                    start={settle}
                    reasons={props.reasons}
                    onClose={() => setSettling(false)}
                />
            )}
            {editing && (
                <DetailsDialog
                    person={person.id}
                    file={file}
                    onClose={() => setEditing(false)}
                />
            )}
        </>
    );
}

function Detail({
    label,
    value,
    ltr = false,
}: {
    label: string;
    value: string | null;
    ltr?: boolean;
}) {
    const { t } = useTranslation();

    return (
        <div>
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="break-words">
                {value ? (
                    <bdi dir={ltr ? 'ltr' : 'auto'}>{value}</bdi>
                ) : (
                    <span className="text-muted-foreground">
                        {t('erp.contracts.notSet')}
                    </span>
                )}
            </dd>
        </div>
    );
}

function ContractCard({
    contract,
    canChange,
    onEdit,
    onEnd,
}: {
    contract: Contract;
    canChange: boolean;
    onEdit: () => void;
    onEnd: () => void;
}) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const picker = useRef<HTMLInputElement>(null);
    const params = { contract: contract.id };

    return (
        <section className="space-y-4 rounded-2xl border bg-card p-4">
            <div className="space-y-1">
                <p className="flex flex-wrap items-center gap-2">
                    <span className="font-semibold">
                        {contract.ends_on
                            ? t('erp.contracts.period', {
                                  from: date(contract.starts_on),
                                  to: date(contract.ends_on),
                              })
                            : t('erp.contracts.from', {
                                  date: date(contract.starts_on),
                              })}
                    </span>
                    <Pill tone={STATE_TONES[contract.state]}>
                        {t(`erp.contracts.states.${contract.state}`)}
                    </Pill>
                </p>
                <p className="text-sm text-muted-foreground">
                    <Facts
                        of={[
                            contract.job_title,
                            t(`erp.contracts.kinds.${contract.kind}`),
                            contract.probation_ends_on &&
                                t('erp.contracts.probationUntil', {
                                    date: date(contract.probation_ends_on),
                                }),
                            contract.insurance
                                ? t(`erp.schemes.${contract.insurance}`)
                                : t('erp.contracts.notInsured'),
                            contract.taxed && t('erp.contracts.taxed'),
                        ]}
                    />
                </p>
                {contract.insurance_wage && (
                    <p className="text-sm text-muted-foreground">
                        {t('erp.contracts.insuredOn')}{' '}
                        <Money
                            amount={contract.insurance_wage}
                            currency={contract.currency}
                        />
                    </p>
                )}
            </div>
            <ContractPay contract={contract} />
            {(contract.end_reason || contract.note) && (
                <div className="space-y-1 text-sm">
                    {contract.end_reason && (
                        <p dir="auto">{contract.end_reason}</p>
                    )}
                    {contract.note && <p dir="auto">{contract.note}</p>}
                </div>
            )}
            <div className="flex flex-wrap items-center gap-2 border-t pt-3 empty:hidden">
                {contract.settlement && (
                    <Button size="sm" variant="outline" asChild>
                        <Link
                            href={showSettlement({
                                settlement: contract.settlement.id,
                            })}
                        >
                            <Handshake />
                            {t('erp.settlement.title')}
                        </Link>
                    </Button>
                )}
                {contract.file_name && (
                    <Button size="sm" variant="outline" asChild>
                        <a
                            href={openFile.url(params)}
                            target="_blank"
                            rel="noreferrer"
                        >
                            <Paperclip />
                            {t('erp.contracts.openFile')}
                        </a>
                    </Button>
                )}
                {canChange && (
                    <>
                        <input
                            ref={picker}
                            type="file"
                            className="sr-only"
                            tabIndex={-1}
                            aria-hidden
                            accept=".pdf,.jpg,.jpeg,.png,.webp"
                            onChange={(e) => {
                                const chosen = e.target.files?.[0];
                                e.target.value = '';

                                if (chosen) {
                                    router.post(
                                        attach.url(params),
                                        { file: chosen },
                                        { ...ACT, forceFormData: true },
                                    );
                                }
                            }}
                        />
                        <Button
                            size="sm"
                            variant="ghost"
                            onClick={() => picker.current?.click()}
                        >
                            <Upload />
                            {t(
                                contract.file_name
                                    ? 'erp.contracts.replaceFile'
                                    : 'erp.contracts.addFile',
                            )}
                        </Button>
                        {contract.file_name && (
                            <Button
                                size="sm"
                                variant="ghost"
                                onClick={() =>
                                    confirmDelete(
                                        t('erp.contracts.confirmRemoveFile'),
                                        detach.url(params),
                                    )
                                }
                            >
                                {t('erp.contracts.removeFile')}
                            </Button>
                        )}
                        <Button size="sm" variant="ghost" onClick={onEdit}>
                            <Pencil />
                            {t('erp.document.edit')}
                        </Button>
                        {contract.state !== 'finished' && !contract.ended && (
                            <Button size="sm" variant="ghost" onClick={onEnd}>
                                {t('erp.contracts.end')}
                            </Button>
                        )}
                        {!contract.used && (
                            <Button
                                size="icon"
                                variant="ghost"
                                className="size-8 text-destructive"
                                aria-label={t('erp.contracts.delete')}
                                onClick={() =>
                                    confirmDelete(
                                        t('erp.contracts.confirmDelete'),
                                        destroy.url(params),
                                    )
                                }
                            >
                                <Trash2 className="size-4" />
                            </Button>
                        )}
                    </>
                )}
            </div>
        </section>
    );
}

/** A first contract, a new one after the last, or a correction to one. */
function ContractDialog({
    person,
    contracts,
    contract,
    job_title: jobTitle,
    joined_on: joinedOn,
    approved_to: approvedTo,
    currency,
    country,
    insurances,
    today,
    onClose,
}: Props & { contract: Contract | null; onClose: () => void }) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    // A renewal starts from what the last one says.
    const from = contract ?? contracts[0] ?? null;
    const fixed = contract?.used ?? false;
    const firstDay = () => {
        if (contracts.length === 0) {
            return joinedOn ?? today;
        }

        return approvedTo && approvedTo >= today
            ? addDays(approvedTo, 1)
            : today;
    };
    const form = useForm({
        kind: from?.kind ?? 'open',
        job_title: from?.job_title ?? jobTitle ?? '',
        starts_on: contract?.starts_on ?? firstDay(),
        ends_on: contract?.ends_on ?? '',
        probation_ends_on: contract?.probation_ends_on ?? '',
        basic: from ? trimNumber(from.basic) : '',
        housing: from ? trimNumber(from.housing) : '0',
        transport: from ? trimNumber(from.transport) : '0',
        other: from ? trimNumber(from.other) : '0',
        insurance: from?.insurance ?? '',
        insurance_wage: from?.insurance_wage
            ? trimNumber(from.insurance_wage)
            : '',
        taxed: from ? from.taxed : country === 'EG',
        note: contract?.note ?? '',
    });
    const errors = form.errors as Partial<Record<string, string>>;
    const total = PARTS.reduce(
        (sum, part) => sum + (Number(form.data[part]) || 0),
        0,
    );
    const running =
        !contract &&
        contracts.find(
            (one) =>
                one.starts_on < form.data.starts_on &&
                (!one.ends_on || one.ends_on >= form.data.starts_on),
        );

    const submit = () => {
        const options = { ...KEEP, onSuccess: onClose };

        if (contract) {
            form.put(update.url({ contract: contract.id }), options);
        } else {
            form.post(store.url({ user: person.id }), options);
        }
    };

    return (
        <FormDialog
            open
            wide
            onClose={onClose}
            title={t(
                contract
                    ? 'erp.contracts.edit'
                    : contracts.length > 0
                      ? 'erp.contracts.renew'
                      : 'erp.contracts.add',
            )}
            description={
                fixed
                    ? t('erp.contracts.usedHelp')
                    : running
                      ? t('erp.contracts.renewHelp', {
                            date: date(addDays(form.data.starts_on, -1)),
                        })
                      : undefined
            }
            processing={form.processing}
            onSubmit={submit}
            error={errors.contract}
        >
            <div className="grid gap-4 sm:grid-cols-2">
                <Field
                    id="co-kind"
                    label={t('erp.contracts.kind')}
                    error={errors.kind}
                >
                    <NativeSelect
                        id="co-kind"
                        value={form.data.kind}
                        onChange={(e) =>
                            form.setData(
                                'kind',
                                e.target.value as Contract['kind'],
                            )
                        }
                    >
                        {KINDS.map((kind) => (
                            <option key={kind} value={kind}>
                                {t(`erp.contracts.kinds.${kind}`)}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    id="co-title"
                    label={t('erp.contracts.jobTitle')}
                    error={errors.job_title}
                >
                    <Input
                        id="co-title"
                        dir="auto"
                        maxLength={160}
                        value={form.data.job_title}
                        onChange={(e) =>
                            form.setData('job_title', e.target.value)
                        }
                    />
                </Field>
                <Field
                    id="co-starts"
                    label={t('erp.contracts.startsOn')}
                    error={errors.starts_on}
                >
                    <Input
                        id="co-starts"
                        type="date"
                        required
                        disabled={fixed}
                        value={form.data.starts_on}
                        onChange={(e) =>
                            form.setData('starts_on', e.target.value)
                        }
                    />
                </Field>
                <Field
                    id="co-ends"
                    label={t('erp.contracts.endsOn')}
                    error={errors.ends_on}
                    hint={
                        form.data.kind === 'open'
                            ? t('erp.contracts.endsOnHint')
                            : undefined
                    }
                >
                    <Input
                        id="co-ends"
                        type="date"
                        required={form.data.kind === 'fixed'}
                        min={form.data.starts_on}
                        value={form.data.ends_on}
                        onChange={(e) =>
                            form.setData('ends_on', e.target.value)
                        }
                    />
                </Field>
                <Field
                    id="co-trial"
                    label={t('erp.contracts.probation')}
                    error={errors.probation_ends_on}
                    hint={t('erp.contracts.probationHint')}
                >
                    <Input
                        id="co-trial"
                        type="date"
                        min={form.data.starts_on}
                        value={form.data.probation_ends_on}
                        onChange={(e) =>
                            form.setData('probation_ends_on', e.target.value)
                        }
                    />
                </Field>
            </div>

            <fieldset className="grid gap-3" disabled={fixed}>
                <legend className="mb-2 text-sm font-semibold">
                    {t('erp.contracts.monthlyPay', { currency })}
                </legend>
                <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
                    {PARTS.map((part) => (
                        <Field
                            key={part}
                            id={`co-${part}`}
                            label={t(`erp.payroll.lines.${part}`)}
                            error={errors[part]}
                        >
                            <Input
                                id={`co-${part}`}
                                inputMode="decimal"
                                dir="ltr"
                                required={part === 'basic'}
                                value={form.data[part]}
                                onChange={(e) =>
                                    form.setData(part, e.target.value)
                                }
                            />
                        </Field>
                    ))}
                </div>
                <p
                    className="rounded-lg bg-muted px-3 py-2 text-sm"
                    role="status"
                >
                    {t('erp.contracts.gross')}:{' '}
                    <Money
                        amount={total}
                        currency={currency}
                        className="font-semibold"
                    />
                </p>
            </fieldset>

            {country ? (
                <fieldset
                    className="grid gap-4 sm:grid-cols-2"
                    disabled={fixed}
                >
                    <Field
                        id="co-insurance"
                        label={t('erp.contracts.insurance')}
                        error={errors.insurance}
                    >
                        <NativeSelect
                            id="co-insurance"
                            value={form.data.insurance}
                            onChange={(e) =>
                                form.setData(
                                    'insurance',
                                    e.target.value as PayrollInsurance | '',
                                )
                            }
                        >
                            <option value="">
                                {t('erp.contracts.notInsured')}
                            </option>
                            {insurances.map((one) => (
                                <option key={one} value={one}>
                                    {t(`erp.schemes.${one}`)}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    {form.data.insurance && (
                        <Field
                            id="co-wage"
                            label={t('erp.contracts.insuranceWage')}
                            error={errors.insurance_wage}
                            hint={t(
                                country === 'SA'
                                    ? 'erp.contracts.insuranceWageSA'
                                    : 'erp.contracts.insuranceWageEG',
                            )}
                        >
                            <Input
                                id="co-wage"
                                inputMode="decimal"
                                dir="ltr"
                                value={form.data.insurance_wage}
                                onChange={(e) =>
                                    form.setData(
                                        'insurance_wage',
                                        e.target.value,
                                    )
                                }
                            />
                        </Field>
                    )}
                    {country === 'EG' && (
                        <Label className="flex items-center gap-2 sm:col-span-2">
                            <Checkbox
                                checked={form.data.taxed}
                                onCheckedChange={(on) =>
                                    form.setData('taxed', on === true)
                                }
                            />
                            {t('erp.contracts.taxedLabel')}
                        </Label>
                    )}
                </fieldset>
            ) : (
                <p className="rounded-lg bg-muted px-3 py-2 text-sm">
                    {t('erp.payroll.noCountry')}{' '}
                    <Link
                        href={payrollSettings()}
                        className="text-primary underline"
                    >
                        {t('erp.payroll.openSettings')}
                    </Link>
                </p>
            )}

            <Field
                id="co-note"
                label={t('erp.contracts.note')}
                error={errors.note}
                hint={t('erp.contracts.noteHint')}
            >
                <Textarea
                    id="co-note"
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

/** The person leaves: up to which day they're paid, and why. */
function EndDialog({
    contract,
    today,
    onClose,
}: {
    contract: Contract;
    today: string;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({ ends_on: contract.ends_on ?? today, reason: '' });

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t('erp.contracts.end')}
            description={t('erp.contracts.endHelp')}
            submitLabel={t('erp.contracts.end')}
            destructive
            processing={form.processing}
            onSubmit={() =>
                form.post(end.url({ contract: contract.id }), {
                    ...KEEP,
                    onSuccess: onClose,
                })
            }
        >
            <Field
                id="en-day"
                label={t('erp.contracts.lastDay')}
                error={form.errors.ends_on}
            >
                <Input
                    id="en-day"
                    type="date"
                    required
                    min={contract.starts_on}
                    value={form.data.ends_on}
                    onChange={(e) => form.setData('ends_on', e.target.value)}
                />
            </Field>
            <Field
                id="en-reason"
                label={t('erp.contracts.endReason')}
                error={form.errors.reason}
            >
                <Textarea
                    id="en-reason"
                    rows={2}
                    maxLength={500}
                    dir="auto"
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                />
            </Field>
        </FormDialog>
    );
}

/** The ID and bank account the salary file needs. */
function DetailsDialog({
    person,
    file,
    onClose,
}: {
    person: number;
    file: EmployeeFile;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({
        id_number: file.id_number ?? '',
        id_expires_on: file.id_expires_on ?? '',
        bank_name: file.bank_name ?? '',
        iban: file.iban ?? '',
    });
    const fields = [
        ['id_number', t('erp.contracts.idNumber'), 30],
        ['id_expires_on', t('erp.contracts.idExpires'), undefined],
        ['bank_name', t('erp.contracts.bank'), 120],
        ['iban', t('erp.contracts.iban'), 50],
    ] as const;

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t('erp.contracts.details')}
            description={t('erp.contracts.detailsPrivacy')}
            processing={form.processing}
            onSubmit={() =>
                form.put(savePerson.url({ user: person }), {
                    ...KEEP,
                    onSuccess: onClose,
                })
            }
        >
            {fields.map(([name, label, max]) => (
                <Field
                    key={name}
                    id={`ef-${name}`}
                    label={label}
                    error={form.errors[name]}
                >
                    <Input
                        id={`ef-${name}`}
                        type={name === 'id_expires_on' ? 'date' : 'text'}
                        dir={name === 'bank_name' ? 'auto' : 'ltr'}
                        maxLength={max}
                        autoComplete="off"
                        value={form.data[name]}
                        onChange={(e) => form.setData(name, e.target.value)}
                    />
                </Field>
            ))}
        </FormDialog>
    );
}

ContractPerson.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpContracts', href: contractsIndex() },
    ],
};
