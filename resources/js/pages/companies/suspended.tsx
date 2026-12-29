import { Head, Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { onboarding } from '@/routes';

/**
 * What members see when a platform admin has suspended their company
 * (T-605).
 */
export default function CompanySuspended({ company }: { company: string }) {
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('companySuspended.title')} />

            <div className="space-y-6 text-center">
                <p className="text-sm text-muted-foreground">
                    {t('companySuspended.body', { company })}
                </p>
                <Button variant="outline" className="w-full" asChild>
                    <Link href={onboarding()}>
                        {t('companySuspended.other')}
                    </Link>
                </Button>
            </div>
        </>
    );
}

CompanySuspended.layout = {
    title: 'companySuspended.title',
    description: 'companySuspended.description',
};
