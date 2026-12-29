import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/tasks';
import type { Project, TaskStatus } from '@/types';
import { TASK_PRIORITIES, TASK_TYPES } from '@/lib/task-options';

/**
 * Quick task creation: project, title, type, priority and due date. The
 * rest is filled in from the drawer.
 */
export function NewTaskDialog({
    open,
    onOpenChange,
    projects,
    statuses,
    statusId,
    dueOn,
    projectKey,
    sprintId,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    projects: Pick<Project, 'id' | 'key' | 'name'>[];
    statuses?: TaskStatus[];
    statusId?: number;
    /** A due date to start with, as when adding from the Calendar. */
    dueOn?: string;
    /** The project to start with, when there are several. */
    projectKey?: string;
    /** The sprint it goes in, as when adding from a sprint's Board. */
    sprintId?: number | null;
}) {
    const { t } = useTranslation();
    const form = useForm({
        project: projects[0]?.key ?? '',
        title: '',
        type: 'feature',
        priority: 'medium',
        due_on: '',
        status_id: statusId ? String(statusId) : '',
    });

    useEffect(() => {
        if (open) {
            form.setData((data) => ({
                ...data,
                project:
                    projectKey ?? (data.project || (projects[0]?.key ?? '')),
                status_id: statusId ? String(statusId) : data.status_id,
                due_on: dueOn ?? data.due_on,
            }));
        }
        // Only when the dialog opens.
    }, [open, statusId, dueOn, projectKey]);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            title: data.title,
            type: data.type,
            priority: data.priority,
            due_on: data.due_on || null,
            ...(data.status_id ? { status_id: Number(data.status_id) } : {}),
            ...(sprintId ? { sprint_id: sprintId } : {}),
        }));
        form.post(store.url({ project: form.data.project }), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('title', 'due_on');
                onOpenChange(false);
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{t('tasks.new')}</DialogTitle>
                    <DialogDescription>
                        {t('tasks.newDescription')}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4">
                    {projects.length > 1 && (
                        <div className="grid gap-1">
                            <Label htmlFor="new-task-project">
                                {t('tasks.fields.project')}
                            </Label>
                            <NativeSelect
                                id="new-task-project"
                                value={form.data.project}
                                onChange={(e) =>
                                    form.setData('project', e.target.value)
                                }
                            >
                                {projects.map((p) => (
                                    <option key={p.key} value={p.key}>
                                        {p.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    )}
                    <div className="grid gap-1">
                        <Label htmlFor="new-task-title">
                            {t('tasks.fields.title')}
                        </Label>
                        <Input
                            id="new-task-title"
                            required
                            autoFocus
                            maxLength={255}
                            dir="auto"
                            value={form.data.title}
                            onChange={(e) =>
                                form.setData('title', e.target.value)
                            }
                        />
                        <InputError message={form.errors.title} />
                    </div>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <div className="grid gap-1">
                            <Label htmlFor="new-task-type">
                                {t('tasks.fields.type')}
                            </Label>
                            <NativeSelect
                                id="new-task-type"
                                value={form.data.type}
                                onChange={(e) =>
                                    form.setData('type', e.target.value)
                                }
                            >
                                {TASK_TYPES.map((type) => (
                                    <option key={type} value={type}>
                                        {t(`tasks.types.${type}`)}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        <div className="grid gap-1">
                            <Label htmlFor="new-task-priority">
                                {t('tasks.fields.priority')}
                            </Label>
                            <NativeSelect
                                id="new-task-priority"
                                value={form.data.priority}
                                onChange={(e) =>
                                    form.setData('priority', e.target.value)
                                }
                            >
                                {TASK_PRIORITIES.map((p) => (
                                    <option key={p} value={p}>
                                        {t(`tasks.priorities.${p}`)}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        <div className="grid gap-1">
                            <Label htmlFor="new-task-due">
                                {t('tasks.fields.dueOn')}
                            </Label>
                            <Input
                                id="new-task-due"
                                type="date"
                                value={form.data.due_on}
                                onChange={(e) =>
                                    form.setData('due_on', e.target.value)
                                }
                            />
                        </div>
                    </div>
                    {statuses && statuses.length > 0 && (
                        <div className="grid gap-1">
                            <Label htmlFor="new-task-status">
                                {t('tasks.fields.status')}
                            </Label>
                            <NativeSelect
                                id="new-task-status"
                                value={form.data.status_id}
                                onChange={(e) =>
                                    form.setData('status_id', e.target.value)
                                }
                            >
                                {statuses.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    )}
                    <InputError
                        message={
                            form.errors.status_id ??
                            (form.errors as Record<string, string>).project
                        }
                    />
                    <Button type="submit" disabled={form.processing}>
                        {form.processing && <Spinner />}
                        {t('tasks.create')}
                    </Button>
                </form>
            </DialogContent>
        </Dialog>
    );
}
