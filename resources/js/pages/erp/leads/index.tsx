import { Head, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Empty, ErpPage, Money } from '@/components/erp/bits';
import { ACT } from '@/components/erp/dialogs';
import { LeadBoard } from '@/components/erp/lead-board';
import { LeadDialog, LostDialog } from '@/components/erp/lead-dialogs';
import type { LeadPerson } from '@/components/erp/lead-dialogs';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { index as erpHome } from '@/routes/erp';
import { index as leadsIndex, move } from '@/routes/erp/leads';
import type { Amount, Lead, LeadStage } from '@/types';

type Filters = { q: string; owner_id: number | null };

type Props = {
    leads: Lead[];
    /** How many more match than the board shows. */
    hidden: number;
    summary: {
        open_count: number;
        open_value: Amount;
        due_count: number;
        won_count: number;
        won_value: Amount;
    };
    filters: Filters;
    currency: string;
    people: LeadPerson[];
};

/** Everyone who may become a client, by how far they have come. */
export default function Leads({
    leads,
    hidden,
    summary,
    filters,
    currency,
    people,
}: Props) {
    const { t } = useTranslation();
    const [adding, setAdding] = useState(false);
    const [losing, setLosing] = useState<Lead | null>(null);
    // Where a dropped card shows until the server answers.
    const [moved, setMoved] = useState<Lead | null>(null);
    const [q, setQ] = useState(filters.q);
    const filtered = filters.q !== '' || filters.owner_id !== null;
    const shown = leads.map((lead) => (lead.id === moved?.id ? moved : lead));

    const apply = (next: Partial<Filters>) => {
        const query = Object.fromEntries(
            Object.entries({ ...filters, ...next }).filter(([, v]) => v),
        );
        router.get(leadsIndex.url(), query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const search = () => q.trim() !== filters.q && apply({ q: q.trim() });

    const moveTo = (lead: Lead, stage: LeadStage) => {
        if (stage === 'lost') {
            setLosing(lead);

            return;
        }

        setMoved({ ...lead, stage });
        router.post(
            move.url({ lead: lead.id }),
            { stage },
            { ...ACT, preserveState: true, onFinish: () => setMoved(null) },
        );
    };

    const add = (
        <Button onClick={() => setAdding(true)}>
            <Plus />
            {t('erp.leads.add')}
        </Button>
    );
    const tiles = [
        {
            key: 'open',
            value: <Money amount={summary.open_value} currency={currency} />,
            n: summary.open_count,
            alert: false,
        },
        {
            key: 'due',
            value: summary.due_count,
            n: summary.due_count,
            alert: summary.due_count > 0,
        },
        {
            key: 'won',
            value: <Money amount={summary.won_value} currency={currency} />,
            n: summary.won_count,
            alert: false,
        },
    ] as const;

    return (
        <>
            <Head title={t('nav.erpLeads')} />
            <ErpPage
                title={t('nav.erpLeads')}
                description={t('erp.leads.description')}
                actions={add}
            >
                {leads.length === 0 && !filtered ? (
                    <Empty
                        title={t('erp.leads.emptyTitle')}
                        text={t('erp.leads.emptyText')}
                        action={add}
                    />
                ) : (
                    <>
                        <div className="grid gap-3 sm:grid-cols-3">
                            {tiles.map((tile) => (
                                <div
                                    key={tile.key}
                                    className="rounded-2xl border bg-card p-4"
                                >
                                    <p className="text-sm text-muted-foreground">
                                        {t(`erp.leads.tiles.${tile.key}`)}
                                    </p>
                                    <p
                                        className={cn(
                                            'mt-1 text-xl font-semibold tabular-nums',
                                            tile.alert &&
                                                'text-red-700 dark:text-red-300',
                                        )}
                                    >
                                        {tile.value}
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {t(`erp.leads.tiles.${tile.key}Help`, {
                                            n: tile.n,
                                        })}
                                    </p>
                                </div>
                            ))}
                        </div>
                        <form
                            onSubmit={(event: FormEvent) => {
                                event.preventDefault();
                                search();
                            }}
                            className="flex flex-wrap gap-2"
                        >
                            <Input
                                type="search"
                                className="w-full sm:w-64"
                                placeholder={t('erp.leads.search')}
                                aria-label={t('erp.leads.search')}
                                value={q}
                                onChange={(e) => setQ(e.target.value)}
                                onBlur={search}
                            />
                            <NativeSelect
                                className="w-auto max-w-48"
                                aria-label={t('erp.leads.owner')}
                                value={filters.owner_id ?? ''}
                                onChange={(e) =>
                                    apply({
                                        owner_id:
                                            Number(e.target.value) || null,
                                    })
                                }
                            >
                                <option value="">
                                    {t('erp.leads.everyone')}
                                </option>
                                {people.map((person) => (
                                    <option key={person.id} value={person.id}>
                                        {person.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </form>
                        {hidden > 0 && (
                            <p className="text-sm text-muted-foreground">
                                {t('erp.leads.hidden', { n: hidden })}
                            </p>
                        )}
                        {leads.length === 0 ? (
                            <Empty title={t('erp.noMatches')} />
                        ) : (
                            <LeadBoard
                                leads={shown}
                                currency={currency}
                                onMove={moveTo}
                            />
                        )}
                    </>
                )}
            </ErpPage>
            {adding && (
                <LeadDialog
                    lead={null}
                    people={people}
                    currency={currency}
                    onClose={() => setAdding(false)}
                />
            )}
            {losing && (
                <LostDialog lead={losing} onClose={() => setLosing(null)} />
            )}
        </>
    );
}

Leads.layout = {
    breadcrumbs: [
        { title: 'nav.sectionErp', href: erpHome() },
        { title: 'nav.erpLeads', href: leadsIndex() },
    ],
};
