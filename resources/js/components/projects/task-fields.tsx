import { router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Field, useErpFormat } from '@/components/erp/bits';
import { confirmDelete, FormDialog, KEEP } from '@/components/erp/dialogs';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { destroy, reorder, store, update } from '@/routes/projects/task-fields';
import type { Task, TaskField, TaskFieldKind, TaskFieldValue } from '@/types';

const KINDS: TaskFieldKind[] = ['text', 'number', 'date', 'choice', 'check'];
const MAX = 20;

/** A project's own task fields, in its settings. */
export function TaskFieldsEditor({
    projectKey,
    fields,
}: {
    projectKey: string;
    fields: TaskField[];
}) {
    const { t } = useTranslation();
    const [editing, setEditing] = useState<TaskField | 'new' | null>(null);

    const move = (index: number, by: number) => {
        const ids = fields.map((field) => field.id);
        const [moved] = ids.splice(index, 1);
        ids.splice(index + by, 0, moved);
        router.post(reorder.url({ project: projectKey }), { ids }, KEEP);
    };

    return (
        <>
            {fields.length > 0 && (
                <ul className="grid gap-2">
                    {fields.map((field, index) => (
                        <li
                            key={field.id}
                            className="flex items-center gap-1 rounded-lg border px-3 py-1.5 text-sm"
                        >
                            <span className="me-auto min-w-0">
                                <span className="font-medium" dir="auto">
                                    {field.name}
                                </span>
                                <span className="block text-xs text-muted-foreground">
                                    {t(
                                        `projects.taskFields.kinds.${field.kind}`,
                                    )}
                                    {field.on_list &&
                                        ` · ${t('projects.taskFields.shownOnList')}`}
                                </span>
                            </span>
                            <IconButton
                                label={t('projects.moveUp')}
                                disabled={index === 0}
                                onClick={() => move(index, -1)}
                            >
                                <ArrowUp className="size-4" />
                            </IconButton>
                            <IconButton
                                label={t('projects.moveDown')}
                                disabled={index === fields.length - 1}
                                onClick={() => move(index, 1)}
                            >
                                <ArrowDown className="size-4" />
                            </IconButton>
                            <IconButton
                                label={t('projects.taskFields.edit')}
                                onClick={() => setEditing(field)}
                            >
                                <Pencil className="size-4" />
                            </IconButton>
                            <IconButton
                                label={t('projects.taskFields.delete')}
                                onClick={() =>
                                    confirmDelete(
                                        t('projects.taskFields.confirmDelete', {
                                            name: field.name,
                                        }),
                                        destroy.url({
                                            project: projectKey,
                                            taskField: field.id,
                                        }),
                                    )
                                }
                            >
                                <Trash2 className="size-4 text-destructive" />
                            </IconButton>
                        </li>
                    ))}
                </ul>
            )}
            {fields.length < MAX && (
                <div>
                    <Button variant="outline" onClick={() => setEditing('new')}>
                        <Plus />
                        {t('projects.taskFields.add')}
                    </Button>
                </div>
            )}
            {editing && (
                <TaskFieldDialog
                    projectKey={projectKey}
                    field={editing === 'new' ? null : editing}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}

function IconButton({
    label,
    disabled,
    onClick,
    children,
}: {
    label: string;
    disabled?: boolean;
    onClick: () => void;
    children: ReactNode;
}) {
    return (
        <Button
            variant="ghost"
            size="icon"
            className="size-8"
            aria-label={label}
            disabled={disabled}
            onClick={onClick}
        >
            {children}
        </Button>
    );
}

function TaskFieldDialog({
    projectKey,
    field,
    onClose,
}: {
    projectKey: string;
    field: TaskField | null;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({
        name: field?.name ?? '',
        kind: field?.kind ?? ('text' as TaskFieldKind),
        options: (field?.options ?? []).join('\n'),
        on_list: field?.on_list ?? false,
    });
    const { data, setData, errors } = form;

    const submit = () => {
        form.transform((values) => ({
            ...values,
            options: values.kind === 'choice' ? values.options.split('\n') : [],
        }));
        const done = { ...KEEP, onSuccess: onClose };

        if (field) {
            form.put(
                update.url({ project: projectKey, taskField: field.id }),
                done,
            );
        } else {
            form.post(store.url({ project: projectKey }), done);
        }
    };

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t(
                field ? 'projects.taskFields.edit' : 'projects.taskFields.add',
            )}
            processing={form.processing}
            onSubmit={submit}
        >
            <Field
                id="tf-name"
                label={t('projects.taskFields.name')}
                error={errors.name}
            >
                <Input
                    id="tf-name"
                    required
                    maxLength={60}
                    value={data.name}
                    onChange={(e) => setData('name', e.target.value)}
                />
            </Field>
            <Field
                id="tf-kind"
                label={t('projects.taskFields.kind')}
                error={errors.kind}
            >
                <NativeSelect
                    id="tf-kind"
                    value={data.kind}
                    disabled={field !== null}
                    onChange={(e) =>
                        setData('kind', e.target.value as TaskFieldKind)
                    }
                >
                    {KINDS.map((kind) => (
                        <option key={kind} value={kind}>
                            {t(`projects.taskFields.kinds.${kind}`)}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
            {data.kind === 'choice' && (
                <Field
                    id="tf-options"
                    label={t('forms.fields.options')}
                    error={errors.options}
                >
                    <Textarea
                        id="tf-options"
                        required
                        rows={4}
                        value={data.options}
                        onChange={(e) => setData('options', e.target.value)}
                    />
                </Field>
            )}
            <label className="flex items-center gap-2 text-sm">
                <Checkbox
                    checked={data.on_list}
                    onCheckedChange={(v) => setData('on_list', v === true)}
                />
                {t('projects.taskFields.onList')}
            </label>
        </FormDialog>
    );
}

/** What a field holds for a task, as a person reads it. */
export function useFieldText() {
    const { t } = useTranslation();
    const { date } = useErpFormat();

    return (field: TaskField, value: TaskFieldValue | undefined) => {
        if (value === undefined || value === '') {
            return '';
        }

        return field.kind === 'check'
            ? t('projects.taskFields.yes')
            : field.kind === 'date'
              ? date(String(value))
              : String(value);
    };
}

/** The fields kept on the list, next to a task's title. */
export function TaskFieldChips({
    task,
    fields,
}: {
    task: Task;
    fields: TaskField[];
}) {
    const text = useFieldText();

    return fields
        .filter((field) => field.on_list && task.fields[field.id] !== undefined)
        .map((field) => (
            <span
                key={field.id}
                className="max-w-40 truncate rounded border px-1.5 py-0.5 text-[11px] text-muted-foreground"
                title={`${field.name}: ${text(field, task.fields[field.id])}`}
            >
                {field.kind === 'check' ? (
                    <bdi>{field.name}</bdi>
                ) : (
                    <>
                        <bdi>{field.name}</bdi>
                        {': '}
                        <bdi>{text(field, task.fields[field.id])}</bdi>
                    </>
                )}
            </span>
        ));
}
