import {
    DndContext,
    DragOverlay,
    MouseSensor,
    TouchSensor,
    useDraggable,
    useDroppable,
    useSensor,
    useSensors,
} from '@dnd-kit/core';
import type { DragEndEvent } from '@dnd-kit/core';
import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Money, Pill, useErpFormat } from '@/components/erp/bits';
import { PersonAvatar } from '@/components/projects/bits';
import { byStage, LEAD_STAGES, totalValue } from '@/lib/leads';
import { cn } from '@/lib/utils';
import { show } from '@/routes/erp/leads';
import type { Lead, LeadStage } from '@/types';

/**
 * One column per stage. Dragging a card moves it; the same choice is on
 * the lead's own page, for the keyboard. On a phone a card is held for a
 * moment first, so the board still scrolls.
 */
export function LeadBoard({
    leads,
    currency,
    onMove,
}: {
    leads: Lead[];
    currency: string;
    onMove: (lead: Lead, stage: LeadStage) => void;
}) {
    const [dragged, setDragged] = useState<Lead | null>(null);
    const sensors = useSensors(
        useSensor(MouseSensor, { activationConstraint: { distance: 5 } }),
        useSensor(TouchSensor, {
            activationConstraint: { delay: 250, tolerance: 8 },
        }),
    );
    const columns = byStage(leads);

    const drop = ({ over }: DragEndEvent) => {
        setDragged(null);

        if (dragged && over && over.id !== dragged.stage) {
            onMove(dragged, over.id as LeadStage);
        }
    };

    return (
        <DndContext
            sensors={sensors}
            onDragStart={({ active }) =>
                setDragged(leads.find((it) => it.id === active.id) ?? null)
            }
            onDragEnd={drop}
            onDragCancel={() => setDragged(null)}
        >
            <div className="flex gap-3 overflow-x-auto pb-4">
                {LEAD_STAGES.map((stage) => (
                    <Column
                        key={stage}
                        stage={stage}
                        leads={columns[stage]}
                        currency={currency}
                    />
                ))}
            </div>
            <DragOverlay>
                {dragged && <Card lead={dragged} currency={currency} lifted />}
            </DragOverlay>
        </DndContext>
    );
}

function Column({
    stage,
    leads,
    currency,
}: {
    stage: LeadStage;
    leads: Lead[];
    currency: string;
}) {
    const { t } = useTranslation();
    const { setNodeRef, isOver } = useDroppable({ id: stage });
    const total = totalValue(leads);

    return (
        <section
            aria-label={t(`erp.leads.stages.${stage}`)}
            className="flex w-64 shrink-0 flex-col rounded-2xl bg-muted/40"
        >
            <header className="flex items-center gap-2 px-3 py-2.5 text-sm font-medium">
                {t(`erp.leads.stages.${stage}`)}
                <span className="text-xs text-muted-foreground tabular-nums">
                    {leads.length}
                </span>
                {total > 0 && (
                    <span className="ms-auto text-xs font-normal text-muted-foreground">
                        <Money amount={total} currency={currency} />
                    </span>
                )}
            </header>
            <div
                ref={setNodeRef}
                className={cn(
                    'flex min-h-32 flex-1 flex-col gap-2 rounded-b-2xl p-2',
                    isOver && 'bg-accent/50',
                )}
            >
                {leads.map((lead) => (
                    <DraggableCard
                        key={lead.id}
                        lead={lead}
                        currency={currency}
                    />
                ))}
            </div>
        </section>
    );
}

function DraggableCard({ lead, currency }: { lead: Lead; currency: string }) {
    const { listeners, setNodeRef, isDragging } = useDraggable({ id: lead.id });

    return (
        <div
            ref={setNodeRef}
            className={cn('cursor-grab', isDragging && 'opacity-40')}
            {...listeners}
        >
            <Card lead={lead} currency={currency} />
        </div>
    );
}

function Card({
    lead,
    currency,
    lifted = false,
}: {
    lead: Lead;
    currency: string;
    lifted?: boolean;
}) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const open = lead.closed_at === null;

    return (
        <div
            className={cn(
                'grid gap-1.5 rounded-xl border bg-card p-3 text-sm shadow-xs',
                lifted && 'rotate-1 shadow-lg',
            )}
        >
            <div className="flex items-start gap-2">
                <Link
                    href={show({ lead: lead.id })}
                    draggable={false}
                    className="me-auto min-w-0 font-medium break-words hover:underline"
                    dir="auto"
                >
                    {lead.name}
                </Link>
                {lead.owner && (
                    <span title={lead.owner.name}>
                        <PersonAvatar person={lead.owner} />
                    </span>
                )}
            </div>
            {lead.contact_name && (
                <p className="text-xs text-muted-foreground">
                    <bdi>{lead.contact_name}</bdi>
                </p>
            )}
            {lead.value !== null && (
                <Money
                    amount={lead.value}
                    currency={currency}
                    className="w-fit"
                />
            )}
            {open && (lead.next_step || lead.next_on) && (
                <div className="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground">
                    {lead.next_on && (
                        <Pill tone={lead.due ? 'bad' : 'neutral'}>
                            {date(lead.next_on)}
                        </Pill>
                    )}
                    {lead.next_step && <span dir="auto">{lead.next_step}</span>}
                </div>
            )}
            {lead.lost_reason && (
                <p className="line-clamp-2 text-xs text-muted-foreground">
                    {t('erp.leads.because', { reason: lead.lost_reason })}
                </p>
            )}
        </div>
    );
}
