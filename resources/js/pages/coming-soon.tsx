import { Head } from '@inertiajs/react';
import { Hammer } from 'lucide-react';
import { useTranslation } from 'react-i18next';

type Props = {
    // One of the nav.* keys: teams, calendar, time, myTasks.
    section: string;
};

/**
 * Stand-in for a main-menu section that a later phase builds.
 */
export default function ComingSoon({ section }: Props) {
    const { t } = useTranslation();
    const title = t(`nav.${section}`);

    return (
        <>
            <Head title={title} />
            <div className="flex flex-1 flex-col items-center justify-center gap-4 p-10 text-center">
                <span className="flex size-14 items-center justify-center rounded-2xl bg-accent text-accent-foreground">
                    <Hammer className="size-6" />
                </span>
                <div className="space-y-1">
                    <h1 className="text-xl font-semibold">{title}</h1>
                    <p className="text-sm text-muted-foreground">
                        {t('comingSoon.body')}
                    </p>
                </div>
                <span className="rounded-full border px-3 py-1 text-xs text-muted-foreground">
                    {t('common.comingSoon')}
                </span>
            </div>
        </>
    );
}
