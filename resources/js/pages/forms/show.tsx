import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { Copy, ExternalLink, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import {
    Empty,
    ErpPage,
    Facts,
    Pager,
    Panel,
    useErpFormat,
} from '@/components/erp/bits';
import { confirmDelete } from '@/components/erp/dialogs';
import { RequestFormDialog } from '@/components/forms/form-dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/hooks/use-locale';
import { FormState } from '@/components/forms/form-state';
import { show as showLead } from '@/routes/erp/leads';
import { destroy, index, show } from '@/routes/forms';
import { destroy as destroyEntry } from '@/routes/forms/entries';
import { show as showProject } from '@/routes/projects';
import type { FormEntry, FormOptions, Paginated, RequestForm } from '@/types';

type Props = {
    form: RequestForm;
    entries: Paginated<FormEntry>;
    options: FormOptions;
};

/** One form: its link, how to put it in a site, and what came in. */
export default function ShowForm({ form, entries, options }: Props) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const [editing, setEditing] = useState(false);
    const embed = `<iframe src="${form.url}?embed=1&lang=${locale}" title="${form.name.replace(/[&"<>]/g, '')}" style="width:100%;height:820px;border:0"></iframe>`;

    setLayoutProps({
        breadcrumbs: [
            { title: t('forms.title'), href: index() },
            { title: form.name, href: show({ requestForm: form.id }) },
        ],
    });

    const copy = async (text: string) => {
        await navigator.clipboard.writeText(text);
        toast.success(t('forms.copied'));
    };

    return (
        <>
            <Head title={form.name} />
            <ErpPage
                title={form.name}
                description={
                    <span className="flex flex-wrap items-center gap-2">
                        <FormState form={form} />
                        <Facts
                            of={[
                                form.target === 'lead'
                                    ? t('forms.targets.lead')
                                    : (form.project?.name ??
                                      t('forms.projectGone')),
                                form.owner?.name,
                            ]}
                        />
                    </span>
                }
                actions={
                    <>
                        <Button onClick={() => void copy(form.url)}>
                            <Copy />
                            {t('forms.copyLink')}
                        </Button>
                        <Button variant="outline" asChild>
                            <a href={form.url} target="_blank" rel="noreferrer">
                                <ExternalLink />
                                {t('forms.open')}
                            </a>
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() => setEditing(true)}
                        >
                            <Pencil />
                            {t('forms.edit')}
                        </Button>
                        <Button
                            variant="ghost"
                            className="text-destructive"
                            onClick={() =>
                                confirmDelete(
                                    t('forms.confirmDelete'),
                                    destroy.url({ requestForm: form.id }),
                                )
                            }
                        >
                            <Trash2 />
                            {t('forms.delete')}
                        </Button>
                    </>
                }
            >
                <Panel title={t('forms.embedTitle')}>
                    <p className="mb-2 text-sm text-muted-foreground">
                        {t('forms.embedHelp')}
                    </p>
                    <div className="flex gap-2">
                        <Input
                            readOnly
                            dir="ltr"
                            className="font-mono text-xs"
                            aria-label={t('forms.embedTitle')}
                            value={embed}
                            onFocus={(e) => e.target.select()}
                        />
                        <Button
                            variant="outline"
                            size="icon"
                            aria-label={t('forms.copyEmbed')}
                            onClick={() => void copy(embed)}
                        >
                            <Copy />
                        </Button>
                    </div>
                </Panel>

                <h2 className="text-base font-semibold">
                    {t('forms.received', { n: form.entries_count })}
                </h2>
                {entries.data.length === 0 ? (
                    <Empty
                        title={t('forms.nothingYet')}
                        text={t('forms.nothingYetText')}
                    />
                ) : (
                    <ul className="grid gap-3">
                        {entries.data.map((entry) => (
                            <Entry key={entry.id} form={form} entry={entry} />
                        ))}
                    </ul>
                )}
                <Pager page={entries} />
            </ErpPage>
            {editing && (
                <RequestFormDialog
                    form={form}
                    options={options}
                    onClose={() => setEditing(false)}
                />
            )}
        </>
    );
}

function Entry({ form, entry }: { form: RequestForm; entry: FormEntry }) {
    const { t } = useTranslation();
    const { date } = useErpFormat();

    return (
        <li className="grid gap-3 rounded-2xl border bg-card p-4 text-sm">
            <div className="flex flex-wrap items-start gap-2">
                <div className="me-auto min-w-0">
                    <p className="font-medium" dir="auto">
                        {entry.name}
                    </p>
                    <p className="flex flex-wrap gap-x-3 text-muted-foreground">
                        {entry.organization && <bdi>{entry.organization}</bdi>}
                        {entry.email && (
                            <a
                                href={`mailto:${entry.email}`}
                                className="hover:underline"
                                dir="ltr"
                            >
                                {entry.email}
                            </a>
                        )}
                        {entry.phone && (
                            <a
                                href={`tel:${entry.phone.replace(/[^\d+]/g, '')}`}
                                className="hover:underline"
                                dir="ltr"
                            >
                                {entry.phone}
                            </a>
                        )}
                        <span>{date(entry.created_at)}</span>
                    </p>
                </div>
                {entry.lead && (
                    <Button size="sm" variant="outline" asChild>
                        <Link href={showLead({ lead: entry.lead.id })}>
                            {t('forms.openLead')}
                        </Link>
                    </Button>
                )}
                {entry.task && (
                    <Button size="sm" variant="outline" asChild>
                        <Link
                            href={showProject(
                                { project: entry.task.project },
                                { query: { task: entry.task.ref } },
                            )}
                        >
                            <bdi>{entry.task.ref}</bdi>
                        </Link>
                    </Button>
                )}
                <Button
                    size="icon"
                    variant="ghost"
                    className="size-8 text-destructive"
                    aria-label={t('forms.deleteEntry')}
                    onClick={() =>
                        confirmDelete(
                            t('forms.confirmDeleteEntry'),
                            destroyEntry.url({
                                requestForm: form.id,
                                entry: entry.id,
                            }),
                        )
                    }
                >
                    <Trash2 />
                </Button>
            </div>
            <p className="whitespace-pre-line" dir="auto">
                {entry.message}
            </p>
            {entry.answers.length > 0 && (
                <dl className="grid gap-2">
                    {entry.answers.map((answer, i) => (
                        <div key={i}>
                            <dt
                                className="text-xs text-muted-foreground"
                                dir="auto"
                            >
                                {answer.label}
                            </dt>
                            <dd className="whitespace-pre-line" dir="auto">
                                {answer.answer}
                            </dd>
                        </div>
                    ))}
                </dl>
            )}
        </li>
    );
}
