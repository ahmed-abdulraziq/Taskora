import { useTranslation } from 'react-i18next';
import AppLogoIcon from '@/components/app-logo-icon';
import { cn } from '@/lib/utils';

export function AppLogoMark({ className }: { className?: string }) {
    return (
        <span
            className={cn(
                'flex aspect-square size-8 shrink-0 items-center justify-center rounded-[9px] bg-primary text-primary-foreground',
                className,
            )}
        >
            <AppLogoIcon className="size-4" />
        </span>
    );
}

export default function AppLogo() {
    const { t } = useTranslation();

    return (
        <>
            <AppLogoMark />
            <span
                className="ms-1 truncate font-latin text-lg leading-tight font-bold"
                translate="no"
            >
                {t('app.name')}
            </span>
        </>
    );
}
