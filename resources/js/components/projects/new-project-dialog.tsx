import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import {
    emptyProject,
    ProjectFields,
    toPayload,
} from '@/components/projects/project-fields';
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
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/projects';
import type { ProjectTemplate } from '@/types';

export function NewProjectDialog({
    open,
    onOpenChange,
    teams,
    templates,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    teams: { id: number; name: string }[];
    templates: ProjectTemplate[];
}) {
    const { t } = useTranslation();
    const [keyTouched, setKeyTouched] = useState(false);
    const form = useForm({ ...emptyProject(), template_id: '' });

    // It brings its look, which can still be changed.
    const pickTemplate = (id: string) => {
        const template = templates.find((one) => String(one.id) === id);
        form.setData((data) => ({
            ...data,
            template_id: id,
            ...(template ? { icon: template.icon, color: template.color } : {}),
        }));
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...toPayload(data),
            template_id: data.template_id || null,
        }));
        form.post(store.url(), {
            onSuccess: () => {
                form.reset();
                setKeyTouched(false);
                onOpenChange(false);
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>{t('projects.new')}</DialogTitle>
                    <DialogDescription>
                        {t('projects.newDescription')}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-6">
                    {templates.length > 0 && (
                        <div className="grid gap-1">
                            <Label htmlFor="new-project-template">
                                {t('projects.templates.pick')}
                            </Label>
                            <NativeSelect
                                id="new-project-template"
                                value={form.data.template_id}
                                onChange={(e) => pickTemplate(e.target.value)}
                            >
                                <option value="">
                                    {t('projects.templates.none')}
                                </option>
                                {templates.map((template) => (
                                    <option
                                        key={template.id}
                                        value={template.id}
                                    >
                                        {t('projects.templates.option', {
                                            name: template.name,
                                            n: template.tasks_count,
                                        })}
                                    </option>
                                ))}
                            </NativeSelect>
                            {form.data.template_id !== '' && (
                                <p className="text-xs text-muted-foreground">
                                    {t('projects.templates.pickHelp')}
                                </p>
                            )}
                            <InputError message={form.errors.template_id} />
                        </div>
                    )}
                    <ProjectFields
                        idPrefix="new-project"
                        data={form.data}
                        setData={form.setData}
                        errors={form.errors}
                        teams={teams}
                        keyTouched={keyTouched}
                        onKeyTouched={() => setKeyTouched(true)}
                    />
                    <Button type="submit" disabled={form.processing}>
                        {form.processing && <Spinner />}
                        {t('projects.create')}
                    </Button>
                </form>
            </DialogContent>
        </Dialog>
    );
}
