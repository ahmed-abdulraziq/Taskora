import { useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Field } from '@/components/erp/bits';
import { FormDialog, KEEP } from '@/components/erp/dialogs';
import { NativeSelect } from '@/components/native-select';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { LEAD_SOURCES } from '@/lib/leads';
import { trimNumber } from '@/lib/erp';
import { move, store, update } from '@/routes/erp/leads';
import type { Lead } from '@/types';

export type LeadPerson = { id: number; name: string };

const CONTACT = [
    ['contact_name', 'text', 'auto', 120],
    ['phone', 'tel', 'ltr', 40],
    ['email', 'email', 'ltr', 255],
] as const;

/** Adds a possible client, or changes one. */
export function LeadDialog({
    lead,
    people,
    currency,
    onClose,
}: {
    lead: Lead | null;
    people: LeadPerson[];
    currency: string;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const { auth } = usePage().props;
    const form = useForm({
        name: lead?.name ?? '',
        contact_name: lead?.contact_name ?? '',
        phone: lead?.phone ?? '',
        email: lead?.email ?? '',
        source: lead?.source ?? '',
        value: lead?.value ? trimNumber(lead.value) : '',
        owner_id: String(lead ? (lead.owner?.id ?? '') : (auth.user?.id ?? '')),
        next_step: lead?.next_step ?? '',
        next_on: lead?.next_on ?? '',
        note: lead?.note ?? '',
    });
    const { data, setData, errors } = form;

    const submit = () => {
        const done = { ...KEEP, onSuccess: onClose };

        if (lead) {
            form.patch(update.url({ lead: lead.id }), done);
        } else {
            form.post(store.url(), done);
        }
    };

    return (
        <FormDialog
            open
            wide
            onClose={onClose}
            title={t(lead ? 'erp.leads.edit' : 'erp.leads.add')}
            description={t('erp.leads.formHelp')}
            processing={form.processing}
            onSubmit={submit}
        >
            <Field
                id="lead-name"
                label={t('erp.leads.name')}
                error={errors.name}
            >
                <Input
                    id="lead-name"
                    dir="auto"
                    required
                    autoFocus
                    maxLength={120}
                    value={data.name}
                    onChange={(e) => setData('name', e.target.value)}
                />
            </Field>
            <div className="grid gap-4 sm:grid-cols-3">
                {CONTACT.map(([name, type, dir, max]) => (
                    <Field
                        key={name}
                        id={`lead-${name}`}
                        label={t(`erp.leads.${name}`)}
                        error={errors[name]}
                    >
                        <Input
                            id={`lead-${name}`}
                            type={type}
                            dir={dir}
                            maxLength={max}
                            value={data[name]}
                            onChange={(e) => setData(name, e.target.value)}
                        />
                    </Field>
                ))}
                <Field
                    id="lead-source"
                    label={t('erp.leads.source')}
                    error={errors.source}
                >
                    <NativeSelect
                        id="lead-source"
                        value={data.source}
                        onChange={(e) =>
                            setData(
                                'source',
                                e.target.value as typeof data.source,
                            )
                        }
                    >
                        <option value="">{t('common.none')}</option>
                        {LEAD_SOURCES.map((source) => (
                            <option key={source} value={source}>
                                {t(`erp.leads.sources.${source}`)}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    id="lead-value"
                    label={t('erp.leads.value', { currency })}
                    error={errors.value}
                >
                    <Input
                        id="lead-value"
                        type="number"
                        min={0}
                        step="0.01"
                        dir="ltr"
                        value={data.value}
                        onChange={(e) => setData('value', e.target.value)}
                    />
                </Field>
                <Field
                    id="lead-owner"
                    label={t('erp.leads.owner')}
                    error={errors.owner_id}
                >
                    <NativeSelect
                        id="lead-owner"
                        value={data.owner_id}
                        onChange={(e) => setData('owner_id', e.target.value)}
                    >
                        <option value="">{t('common.none')}</option>
                        {people.map((person) => (
                            <option key={person.id} value={person.id}>
                                {person.name}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    id="lead-next"
                    label={t('erp.leads.nextStep')}
                    error={errors.next_step}
                    className="sm:col-span-2"
                >
                    <Input
                        id="lead-next"
                        dir="auto"
                        maxLength={200}
                        placeholder={t('erp.leads.nextStepExample')}
                        value={data.next_step}
                        onChange={(e) => setData('next_step', e.target.value)}
                    />
                </Field>
                <Field
                    id="lead-next-on"
                    label={t('erp.leads.nextOn')}
                    error={errors.next_on}
                >
                    <Input
                        id="lead-next-on"
                        type="date"
                        value={data.next_on}
                        onChange={(e) => setData('next_on', e.target.value)}
                    />
                </Field>
            </div>
            <Field
                id="lead-note"
                label={t('erp.leads.note')}
                error={errors.note}
            >
                <Textarea
                    id="lead-note"
                    rows={3}
                    dir="auto"
                    maxLength={1900}
                    value={data.note}
                    onChange={(e) => setData('note', e.target.value)}
                />
            </Field>
        </FormDialog>
    );
}

/** Why it didn't work out, before closing it. */
export function LostDialog({
    lead,
    onClose,
}: {
    lead: Lead;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({ stage: 'lost', reason: '' });

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t('erp.leads.lostTitle', { name: lead.name })}
            description={t('erp.leads.lostHelp')}
            submitLabel={t('erp.leads.lostSubmit')}
            processing={form.processing}
            onSubmit={() =>
                form.post(move.url({ lead: lead.id }), {
                    ...KEEP,
                    onSuccess: onClose,
                })
            }
        >
            <Field
                id="lost-reason"
                label={t('erp.leads.lostReason')}
                error={form.errors.reason}
            >
                <Textarea
                    id="lost-reason"
                    rows={3}
                    dir="auto"
                    required
                    autoFocus
                    maxLength={500}
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                />
            </Field>
        </FormDialog>
    );
}
