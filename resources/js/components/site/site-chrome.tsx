import { Link, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { AppLogoMark } from '@/components/app-logo';
import { LanguageSwitcher } from '@/components/language-switcher';
import { Button } from '@/components/ui/button';
import { dashboard, home, login, privacy, register, terms } from '@/routes';
import { index as freelance } from '@/routes/freelance';

/**
 * The top bar of the public pages (T-601): the logo, the language and
 * the way in.
 */
export function SiteHeader({ canRegister = true }: { canRegister?: boolean }) {
    const { t } = useTranslation();
    const { auth, market } = usePage().props;

    return (
        <header className="sticky top-0 z-20 border-b bg-background/85 backdrop-blur">
            <div className="mx-auto flex w-full max-w-6xl items-center justify-between gap-4 px-4 py-3 md:px-6">
                <Link href={home()} className="flex items-center gap-2.5">
                    <AppLogoMark />
                    <span
                        className="font-latin text-lg font-bold"
                        translate="no"
                    >
                        {t('app.name')}
                    </span>
                </Link>
                <nav className="flex items-center gap-1.5 md:gap-2">
                    {market && (
                        <Button
                            variant="ghost"
                            className="hidden sm:inline-flex"
                            asChild
                        >
                            <Link href={freelance()}>{t('market.title')}</Link>
                        </Button>
                    )}
                    <LanguageSwitcher variant="ghost" />
                    {auth.user ? (
                        <Button asChild>
                            <Link href={dashboard()}>
                                <span className="sm:hidden">
                                    {t('nav.dashboard')}
                                </span>
                                <span className="hidden sm:inline">
                                    {t('welcome.goToDashboard')}
                                </span>
                            </Link>
                        </Button>
                    ) : (
                        <>
                            <Button
                                variant="ghost"
                                className="hidden sm:inline-flex"
                                asChild
                            >
                                <Link href={login()}>{t('common.logIn')}</Link>
                            </Button>
                            {canRegister && (
                                <Button asChild>
                                    <Link href={register()}>
                                        {t('landing.start')}
                                    </Link>
                                </Button>
                            )}
                        </>
                    )}
                </nav>
            </div>
        </header>
    );
}

export function SiteFooter() {
    const { t } = useTranslation();
    const { market } = usePage().props;

    return (
        <footer className="border-t">
            <div className="mx-auto flex w-full max-w-6xl flex-wrap items-center justify-between gap-4 px-4 py-8 text-sm text-muted-foreground md:px-6">
                <div className="flex items-center gap-2">
                    <AppLogoMark className="size-6 [&_svg]:size-3.5" />
                    <span>
                        {t('landing.footer', {
                            year: new Date().getFullYear(),
                        })}
                    </span>
                </div>
                <nav className="flex flex-wrap items-center gap-4">
                    {market && (
                        <Link
                            href={freelance()}
                            className="hover:text-foreground"
                        >
                            {t('market.title')}
                        </Link>
                    )}
                    <Link href={terms()} className="hover:text-foreground">
                        {t('legal.terms')}
                    </Link>
                    <Link href={privacy()} className="hover:text-foreground">
                        {t('legal.privacy')}
                    </Link>
                    <Link href={login()} className="hover:text-foreground">
                        {t('common.logIn')}
                    </Link>
                </nav>
            </div>
        </footer>
    );
}
