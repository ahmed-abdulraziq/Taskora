import { useForm, usePage } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Field } from '@/components/erp/bits';
import { FormDialog, KEEP } from '@/components/erp/dialogs';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { store, update } from '@/routes/forms';
import type {
    FormAsk,
    FormAskMode,
    FormOptions,
    FormQuestion,
    RequestForm,
} from '@/types';

const ASKS: FormAsk[] = ['email', 'phone', 'organization'];
const MODES: FormAskMode[] = ['required', 'optional', 'hidden'];
const TYPES: FormQuestion['type'][] = ['text', 'long', 'choice'];
const MAX_QUESTIONS = 15;

/** Choices are written one on each line. */
type Draft = Omit<FormQuestion, 'id' | 'options'> & { options: string };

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
        questions: (current?.questions ?? []).map(
            ({ id: _id, options: choices, ...question }): Draft => ({
                ...question,
                options: choices.join('\n'),
            }),
        ),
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

    const setQuestion = (index: number, next: Partial<Draft>) =>
        setData(
            'questions',
            data.questions.map((q, i) => (i === index ? { ...q, ...next } : q)),
        );

    const submit = () => {
        form.transform((values) => ({
            ...values,
            project_id:
                values.target === 'task' && values.project_id
                    ? Number(values.project_id)
                    : null,
            owner_id: Number(values.owner_id),
            questions: values.questions.map((question) => ({
                ...question,
                options:
                    question.type === 'choice'
                        ? question.options.split('\n')
                        : [],
            })),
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

            <fieldset className="grid gap-3">
                <legend className="mb-2 text-sm font-medium">
                    {t('forms.fields.questions')}
                </legend>
                {data.questions.map((question, index) => (
                    <div
                        key={index}
                        className="grid gap-3 rounded-xl border p-3"
                    >
                        <div className="flex items-start gap-2">
                            <div className="min-w-0 flex-1">
                                <Field
                                    id={`rf-q${index}`}
                                    label={t('forms.fields.question')}
                                    error={errors[`questions.${index}.label`]}
                                >
                                    <Input
                                        id={`rf-q${index}`}
                                        required
                                        maxLength={200}
                                        value={question.label}
                                        onChange={(e) =>
                                            setQuestion(index, {
                                                label: e.target.value,
                                            })
                                        }
                                    />
                                </Field>
                            </div>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="mt-5 text-destructive"
                                aria-label={t('forms.fields.removeQuestion')}
                                onClick={() =>
                                    setData(
                                        'questions',
                                        data.questions.filter(
                                            (_, i) => i !== index,
                                        ),
                                    )
                                }
                            >
                                <Trash2 />
                            </Button>
                        </div>
                        <div className="flex flex-wrap items-center gap-4">
                            <NativeSelect
                                className="w-auto"
                                aria-label={t('forms.fields.answerType')}
                                value={question.type}
                                onChange={(e) =>
                                    setQuestion(index, {
                                        type: e.target
                                            .value as FormQuestion['type'],
                                    })
                                }
                            >
                                {TYPES.map((type) => (
                                    <option key={type} value={type}>
                                        {t(`forms.types.${type}`)}
                                    </option>
                                ))}
                            </NativeSelect>
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox
                                    checked={question.required}
                                    onCheckedChange={(v) =>
                                        setQuestion(index, {
                                            required: v === true,
                                        })
                                    }
                                />
                                {t('forms.modes.required')}
                            </label>
                        </div>
                        {question.type === 'choice' && (
                            <Field
                                id={`rf-q${index}-options`}
                                label={t('forms.fields.options')}
                                error={errors[`questions.${index}.options`]}
                            >
                                <Textarea
                                    id={`rf-q${index}-options`}
                                    rows={3}
                                    value={question.options}
                                    onChange={(e) =>
                                        setQuestion(index, {
                                            options: e.target.value,
                                        })
                                    }
                                />
                            </Field>
                        )}
                    </div>
                ))}
                {data.questions.length < MAX_QUESTIONS && (
                    <div>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                setData('questions', [
                                    ...data.questions,
                                    {
                                        label: '',
                                        type: 'text',
                                        required: false,
                                        options: '',
                                    },
                                ])
                            }
                        >
                            <Plus />
                            {t('forms.fields.addQuestion')}
                        </Button>
                    </div>
                )}
            </fieldset>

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
