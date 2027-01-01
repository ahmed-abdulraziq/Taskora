import { useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Field } from '@/components/erp/bits';
import { FormDialog, KEEP } from '@/components/erp/dialogs';
import {
    fromDrafts,
    QuestionsEditor,
    toDrafts,
} from '@/components/forms/questions';
import { NativeSelect } from '@/components/native-select';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { store, update } from '@/routes/hiring';
import type { JobKind, JobOpening, JobOptions, JobPlace } from '@/types';

const KINDS: JobKind[] = ['full_time', 'part_time', 'contract', 'internship'];
const PLACES: JobPlace[] = ['office', 'hybrid', 'remote'];

/** Adds a job to the company's public page, or changes one. */
export function JobDialog({
    job,
    options,
    onClose,
}: {
    job: JobOpening | null;
    options: JobOptions;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const { auth } = usePage().props;
    const form = useForm({
        title: job?.title ?? '',
        description: job?.description ?? '',
        kind: job?.kind ?? 'full_time',
        place: job?.place ?? 'office',
        city: job?.city ?? '',
        pay: job?.pay ?? '',
        department_id: String(job?.department?.id ?? ''),
        owner_id: String(job ? (job.owner?.id ?? '') : auth.user?.id),
        closes_on: job?.closes_on ?? '',
        open: job?.open ?? true,
        questions: toDrafts(job?.questions ?? []),
    });
    const { data, setData } = form;
    const errors = form.errors as Partial<Record<string, string>>;

    const submit = () => {
        form.transform((values) => ({
            ...values,
            department_id: values.department_id
                ? Number(values.department_id)
                : null,
            owner_id: Number(values.owner_id),
            closes_on: values.closes_on || null,
            questions: fromDrafts(values.questions),
        }));
        const done = { ...KEEP, onSuccess: onClose };

        if (job) {
            form.put(update.url({ jobOpening: job.id }), done);
        } else {
            form.post(store.url(), done);
        }
    };

    return (
        <FormDialog
            open
            wide
            onClose={onClose}
            title={t(job ? 'hiring.edit' : 'hiring.new')}
            processing={form.processing}
            onSubmit={submit}
        >
            <Field
                id="job-title"
                label={t('hiring.fields.title')}
                error={errors.title}
            >
                <Input
                    id="job-title"
                    required
                    maxLength={100}
                    value={data.title}
                    onChange={(e) => setData('title', e.target.value)}
                />
            </Field>
            <Field
                id="job-description"
                label={t('hiring.fields.description')}
                error={errors.description}
                hint={t('hiring.fields.descriptionHint')}
            >
                <Textarea
                    id="job-description"
                    required
                    rows={7}
                    maxLength={10000}
                    value={data.description}
                    onChange={(e) => setData('description', e.target.value)}
                />
            </Field>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field
                    id="job-kind"
                    label={t('hiring.fields.kind')}
                    error={errors.kind}
                >
                    <NativeSelect
                        id="job-kind"
                        value={data.kind}
                        onChange={(e) =>
                            setData('kind', e.target.value as JobKind)
                        }
                    >
                        {KINDS.map((kind) => (
                            <option key={kind} value={kind}>
                                {t(`hiring.kinds.${kind}`)}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    id="job-place"
                    label={t('hiring.fields.place')}
                    error={errors.place}
                >
                    <NativeSelect
                        id="job-place"
                        value={data.place}
                        onChange={(e) =>
                            setData('place', e.target.value as JobPlace)
                        }
                    >
                        {PLACES.map((place) => (
                            <option key={place} value={place}>
                                {t(`hiring.places.${place}`)}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    id="job-city"
                    label={t('hiring.fields.city')}
                    error={errors.city}
                >
                    <Input
                        id="job-city"
                        maxLength={100}
                        value={data.city}
                        onChange={(e) => setData('city', e.target.value)}
                    />
                </Field>
                <Field
                    id="job-pay"
                    label={t('hiring.fields.pay')}
                    error={errors.pay}
                    hint={t('hiring.fields.payHint')}
                >
                    <Input
                        id="job-pay"
                        maxLength={100}
                        value={data.pay}
                        onChange={(e) => setData('pay', e.target.value)}
                    />
                </Field>
                <Field
                    id="job-department"
                    label={t('hiring.fields.department')}
                    error={errors.department_id}
                >
                    <NativeSelect
                        id="job-department"
                        value={data.department_id}
                        onChange={(e) =>
                            setData('department_id', e.target.value)
                        }
                    >
                        <option value="">
                            {t('hiring.fields.noDepartment')}
                        </option>
                        {options.departments.map((department) => (
                            <option key={department.id} value={department.id}>
                                {department.name}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    id="job-closes"
                    label={t('hiring.fields.closesOn')}
                    error={errors.closes_on}
                >
                    <Input
                        id="job-closes"
                        type="date"
                        value={data.closes_on}
                        onChange={(e) => setData('closes_on', e.target.value)}
                    />
                </Field>
                <Field
                    id="job-owner"
                    label={t('hiring.fields.owner')}
                    error={errors.owner_id}
                    hint={t('hiring.fields.ownerHint')}
                >
                    <NativeSelect
                        id="job-owner"
                        required
                        value={data.owner_id}
                        onChange={(e) => setData('owner_id', e.target.value)}
                    >
                        <option value="">{t('forms.public.choose')}</option>
                        {options.people.map((person) => (
                            <option key={person.id} value={person.id}>
                                {person.name}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            </div>
            <QuestionsEditor
                questions={data.questions}
                errors={errors}
                onChange={(questions) => setData('questions', questions)}
            />
            <label className="flex items-center gap-2 text-sm">
                <Checkbox
                    checked={data.open}
                    onCheckedChange={(v) => setData('open', v === true)}
                />
                {t('hiring.fields.open')}
            </label>
        </FormDialog>
    );
}
