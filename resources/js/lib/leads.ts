import type { Amount, Lead, LeadStage } from '@/types';

export const LEAD_STAGES = [
    'new',
    'contacted',
    'interested',
    'quoted',
    'won',
    'lost',
] as const satisfies readonly LeadStage[];

export const LEAD_SOURCES = [
    'referral',
    'website',
    'social',
    'ad',
    'call',
    'event',
    'other',
] as const;

export function isOpenStage(stage: LeadStage): boolean {
    return stage !== 'won' && stage !== 'lost';
}

/** The board's columns, each in the order the server gave. */
export function byStage(leads: Lead[]): Record<LeadStage, Lead[]> {
    const columns: Record<LeadStage, Lead[]> = {
        new: [],
        contacted: [],
        interested: [],
        quoted: [],
        won: [],
        lost: [],
    };

    for (const lead of leads) {
        columns[lead.stage].push(lead);
    }

    return columns;
}

/** What a column's leads are worth together, without rounding drift. */
export function totalValue(leads: { value: Amount | null }[]): number {
    const cents = leads.reduce(
        (sum, lead) => sum + Math.round(Number(lead.value ?? 0) * 100),
        0,
    );

    return cents / 100;
}
