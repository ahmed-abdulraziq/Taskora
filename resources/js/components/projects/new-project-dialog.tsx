import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import {
    emptyProject,
    ProjectFields,
    toPayload,
} from '@/components/projects/project-fields';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/projects';

export function NewProjectDialog({
    open,
    onOpenChange,
    teams,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    teams: { id: number; name: string }[];
}) {
    const { t } = useTranslation();
    const [keyTouched, setKeyTouched] = useState(false);
    const form = useForm(emptyProject());

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform(toPayload);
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
