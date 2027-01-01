import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Archive,
    ArchiveRestore,
    Briefcase,
    ChartColumn,
    Mail,
    PanelTop,
    Pencil,
    Plus,
    Trash2,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { ClientPageDialog } from '@/components/clients/page-dialog';
import type { ClientPageSettings } from '@/components/clients/page-dialog';
import Heading from '@/components/heading';
import { SheetImportButton } from '@/components/imports/sheet-import';
import InputError from '@/components/input-error';
import { ColorDot } from '@/components/projects/bits';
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
import { cn } from '@/lib/utils';
import {
    archive,
    destroy,
    index as clientsIndex,
    store,
    update,
} from '@/routes/clients';
import { dashboard as companyDashboard } from '@/routes/company';
import { show as showProject } from '@/routes/projects';
import { index as reports } from '@/routes/reports';
import type { ColorName } from '@/types';

type Client = {
    id: number;
    name: string;
    contact_name: string | null;
    contact_email: string | null;
    notes: string | null;
    archived: boolean;
    page: ClientPageSettings | null;
    projects: {
        id: number;
        key: string;
        name: string;
        color: ColorName;
        archived: boolean;
    }[];
};

type Props = {
    clients: Client[];
    canViewReports: boolean;
    canShowDocuments: boolean;
};

const KEEP = { preserveScroll: true } as const;

/**
 * The company's clients (T-508): who the company works for and which
 * projects are theirs. Their hours are on the Reports page.
 */
export default function Clients({
    clients,
    canViewReports,
    canShowDocuments,
}: Props) {
    const { t } = useTranslation();
    const [editing, setEditing] = useState<Client | 'new' | null>(null);
    const [pageOf, setPageOf] = useState<number | null>(null);
    const paged = clients.find((client) => client.id === pageOf);
    const current = clients.filter((client) => !client.archived);
    const archived = clients.filter((client) => client.archived);

    return (
        <>
            <Head title={t('clients.title')} />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        title={t('clients.title')}
                        description={t('clients.description')}
                    />
                    <div className="flex flex-wrap gap-2">
                        {canViewReports && (
                            <Button variant="outline" asChild>
                                <Link
                                    href={reports(undefined, {
                                        query: { tab: 'clients' },
                                    })}
                                >
                                    <ChartColumn />
                                    {t('clients.hoursReport')}
                                </Link>
                            </Button>
                        )}
                        <SheetImportButton target="clients" />
                        <Button onClick={() => setEditing('new')}>
                            <Plus />
                            {t('clients.add')}
                        </Button>
                    </div>
                </div>

                {current.length === 0 && archived.length === 0 ? (
                    <div className="flex flex-col items-center gap-2 rounded-2xl border border-dashed p-10 text-center">
                        <Briefcase className="size-8 text-muted-foreground" />
                        <p className="font-medium">{t('clients.emptyTitle')}</p>
                        <p className="max-w-md text-sm text-muted-foreground">
                            {t('clients.emptyText')}
                        </p>
                    </div>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {current.map((client) => (
                            <ClientCard
                                key={client.id}
                                client={client}
                                onEdit={() => setEditing(client)}
                                onPage={() => setPageOf(client.id)}
                            />
                        ))}
                    </div>
                )}

                {archived.length > 0 && (
                    <details className="group">
                        <summary className="cursor-pointer text-sm font-medium text-muted-foreground">
                            {t('clients.archivedCount', {
                                n: archived.length,
                            })}
                        </summary>
                        <div className="mt-3 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                            {archived.map((client) => (
                                <ClientCard
                                    key={client.id}
                                    client={client}
                                    onEdit={() => setEditing(client)}
                                />
                            ))}
                        </div>
                    </details>
                )}
            </div>

            {paged && (
                <ClientPageDialog
                    // Starts over when it's turned on or off.
                    key={paged.page ? 'on' : 'off'}
                    client={paged}
                    canShowDocuments={canShowDocuments}
                    onClose={() => setPageOf(null)}
                />
            )}
            <ClientDialog
                client={editing === 'new' ? null : editing}
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
            />
        </>
    );
}

