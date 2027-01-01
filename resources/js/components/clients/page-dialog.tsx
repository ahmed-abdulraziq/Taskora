import { router, useForm } from '@inertiajs/react';
import { Copy, ExternalLink, RefreshCw } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import { useErpFormat } from '@/components/erp/bits';
import { ACT, FormDialog, KEEP } from '@/components/erp/dialogs';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { destroy, renew, update } from '@/routes/clients/page';

export type ClientPageSettings = {
    url: string;
    show_documents: boolean;
    hidden_projects: number[];
    viewed_at: string | null;
};

/** A client's own page: its link, and what it shows. */
export function ClientPageDialog({
    client,
    canShowDocuments,
    onClose,
}: {
    client: {
        id: number;
        name: string;
        projects: { id: number; name: string; archived: boolean }[];
        page: ClientPageSettings | null;
    };
    /** The ERP is on and the person sells. */
    canShowDocuments: boolean;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const { page } = client;
    const form = useForm({
        show_documents: page?.show_documents ?? canShowDocuments,
        hidden_projects: page?.hidden_projects ?? [],
    });
    const { data, setData } = form;
    const projects = client.projects.filter((project) => !project.archived);

    const copy = async (url: string) => {
        await navigator.clipboard.writeText(url);
        toast.success(t('forms.copied'));
    };

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t('clients.page.title', { name: client.name })}
            description={t('clients.page.description')}
            submitLabel={t(page ? 'common.save' : 'clients.page.create')}
            processing={form.processing}
            onSubmit={() => form.put(update.url({ client: client.id }), KEEP)}
        >
            {page && (
                <div className="grid gap-2">
                    <div className="flex gap-2">
                        <Input
                            readOnly
                            dir="ltr"
                            className="text-xs"
                            aria-label={t('clients.page.link')}
                            value={page.url}
                            onFocus={(e) => e.target.select()}
                        />
                        <Button
                            type="button"
                            size="icon"
                            variant="outline"
                            aria-label={t('clients.page.copy')}
                            onClick={() => void copy(page.url)}
                        >
                            <Copy />
                        </Button>
                        <Button
                            type="button"
                            size="icon"
                            variant="outline"
                            asChild
                        >
                            <a
                                href={page.url}
                                target="_blank"
                                rel="noreferrer"
                                aria-label={t('clients.page.open')}
                            >
                                <ExternalLink />
                            </a>
                        </Button>
                    </div>
                    <p className="text-xs text-muted-foreground">
                        {page.viewed_at
                            ? t('clients.page.viewed', {
                                  date: date(page.viewed_at),
                              })
                            : t('clients.page.notViewed')}
                    </p>
                </div>
            )}
            <fieldset className="grid gap-2 text-sm">
                <legend className="mb-2 font-medium">
                    {t('clients.page.projects')}
                </legend>
                {projects.length === 0 && (
                    <p className="text-muted-foreground">
                        {t('clients.noProjects')}
                    </p>
                )}
                {projects.map((project) => (
                    <label key={project.id} className="flex items-center gap-2">
                        <Checkbox
                            checked={!data.hidden_projects.includes(project.id)}
                            onCheckedChange={(v) =>
                                setData(
                                    'hidden_projects',
                                    v === true
                                        ? data.hidden_projects.filter(
                                              (id) => id !== project.id,
                                          )
                                        : [...data.hidden_projects, project.id],
                                )
                            }
                        />
                        <span dir="auto">{project.name}</span>
                    </label>
                ))}
            </fieldset>
            {(canShowDocuments || page?.show_documents) && (
                <label className="flex items-start gap-2 text-sm">
                    <Checkbox
                        className="mt-0.5"
                        checked={data.show_documents}
                        onCheckedChange={(v) =>
                            setData('show_documents', v === true)
                        }
                    />
                    {t('clients.page.documents')}
                </label>
            )}
            <InputError message={form.errors.show_documents} />
            {page && (
                <div className="flex flex-wrap gap-2 border-t pt-3">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() =>
                            window.confirm(t('clients.page.confirmRenew')) &&
                            router.post(
                                renew.url({ client: client.id }),
                                {},
                                ACT,
                            )
                        }
                    >
                        <RefreshCw />
                        {t('clients.page.renew')}
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        className="text-destructive"
                        onClick={() =>
                            window.confirm(t('clients.page.confirmOff')) &&
                            router.delete(destroy.url({ client: client.id }), {
                                ...KEEP,
                                onSuccess: onClose,
                            })
                        }
                    >
                        {t('clients.page.off')}
                    </Button>
                </div>
            )}
        </FormDialog>
    );
}
