import { useTranslation } from 'react-i18next';
import { Pill } from '@/components/erp/bits';
import type { CompanyPageSummary } from '@/types';

/** A draft, not read yet, or for one department. */
export function PageMarks({ page }: { page: CompanyPageSummary }) {
    const { t } = useTranslation();

    return (
        <>
            {!page.published_at ? (
                <Pill tone="neutral">{t('handbook.draft')}</Pill>
            ) : (
                !page.read &&
                (page.confirm || page.kind === 'announcement') && (
                    <Pill tone={page.confirm ? 'warn' : 'info'}>
                        {t(
                            page.confirm
                                ? 'handbook.toConfirm'
                                : 'handbook.unread',
                        )}
                    </Pill>
                )
            )}
            {page.one_department && (
                <Pill tone={page.department ? 'neutral' : 'warn'}>
                    {page.department?.name ?? t('handbook.noDepartment')}
                </Pill>
            )}
        </>
    );
}
