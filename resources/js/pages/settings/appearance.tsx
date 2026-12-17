import { Head } from '@inertiajs/react';
import AppearanceTabs from '@/components/appearance-tabs';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/hooks/use-locale';
import type { Locale } from '@/i18n';
import { edit as editAppearance } from '@/routes/appearance';
import { useTranslation } from 'react-i18next';

export default function Appearance() {
    const { t } = useTranslation();
    const { locale, switchLocale } = useLocale();
    const languages: { value: Locale; label: string }[] = [
        { value: 'ar', label: 'العربية' },
        { value: 'en', label: 'English' },
    ];

    return (
        <>
            <Head title={t('settings.appearanceSettings')} />

            <h1 className="sr-only">{t('settings.appearanceSettings')}</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title={t('settings.appearanceSettings')}
                    description={t('settings.appearanceDescription')}
                />
                <AppearanceTabs />
            </div>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title={t('language.label')}
                    description={t('settings.languageDescription')}
                />
                <div className="flex gap-2" data-test="language-options">
                    {languages.map(({ value, label }) => (
                        <Button
                            key={value}
                            type="button"
                            variant={locale === value ? 'default' : 'outline'}
                            lang={value}
                            aria-pressed={locale === value}
                            onClick={() => switchLocale(value)}
                        >
                            {label}
                        </Button>
                    ))}
                </div>
            </div>
        </>
    );
}

Appearance.layout = {
    breadcrumbs: [
        {
            title: 'settings.appearanceSettings',
            href: editAppearance(),
        },
    ],
};
