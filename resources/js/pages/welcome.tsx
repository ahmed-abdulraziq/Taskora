import { Head, Link, usePage } from '@inertiajs/react';
import {
    Briefcase,
    ChartColumn,
    FolderLock,
    Github,
    Languages,
    MessagesSquare,
    ShieldCheck,
    SquareKanban,
    Timer,
    Video,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { SiteFooter, SiteHeader } from '@/components/site/site-chrome';
import { ProviderIcon } from '@/components/social-sign-in';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/hooks/use-locale';
import { dashboard, register } from '@/routes';
import { redirect } from '@/routes/social';

// What Taskora does, one card each: [icon, i18n key under landing.features].
const FEATURES: [LucideIcon, string][] = [
    [SquareKanban, 'projects'],
    [Timer, 'time'],
    [Video, 'meetings'],
    [MessagesSquare, 'chat'],
    [FolderLock, 'files'],
    [ChartColumn, 'reports'],
    [Briefcase, 'clients'],
    [ShieldCheck, 'admin'],
    [Github, 'github'],
];

// Screens shown under the features: [file name, i18n key under landing.screens].
const SCREENS = [
    ['time', 'time'],
    ['reports', 'reports'],
] as const;

// The size the screenshots were taken at, so the page doesn't jump.
const SHOT_WIDTH = 1440;
const SHOT_HEIGHT = 900;

function shot(locale: string, name: string): string {
    return `/images/landing/${locale}/${name}.webp`;
}

/**
 * The landing page (T-601): what Taskora is, that it's free, how it looks,
 * and the way in, with Google when it's set up.
 */
export default function Welcome({
    canRegister = true,
}: {
    canRegister?: boolean;
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const { auth, socialProviders } = usePage().props;
    const google = socialProviders.find((p) => p.key === 'google');

    return (
        <>
            <Head title={t('landing.headTitle')} />
            <div className="flex min-h-svh flex-col bg-background">
                <SiteHeader canRegister={canRegister} />

                <main className="flex-1">
                    <section className="bg-linear-to-b from-primary/5 to-background">
                        <div className="mx-auto flex w-full max-w-6xl flex-col items-center gap-6 px-4 pt-14 pb-10 text-center md:px-6 md:pt-20">
                            <Badge
                                variant="secondary"
                                className="rounded-full px-3 py-1"
                            >
                                {t('landing.free')}
                            </Badge>
                            <h1 className="max-w-3xl text-3xl font-bold text-balance md:text-5xl md:leading-tight">
                                {t('welcome.headline')}
                            </h1>
                            <p className="max-w-2xl text-lg text-balance text-muted-foreground">
                                {t('landing.lead')}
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
                                                    {t('landing.start')}
                                                </Link>
                                            </Button>
                                        )}
                                        {google && (
                                            <Button
                                                size="lg"
                                                variant="outline"
                                                asChild
                                            >
                                                <a
                                                    href={redirect.url(
                                                        google.key,
                                                    )}
                                                >
                                                    <ProviderIcon
                                                        provider={google.key}
                                                    />
                                                    {t('social.continueWith', {
                                                        provider: google.label,
                                                    })}
                                                </a>
                                            </Button>
                                        )}
                                    </>
                                )}
                            </div>
                            <p className="text-sm text-muted-foreground">
                                {t('landing.noCard')}
                            </p>
                            <img
                                src={shot(locale, 'dashboard')}
                                alt={t('landing.dashboardAlt')}
                                width={SHOT_WIDTH}
                                height={SHOT_HEIGHT}
                                fetchPriority="high"
                                className="mt-6 w-full rounded-xl border bg-muted shadow-xl shadow-primary/10"
                            />
                        </div>
                    </section>

                    <section
                        id="features"
                        className="mx-auto w-full max-w-6xl px-4 py-16 md:px-6"
                    >
                        <div className="mx-auto mb-10 max-w-2xl text-center">
                            <h2 className="text-2xl font-bold md:text-3xl">
                                {t('landing.featuresTitle')}
                            </h2>
                            <p className="mt-3 text-muted-foreground">
                                {t('landing.featuresLead')}
                            </p>
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            {FEATURES.map(([Icon, key]) => (
                                <article
                                    key={key}
                                    className="rounded-2xl border p-5"
                                >
                                    <span className="mb-3 flex size-10 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                        <Icon className="size-5" />
                                    </span>
                                    <h3 className="font-semibold">
                                        {t(`landing.features.${key}.title`)}
                                    </h3>
                                    <p className="mt-1.5 text-sm leading-6 text-muted-foreground">
                                        {t(`landing.features.${key}.text`)}
                                    </p>
                                </article>
                            ))}
                        </div>
                    </section>

                    <section className="border-y bg-muted/40">
                        <div className="mx-auto grid w-full max-w-6xl gap-10 px-4 py-16 md:px-6">
                            {SCREENS.map(([file, key], index) => (
                                <figure
                                    key={file}
                                    className="grid items-center gap-6 md:grid-cols-5"
                                >
                                    <figcaption
                                        className={
                                            index % 2 === 1
                                                ? 'md:order-last md:col-span-2'
                                                : 'md:col-span-2'
                                        }
                                    >
                                        <h2 className="text-xl font-bold md:text-2xl">
                                            {t(`landing.screens.${key}.title`)}
                                        </h2>
                                        <p className="mt-2 text-muted-foreground">
                                            {t(`landing.screens.${key}.text`)}
                                        </p>
                                    </figcaption>
                                    <img
                                        src={shot(locale, file)}
                                        alt={t(`landing.screens.${key}.title`)}
                                        width={SHOT_WIDTH}
                                        height={SHOT_HEIGHT}
                                        loading="lazy"
                                        decoding="async"
                                        className="w-full rounded-xl border bg-background shadow-lg md:col-span-3"
                                    />
                                </figure>
                            ))}
                        </div>
                    </section>

                    <section className="mx-auto grid w-full max-w-6xl gap-4 px-4 py-16 md:grid-cols-2 md:px-6">
                        <article className="rounded-2xl border p-6">
                            <Languages className="mb-3 size-6 text-primary" />
                            <h2 className="text-lg font-semibold">
                                {t('landing.bilingual.title')}
                            </h2>
                            <p className="mt-2 text-sm leading-6 text-muted-foreground">
                                {t('landing.bilingual.text')}
                            </p>
                        </article>
                        <article className="rounded-2xl border p-6">
                            <ShieldCheck className="mb-3 size-6 text-primary" />
                            <h2 className="text-lg font-semibold">
                                {t('landing.secure.title')}
                            </h2>
                            <p className="mt-2 text-sm leading-6 text-muted-foreground">
                                {t('landing.secure.text')}
                            </p>
                        </article>
                    </section>

                    {!auth.user && canRegister && (
                        <section className="mx-auto w-full max-w-6xl px-4 pb-20 md:px-6">
                            <div className="flex flex-col items-center gap-4 rounded-3xl bg-primary px-6 py-12 text-center text-primary-foreground">
                                <h2 className="text-2xl font-bold md:text-3xl">
                                    {t('landing.ctaTitle')}
                                </h2>
                                <p className="max-w-xl text-primary-foreground/80">
                                    {t('landing.ctaText')}
                                </p>
                                <Button size="lg" variant="secondary" asChild>
                                    <Link href={register()}>
                                        {t('landing.start')}
                                    </Link>
                                </Button>
                            </div>
                        </section>
                    )}
                </main>

                <SiteFooter />
            </div>
        </>
    );
}
