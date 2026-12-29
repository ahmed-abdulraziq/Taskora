import { Head, Link, router, setLayoutProps, useForm } from '@inertiajs/react';
import { FileText, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import {
    ErpPage,
    Money,
    Panel,
    Pill,
    StatePill,
    useErpFormat,
} from '@/components/erp/bits';
import { ACT, confirmDelete, KEEP } from '@/components/erp/dialogs';
import { LeadDialog, LostDialog } from '@/components/erp/lead-dialogs';
import type { LeadPerson } from '@/components/erp/lead-dialogs';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { isOpenStage, LEAD_STAGES } from '@/lib/leads';
import { index as erpHome } from '@/routes/erp';
import { show as showClient } from '@/routes/erp/clients';
import { show as showDocument } from '@/routes/erp/documents';
import {
    destroy,
    index as leadsIndex,
    move,
    quote as makeQuote,
    show,
} from '@/routes/erp/leads';
import { store as storeNote } from '@/routes/erp/leads/notes';
import type { LeadDetails, LeadStage } from '@/types';

type Props = { lead: LeadDetails; currency: string; people: LeadPerson[] };

/** One possible client: who they are, what's next, and what was said. */
export default function ShowLead({ lead, currency, people }: Props) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const [dialog, setDialog] = useState<'edit' | 'lost' | null>(null);
    const open = isOpenStage(lead.stage);

    setLayoutProps({
        breadcrumbs: [
            { title: 'nav.sectionErp', href: erpHome() },
            { title: 'nav.erpLeads', href: leadsIndex() },
            { title: lead.name, href: show({ lead: lead.id }) },
        ],
    });

    const moveTo = (stage: LeadStage) =>
        stage === 'lost'
            ? setDialog('lost')
            : router.post(move.url({ lead: lead.id }), { stage }, ACT);

    const facts: [string, ReactNode][] = [
        ['contact_name', lead.contact_name && <bdi>{lead.contact_name}</bdi>],
        [
            'phone',
            lead.phone && (
                <a href={`tel:${lead.phone}`} className="hover:underline">
                    <bdi dir="ltr">{lead.phone}</bdi>
                </a>
            ),
        ],
        [
            'email',
            lead.email && (
                <a
                    href={`mailto:${lead.email}`}
                    className="break-all hover:underline"
                >
                    <bdi>{lead.email}</bdi>
                </a>
            ),
        ],
        ['source', lead.source && t(`erp.leads.sources.${lead.source}`)],
        [
            'worth',
            lead.value !== null && (
                <Money amount={lead.value} currency={currency} />
            ),
        ],
        ['owner', lead.owner && <bdi>{lead.owner.name}</bdi>],
        [
            'client',
            lead.client && (
                <Link
                    href={showClient({ client: lead.client.id })}
                    className="text-primary hover:underline"
                >
                    <bdi>{lead.client.name}</bdi>
                </Link>
            ),
        ],
    ];

    return (
        <>
            <Head title={lead.name} />
            <ErpPage
                title={lead.name}
                actions={
                    <>
                        {open && (
                            <Button
                                onClick={() =>
                                    router.post(
                                        makeQuote.url({ lead: lead.id }),
                                        {},
                                        ACT,
                                    )
                                }
                            >
                                <FileText />
                                {t('erp.leads.makeQuote')}
                            </Button>
                        )}
                        <Button
                            variant="outline"
                            onClick={() => setDialog('edit')}
                        >
                            <Pencil />
                            {t('erp.leads.edit')}
                        </Button>
                        <Button
                            variant="outline"
                            size="icon"
                            className="text-destructive"
                            aria-label={t('erp.items.delete')}
                            onClick={() =>
                                confirmDelete(
                                    t('erp.leads.confirmDelete', {
                                        name: lead.name,
                                    }),
                                    destroy.url({ lead: lead.id }),
                                )
                            }
                        >
                            <Trash2 />
                        </Button>
                    </>
                }
            >
                <div className="grid items-start gap-5 lg:grid-cols-3">
                    <div className="grid gap-5 lg:col-span-2">
                        {open && (lead.next_step || lead.next_on) && (
                            <Panel title={t('erp.leads.nextStep')}>
                                <div className="flex flex-wrap items-center gap-2 text-sm">
                                    {lead.next_on && (
                                        <Pill
                                            tone={lead.due ? 'bad' : 'neutral'}
                                        >
                                            {date(lead.next_on)}
                                        </Pill>
                                    )}
                                    {lead.next_step && (
                                        <span dir="auto">{lead.next_step}</span>
                                    )}
                                </div>
                            </Panel>
                        )}
                        <Panel title={t('erp.leads.history')}>
                            <NoteForm lead={lead} />
                            <ol className="mt-4 grid gap-4 text-sm">
                                {lead.notes.map((note) => (
                                    <li key={note.id}>
                                        {note.stage && (
                                            <p className="font-medium">
                                                {t('erp.leads.movedTo', {
                                                    stage: t(
                                                        `erp.leads.stages.${note.stage}`,
                                                    ),
                                                })}
                                            </p>
                                        )}
                                        {note.body && (
                                            <p
                                                dir="auto"
                                                className="break-words whitespace-pre-line"
                                            >
                                                {note.body}
                                            </p>
                                        )}
                                        <p className="text-xs text-muted-foreground">
                                            {note.by && (
                                                <>
                                                    <bdi>{note.by.name}</bdi>
                                                    {' · '}
                                                </>
                                            )}
                                            {date(note.created_at)}
                                        </p>
                                    </li>
                                ))}
                                <li className="text-xs text-muted-foreground">
                                    {t('erp.leads.addedOn', {
                                        date: date(lead.created_at),
                                    })}
                                </li>
                            </ol>
                        </Panel>
                    </div>
                    <div className="grid gap-5">
                        <Panel>
                            <div className="grid gap-1.5">
                                <Label htmlFor="lead-stage">
                                    {t('erp.leads.stage')}
                                </Label>
                                <NativeSelect
                                    id="lead-stage"
                                    value={lead.stage}
                                    onChange={(e) =>
                                        moveTo(e.target.value as LeadStage)
                                    }
                                >
                                    {LEAD_STAGES.map((stage) => (
                                        <option key={stage} value={stage}>
                                            {t(`erp.leads.stages.${stage}`)}
                                        </option>
                                    ))}
                                </NativeSelect>
                                {lead.lost_reason && (
                                    <p className="text-sm text-muted-foreground">
                                        {t('erp.leads.because', {
                                            reason: lead.lost_reason,
                                        })}
                                    </p>
                                )}
                            </div>
                            <dl className="mt-4 grid gap-3 text-sm">
                                {facts.map(
                                    ([key, value]) =>
                                        value && (
                                            <div key={key}>
                                                <dt className="text-xs text-muted-foreground">
                                                    {t(`erp.leads.${key}`)}
                                                </dt>
                                                <dd>{value}</dd>
                                            </div>
                                        ),
                                )}
                            </dl>
                            {lead.note && (
                                <p
                                    dir="auto"
                                    className="mt-4 border-t pt-3 text-sm break-words whitespace-pre-line"
                                >
                                    {lead.note}
                                </p>
                            )}
                        </Panel>
                        {lead.quotes.length > 0 && (
                            <Panel title={t('nav.erpQuotes')}>
                                <ul className="grid gap-2 text-sm">
                                    {lead.quotes.map((quote) => (
                                        <li
                                            key={quote.id}
                                            className="flex items-center gap-2"
                                        >
                                            <Link
                                                href={showDocument({
                                                    document: quote.id,
                                                })}
                                                className="me-auto hover:underline"
                                            >
                                                <bdi>
                                                    {quote.number ??
                                                        t(
                                                            'erp.document.noNumber',
                                                        )}
                                                </bdi>
                                            </Link>
                                            <Money
                                                amount={quote.total}
                                                currency={quote.currency}
                                            />
                                            <StatePill state={quote.state} />
                                        </li>
                                    ))}
                                </ul>
                            </Panel>
                        )}
                    </div>
                </div>
            </ErpPage>
            {dialog === 'edit' && (
                <LeadDialog
                    lead={lead}
                    people={people}
                    currency={currency}
                    onClose={() => setDialog(null)}
                />
            )}
            {dialog === 'lost' && (
                <LostDialog lead={lead} onClose={() => setDialog(null)} />
            )}
        </>
    );
}

function NoteForm({ lead }: { lead: LeadDetails }) {
    const { t } = useTranslation();
    const form = useForm({ body: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(storeNote.url({ lead: lead.id }), {
            ...KEEP,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <form onSubmit={submit} className="grid gap-2">
            <Textarea
                rows={2}
                dir="auto"
                required
                maxLength={2000}
                aria-label={t('erp.leads.newNote')}
                placeholder={t('erp.leads.newNote')}
                value={form.data.body}
                onChange={(e) => form.setData('body', e.target.value)}
            />
            <InputError message={form.errors.body} />
            <Button
                type="submit"
                variant="secondary"
                size="sm"
                className="justify-self-start"
                disabled={form.processing || form.data.body.trim() === ''}
            >
                {t('erp.leads.addNote')}
            </Button>
        </form>
    );
}
