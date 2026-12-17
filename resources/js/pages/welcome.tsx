import { Head, Link, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { AppLogoMark } from '@/components/app-logo';
import { LanguageSwitcher } from '@/components/language-switcher';
import { Button } from '@/components/ui/button';
import { dashboard, login, register } from '@/routes';

export default function Welcome({
    canRegister = true,
}: {
    canRegister?: boolean;
}) {
    const { t } = useTranslation();
    const { auth } = usePage().props;

    return (
        <>
            <Head title={t('welcome.title')} />
            <div className="flex min-h-svh flex-col bg-muted/60">
                <header className="mx-auto flex w-full max-w-5xl items-center justify-between gap-4 p-4 md:p-6">
                    <div className="flex items-center gap-2.5">
                        <AppLogoMark />
                        <span
                            className="font-latin text-lg font-bold"
                            translate="no"
                        >
                            {t('app.name')}
                        </span>
                    </div>
                    <nav className="flex items-center gap-2">
                        <LanguageSwitcher variant="ghost" />
                        {auth.user ? (
                            <Button asChild>
                                <Link href={dashboard()}>
                                    {t('welcome.goToDashboard')}
                                </Link>
                            </Button>
                        ) : (
                            <>
                                <Button variant="ghost" asChild>
                                    <Link href={login()}>
                                        {t('common.logIn')}
                                    </Link>
                                </Button>
                                {canRegister && (
                                    <Button asChild>
                                        <Link href={register()}>
                                            {t('common.register')}
                                        </Link>
                                    </Button>
                                )}
                            </>
                        )}
                    </nav>
                </header>

                <main className="mx-auto flex w-full max-w-3xl flex-1 flex-col items-center justify-center gap-6 px-6 pb-24 text-center">
                    <AppLogoMark className="size-14 rounded-2xl [&_svg]:size-7" />
                    <h1 className="text-3xl font-bold text-balance md:text-5xl">
                        {t('welcome.headline')}
                    </h1>
                    <p className="max-w-xl text-lg text-balance text-muted-foreground">
                        {t('welcome.body')}
                    </p>
                    <div className="flex flex-wrap justify-center gap-3">
                        {auth.user ? (
                            <Button size="lg" asChild>
                                <Link href={dashboard()}>
                                    {t('welcome.goToDashboard')}
                                </Link>
                            </Button>
                        ) : (
                            <>
                                {canRegister && (
                                    <Button size="lg" asChild>
                                        <Link href={register()}>
                                            {t('common.register')}
                                        </Link>
                                    </Button>
                                )}
                                <Button size="lg" variant="outline" asChild>
                                    <Link href={login()}>
                                        {t('common.logIn')}
                                    </Link>
                                </Button>
                            </>
                        )}
                    </div>
                </main>
            </div>
        </>
    );
}
