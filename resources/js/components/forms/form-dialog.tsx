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
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { store, update } from '@/routes/forms';
import type { FormAsk, FormAskMode, FormOptions, RequestForm } from '@/types';

const ASKS: FormAsk[] = ['email', 'phone', 'organization'];
const MODES: FormAskMode[] = ['required', 'optional', 'hidden'];

/** Makes a public form, or changes one. */
export function RequestFormDialog({
    form: current,
    options,
    onClose,
}: {
    form: RequestForm | null;
    options: FormOptions;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const { auth } = usePage().props;
    const form = useForm({
        name: current?.name ?? '',
        intro: current?.intro ?? '',
        thanks: current?.thanks ?? '',
        target: current?.target ?? (options.leads ? 'lead' : 'task'),
        project_id: String(current?.project?.id ?? ''),
        owner_id: String(current ? (current.owner?.id ?? '') : auth.user?.id),
        open: current?.open ?? true,
        asks:
            current?.asks ??
            ({
                email: 'required',
                phone: 'optional',
                organization: 'optional',
            } as Record<FormAsk, FormAskMode>),
        questions: toDrafts(current?.questions ?? []),
    });
    const { data, setData } = form;
    const errors = form.errors as Partial<Record<string, string>>;
    const people =
        data.target === 'lead' && options.leads
            ? options.sellers
            : options.members;
    // The project it has stays on the list for whoever doesn't run it.
    const projects =
        current?.project &&
        !options.projects.some((p) => p.id === current.project?.id)
            ? [...options.projects, current.project]
            : options.projects;

    const submit = () => {
        form.transform((values) => ({
            ...values,
            project_id:
                values.target === 'task' && values.project_id
                    ? Number(values.project_id)
                    : null,
            owner_id: Number(values.owner_id),
            questions: fromDrafts(values.questions),
        }));
        const done = { ...KEEP, onSuccess: onClose };

        if (current) {
            form.put(update.url({ requestForm: current.id }), done);
        } else {
            form.post(store.url(), done);
        }
    };

    return (
        <FormDialog
            open
            wide
            onClose={onClose}
            title={t(current ? 'forms.edit' : 'forms.new')}
            processing={form.processing}
            onSubmit={submit}
            error={errors.asks}
        >
            <Field
                id="rf-name"
                label={t('forms.fields.name')}
                error={errors.name}
            >
                <Input
                    id="rf-name"
                    required
                    maxLength={120}
                    value={data.name}
                    onChange={(e) => setData('name', e.target.value)}
                />
            </Field>
            <Field
                id="rf-intro"
                label={t('forms.fields.intro')}
                error={errors.intro}
            >
                <Textarea
                    id="rf-intro"
                    rows={3}
                    maxLength={3000}
                    value={data.intro}
                    onChange={(e) => setData('intro', e.target.value)}
                />
            </Field>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field
                    id="rf-target"
                    label={t('forms.fields.target')}
                    error={errors.target}
                >
                    <NativeSelect
                        id="rf-target"
                        value={data.target}
                        onChange={(e) =>
                            setData(
                                'target',
                                e.target.value as RequestForm['target'],
                            )
                        }
                    >
                        {(options.leads || current?.target === 'lead') && (
                            <option value="lead">
                                {t('forms.targets.lead')}
                            </option>
                        )}
                        <option value="task">{t('forms.targets.task')}</option>
                    </NativeSelect>
                </Field>
                {data.target === 'task' && (
                    <Field
                        id="rf-project"
                        label={t('forms.fields.project')}
                        error={errors.project_id}
                    >
                        <NativeSelect
                            id="rf-project"
                            required
                            value={data.project_id}
                            onChange={(e) =>
                                setData('project_id', e.target.value)
                            }
                        >
                            <option value="">
                                {t('forms.fields.chooseProject')}
                            </option>
                            {projects.map((project) => (
                                <option key={project.id} value={project.id}>
                                    {project.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                )}
                <Field
                    id="rf-owner"
                    label={t('forms.fields.owner')}
                    error={errors.owner_id}
                    hint={t('forms.fields.ownerHint')}
                >
                    <NativeSelect
                        id="rf-owner"
                        required
                        value={data.owner_id}
                        onChange={(e) => setData('owner_id', e.target.value)}
                    >
                        <option value="">{t('forms.public.choose')}</option>
                        {people.map((person) => (
                            <option key={person.id} value={person.id}>
                                {person.name}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            </div>

            <fieldset className="grid gap-3">
                <legend className="mb-2 text-sm font-medium">
                    {t('forms.fields.asks')}
                </legend>
                <div className="grid gap-3 sm:grid-cols-3">
                    {ASKS.map((ask) => (
                        <div key={ask} className="grid gap-1.5">
                            <Label
                                htmlFor={`rf-${ask}`}
                                className="text-muted-foreground"
                            >
                                {t(`forms.asks.${ask}`)}
                            </Label>
                            <NativeSelect
                                id={`rf-${ask}`}
                                value={data.asks[ask]}
                                onChange={(e) =>
                                    setData('asks', {
                                        ...data.asks,
                                        [ask]: e.target.value as FormAskMode,
                                    })
                                }
                            >
                                {MODES.map((mode) => (
                                    <option key={mode} value={mode}>
                                        {t(`forms.modes.${mode}`)}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    ))}
                </div>
            </fieldset>

            <QuestionsEditor
                questions={data.questions}
                errors={errors}
                onChange={(questions) => setData('questions', questions)}
            />

            <Field
                id="rf-thanks"
                label={t('forms.fields.thanks')}
                error={errors.thanks}
                hint={t('forms.fields.thanksHint')}
            >
                <Input
                    id="rf-thanks"
                    maxLength={500}
                    value={data.thanks}
                    onChange={(e) => setData('thanks', e.target.value)}
                />
            </Field>
            <label className="flex items-center gap-2 text-sm">
                <Checkbox
                    checked={data.open}
                    onCheckedChange={(v) => setData('open', v === true)}
                />
                {t('forms.fields.open')}
            </label>
        </FormDialog>
    );
}