function ClientCard({
    client,
    onEdit,
    onPage,
}: {
    client: Client;
    onEdit: () => void;
    /** Opens its page's settings; an archived client has none. */
    onPage?: () => void;
}) {
    const { t } = useTranslation();

    const toggleArchive = () =>
        router.post(
            archive.url({ client: client.id }),
            { archived: !client.archived },
            KEEP,
        );

    const remove = () => {
        if (window.confirm(t('clients.confirmDelete', { name: client.name }))) {
            router.delete(destroy.url({ client: client.id }), KEEP);
        }
    };

    return (
        <article
            id={`client-${client.id}`}
            className={cn(
                'flex flex-col gap-3 rounded-2xl border bg-card p-4',
                client.archived && 'opacity-75',
            )}
        >
            <div className="flex items-start gap-2">
                <span className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                    <Briefcase className="size-4" />
                </span>
                <div className="min-w-0 flex-1">
                    <h2 className="truncate font-semibold" dir="auto">
                        {client.name}
                    </h2>
                    {(client.contact_name || client.contact_email) && (
                        <p className="flex flex-wrap items-center gap-x-2 text-sm text-muted-foreground">
                            {client.contact_name && (
                                <span dir="auto">{client.contact_name}</span>
                            )}
                            {client.contact_email && (
                                <a
                                    href={`mailto:${client.contact_email}`}
                                    className="inline-flex items-center gap-1 hover:underline"
                                    dir="ltr"
                                >
                                    <Mail className="size-3.5" />
                                    {client.contact_email}
                                </a>
                            )}
                        </p>
                    )}
                </div>
                <div className="flex gap-0.5">
                    <Button
                        variant="ghost"
                        size="icon"
                        className="size-8"
                        aria-label={t('clients.edit')}
                        onClick={onEdit}
                    >
                        <Pencil className="size-4" />
                    </Button>
                    <Button
                        variant="ghost"
                        size="icon"
                        className="size-8"
                        aria-label={
                            client.archived
                                ? t('clients.restore')
                                : t('clients.archive')
                        }
                        onClick={toggleArchive}
                    >
                        {client.archived ? (
                            <ArchiveRestore className="size-4" />
                        ) : (
                            <Archive className="size-4" />
                        )}
                    </Button>
                    <Button
                        variant="ghost"
                        size="icon"
                        className="size-8 text-destructive"
                        aria-label={t('clients.delete')}
                        onClick={remove}
                    >
                        <Trash2 className="size-4" />
                    </Button>
                </div>
            </div>

            {client.notes && (
                <p
                    className="text-sm whitespace-pre-line text-muted-foreground"
                    dir="auto"
                >
                    {client.notes}
                </p>
            )}

            {client.projects.length > 0 ? (
                <div className="flex flex-wrap gap-1.5">
                    {client.projects.map((project) => (
                        <Link
                            key={project.id}
                            href={showProject({ project: project.key })}
                            className={cn(
                                'flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-xs hover:bg-muted',
                                project.archived && 'text-muted-foreground',
                            )}
                        >
                            <ColorDot color={project.color} />
                            {project.name}
                        </Link>
                    ))}
                </div>
            ) : (
                <p className="text-xs text-muted-foreground">
                    {t('clients.noProjects')}
                </p>
            )}
            {onPage && (
                <Button
                    size="sm"
                    variant="outline"
                    className="mt-auto w-fit"
                    onClick={onPage}
                >
                    <PanelTop />
                    {t(
                        client.page
                            ? 'clients.page.button'
                            : 'clients.page.make',
                    )}
                </Button>
            )}
        </article>
    );
}

function ClientDialog({
    client,
    open,
    onOpenChange,
}: {
    client: Client | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const { t } = useTranslation();
    const form = useForm({
        name: '',
        contact_name: '',
        contact_email: '',
        notes: '',
    });

    // Fill the form each time the dialog opens.
    useEffect(() => {
        if (open) {
            form.clearErrors();
            form.setData({
                name: client?.name ?? '',
                contact_name: client?.contact_name ?? '',
                contact_email: client?.contact_email ?? '',
                notes: client?.notes ?? '',
            });
        }
        // Only when it opens, or for another client.
    }, [open, client?.id]);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const done = { ...KEEP, onSuccess: () => onOpenChange(false) };

        if (client) {
            form.patch(update.url({ client: client.id }), done);
        } else {
            form.post(store.url(), done);
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-lg">
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>
                            {client ? t('clients.edit') : t('clients.add')}
                        </DialogTitle>
                        <DialogDescription>
                            {t('clients.formHelp')}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="client-name">
                            {t('clients.fields.name')}
                        </Label>
                        <Input
                            id="client-name"
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                            required
                            autoFocus
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="client-contact">
                                {t('clients.fields.contactName')}
                            </Label>
                            <Input
                                id="client-contact"
                                value={form.data.contact_name}
                                onChange={(e) =>
                                    form.setData('contact_name', e.target.value)
                                }
                            />
                            <InputError message={form.errors.contact_name} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="client-email">
                                {t('clients.fields.contactEmail')}
                            </Label>
                            <Input
                                id="client-email"
                                type="email"
                                dir="ltr"
                                value={form.data.contact_email}
                                onChange={(e) =>
                                    form.setData(
                                        'contact_email',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError message={form.errors.contact_email} />
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="client-notes">
                            {t('clients.fields.notes')}
                        </Label>
                        <Textarea
                            id="client-notes"
                            rows={3}
                            value={form.data.notes}
                            onChange={(e) =>
                                form.setData('notes', e.target.value)
                            }
                        />
                        <InputError message={form.errors.notes} />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            {t('common.cancel')}
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <Spinner />}
                            {t('common.save')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

Clients.layout = {
    breadcrumbs: [
        { title: 'nav.dashboard', href: companyDashboard() },
        { title: 'nav.clients', href: clientsIndex() },
    ],
};
