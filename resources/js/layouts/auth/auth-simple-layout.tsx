import { Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { AppLogoMark } from '@/components/app-logo';
import { LanguageSwitcher } from '@/components/language-switcher';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

export default function AuthSimpleLayout({
    children,
    title = '',
    description = '',
}: AuthLayoutProps) {
    const { t } = useTranslation();

    return (
        <div className="flex min-h-svh flex-col bg-muted/60 p-4 md:p-6">
            <div className="flex justify-end">
                <LanguageSwitcher variant="ghost" />
            </div>
            <div className="flex flex-1 items-center justify-center py-6">
                <div className="w-full max-w-md rounded-2xl border bg-card p-6 shadow-xs sm:p-9">
                    <div className="flex flex-col gap-8">
                        <div className="flex flex-col items-center gap-4">
                            <Link
                                href={home()}
                                className="flex items-center gap-2.5 font-medium"
                            >
                                <AppLogoMark className="size-9" />
                                <span
                                    className="font-latin text-xl font-bold"
                                    translate="no"
                                >
                                    {t('app.name')}
                                </span>
                            </Link>

                            <div className="space-y-2 text-center">
                                <h1 className="text-2xl font-semibold">
                                    {t(title)}
                                </h1>
                                <p className="text-center text-sm text-muted-foreground">
                                    {t(description)}
                                </p>
                            </div>
                        </div>
                        {children}
                    </div>
                </div>
            </div>
        </div>
    );
}
