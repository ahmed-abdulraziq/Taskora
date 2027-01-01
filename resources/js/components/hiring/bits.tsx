import { useTranslation } from 'react-i18next';
import { Facts, Pill, useErpFormat } from '@/components/erp/bits';
import type { HiringStage, PublicJobSummary } from '@/types';

export const HIRING_STAGES: HiringStage[] = [
    'new',
    'screening',
    'interview',
    'offer',
    'hired',
    'rejected',
];

const TONES = {
    new: 'info',
    screening: 'neutral',
    interview: 'warn',
    offer: 'warn',
    hired: 'good',
    rejected: 'bad',
} as const;

export function HiringStagePill({ stage }: { stage: HiringStage }) {
    const { t } = useTranslation();

    return <Pill tone={TONES[stage]}>{t(`hiring.stages.${stage}`)}</Pill>;
}

/** Full time, where, its department and what it pays, in one line. */
export function JobFacts({ job }: { job: PublicJobSummary }) {
    const { t } = useTranslation();
    const { date } = useErpFormat();

    return (
        <Facts
            of={[
                t(`hiring.kinds.${job.kind}`),
                t(`hiring.places.${job.place}`),
                job.city,
                job.department?.name,
                job.pay,
                job.closes_on &&
                    t('hiring.until', { date: date(job.closes_on) }),
            ]}
        />
    );
}
