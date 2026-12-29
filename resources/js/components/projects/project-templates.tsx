import { router, useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { ProjectIcon } from '@/components/projects/bits';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { destroy } from '@/routes/project-templates';
import { store } from '@/routes/projects/template';
import type { ProjectTemplate } from '@/types';

/** Keeping a project as a template, and the company's templates. */
export function ProjectTemplates({
    project,
    templates,
}: {
    project: { key: string; name: string };
    templates: (ProjectTemplate & { can_delete: boolean })[];
}) {
    const { t } = useTranslation();
    const form = useForm({ name: project.name });
    const taken = templates.some((one) => one.name === form.data.name.trim());

    const save = (event: FormEvent) => {
        event.preventDefault();
        form.post(store.url({ project: project.key }), {
            preserveScroll: true,
        });
    };

    const remove = (template: ProjectTemplate) => {
        if (
            window.confirm(
                t('projects.templates.confirmDelete', { name: template.name }),
            )
        ) {
            router.delete(destroy.url({ projectTemplate: template.id }), {
                preserveScroll: true,
            });
        }
    };

    return (
        <div className="grid gap-4">
            <form onSubmit={save} className="grid gap-1">
                <Label htmlFor="template-name">
                    {t('projects.templates.name')}
                </Label>
                <div className="flex flex-wrap gap-2">
                    <Input
                        id="template-name"
                        required
                        maxLength={100}
                        dir="auto"
                        className="max-w-sm flex-1"
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                    />
                    <Button
                        type="submit"
                        variant="outline"
                        disabled={form.processing}
                    >
                        {form.processing && <Spinner />}
                        {t('projects.templates.save')}
                    </Button>
                </div>
                {taken && (
                    <p className="text-xs text-muted-foreground">
                        {t('projects.templates.replaces')}
                    </p>
                )}
                <InputError message={form.errors.name} />
            </form>
            {templates.length > 0 && (
                <ul className="grid gap-1">
                    {templates.map((template) => (
                        <li
                            key={template.id}
                            className="flex items-center gap-3 rounded-lg px-2 py-1.5 text-sm hover:bg-muted/60"
                        >
                            <ProjectIcon
                                icon={template.icon}
                                color={template.color}
                            />
                            <span className="min-w-0 flex-1 truncate">
                                {t('projects.templates.option', {
                                    name: template.name,
                                    n: template.tasks_count,
                                })}
                            </span>
                            {template.can_delete && (
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    aria-label={t('projects.templates.delete', {
                                        name: template.name,
                                    })}
                                    onClick={() => remove(template)}
                                >
                                    <Trash2 className="size-4 text-destructive" />
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
