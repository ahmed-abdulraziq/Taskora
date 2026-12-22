import { router, useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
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
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { destroy, store, update } from '@/routes/projects/milestones';
import type { Milestone } from '@/types';

export type MilestoneProject = { id: number; key: string; name: string };

/**
 * Adding or changing a milestone (T-304): its project, name, date and
 * notes. Changing one can also delete it; its tasks stay.
 */
export function MilestoneDialog({
    open,
    onOpenChange,
    projects,
    milestone,
    projectId,
    date,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** The projects it can go in: those whose tasks the person edits. */
    projects: MilestoneProject[];
    milestone?: Milestone | null;
    projectId?: number | null;
    date?: string;
}) {
    const { t } = useTranslation();
    const editing = !!milestone;

    const initial = () => ({
        project_id: String(
            milestone?.project_id ?? projectId ?? projects[0]?.id ?? '',
        ),
        name: milestone?.name ?? '',
        due_on: milestone?.due_on ?? date ?? '',
        description: milestone?.description ?? '',
    });

    const form = useForm(initial());

    useEffect(() => {
        if (open) {
            form.setData(initial());
            form.clearErrors();
        }
        // Only when the dialog opens.
    }, [open]);

    const project = projects.find((p) => String(p.id) === form.data.project_id);

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (!project) {
            return;
        }

        form.transform((data) => ({
            name: data.name,
            due_on: data.due_on,
            description: data.description || null,
        }));

        const options = {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        };

        if (milestone) {
            form.patch(
                update.url({ project: project.key, milestone: milestone.id }),
                options,
            );
        } else {
            form.post(store.url({ project: project.key }), options);
        }
    };

    const remove = () => {
        if (
            !milestone ||
            !project ||
            !window.confirm(
                t('milestones.confirmDelete', { name: milestone.name }),
            )
        ) {
            return;
        }

        router.delete(
            destroy.url({ project: project.key, milestone: milestone.id }),
            { preserveScroll: true, onSuccess: () => onOpenChange(false) },
        );
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {editing ? t('milestones.edit') : t('milestones.new')}
                    </DialogTitle>
                    <DialogDescription>
                        {t('milestones.description')}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4">
                    {!editing && projects.length > 1 && (
                        <div className="grid gap-1">
                            <Label htmlFor="milestone-project">
                                {t('milestones.project')}
                            </Label>
                            <NativeSelect
                                id="milestone-project"
                                value={form.data.project_id}
                                onChange={(e) =>
                                    form.setData('project_id', e.target.value)
                                }
                            >
                                {projects.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    )}
                    <div className="grid gap-1">
                        <Label htmlFor="milestone-name">
                            {t('milestones.name')}
                        </Label>
                        <Input
                            id="milestone-name"
                            required
                            autoFocus
                            maxLength={120}
                            dir="auto"
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    <div className="grid gap-1">
                        <Label htmlFor="milestone-date">
                            {t('milestones.dueOn')}
                        </Label>
                        <Input
                            id="milestone-date"
                            type="date"
                            required
                            value={form.data.due_on}
                            onChange={(e) =>
                                form.setData('due_on', e.target.value)
                            }
                        />
                        <InputError message={form.errors.due_on} />
                    </div>
                    <div className="grid gap-1">
                        <Label htmlFor="milestone-notes">
                            {t('milestones.notes')}
                        </Label>
                        <Textarea
                            id="milestone-notes"
                            rows={3}
                            maxLength={2000}
                            dir="auto"
                            value={form.data.description}
                            onChange={(e) =>
                                form.setData('description', e.target.value)
                            }
                        />
                        <InputError message={form.errors.description} />
                    </div>
                    <DialogFooter className="gap-2">
                        {editing && (
                            <Button
                                type="button"
                                variant="ghost"
                                className="me-auto text-destructive"
                                onClick={remove}
                            >
                                <Trash2 className="size-4" />
                                {t('milestones.delete')}
                            </Button>
                        )}
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <Spinner />}
                            {editing
                                ? t('milestones.save')
                                : t('milestones.create')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
