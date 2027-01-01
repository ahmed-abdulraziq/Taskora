import { useTranslation } from 'react-i18next';
import { Pill } from '@/components/erp/bits';
import type { CompanyAsset } from '@/types';

/** Where it is now. */
export function AssetStatePill({ asset }: { asset: CompanyAsset }) {
    const { t } = useTranslation();
    const holder = asset.holder;

    if (asset.retired) {
        return <Pill tone="neutral">{t('assets.states.retired')}</Pill>;
    }

    if (!holder) {
        return <Pill tone="good">{t('assets.states.free')}</Pill>;
    }

    if (holder.left) {
        return <Pill tone="bad">{t('assets.states.left')}</Pill>;
    }

    return holder.overdue ? (
        <Pill tone="bad">{t('assets.states.overdue')}</Pill>
    ) : (
        <Pill tone={holder.confirmed_at ? 'info' : 'warn'}>
            {t(
                holder.confirmed_at
                    ? 'assets.states.held'
                    : 'assets.states.unconfirmed',
            )}
        </Pill>
    );
}
