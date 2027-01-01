import { useTranslation } from 'react-i18next';
import { Pill } from '@/components/erp/bits';
import type { PostedProject } from '@/types';

/** Whether posted work takes offers, or why it doesn't. */
export function ProjectPill({ project }: { project: PostedProject }) {
    const { t } = useTranslation();

    if (project.hidden) {
        return <Pill tone="bad">{t('market.projectStatus.hidden')}</Pill>;
    }

    const status =
        project.status === 'open' && !project.takes_offers
            ? 'ended'
            : project.status;

    return (
        <Pill
            tone={
                status === 'open'
                    ? 'good'
                    : status === 'awarded'
                      ? 'info'
                      : 'neutral'
            }
        >
            {t(`market.projectStatus.${status}`)}
        </Pill>
    );
}
