import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { SiteFooter, SiteHeader } from '@/components/site/site-chrome';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn, toUrl } from '@/lib/utils';
import { index, my } from '@/routes/freelance';
import { index as people } from '@/routes/freelance/people';

/**
 * The marketplace's frame, for visitors and freelancers: they may be in
 * no company, so there's no company menu.
 */
export function MarketFrame({ children }: { children: ReactNode }) {
    const { t } = useTranslation();
    const { auth } = usePage().props;
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const inPeople = isCurrentOrParentUrl(people());
    const inMine = isCurrentOrParentUrl(my());
    const tabs = [
        {
            title: t('market.projects'),
            href: index(),
            active: !inPeople && !inMine,
        },
        { title: t('market.people'), href: people(), active: inPeople },
        {
            title: t(auth.user ? 'market.mine' : 'market.join'),
            href: my(),
            active: inMine,
        },
    ];

    return (
        <div className="flex min-h-svh flex-col bg-muted/40">
            <SiteHeader />
            <nav
                className="border-b bg-background"
                aria-label={t('market.title')}
            >
                <div className="mx-auto flex w-full max-w-6xl gap-1 overflow-x-auto px-4 md:px-6">
                    {tabs.map((tab) => (
                        <Link
                            key={toUrl(tab.href)}
                            href={tab.href}
                            aria-current={tab.active ? 'page' : undefined}
                            className={cn(
                                'border-b-2 px-3 py-2.5 text-sm font-medium whitespace-nowrap',
                                tab.active
                                    ? 'border-primary'
                                    : 'border-transparent text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {tab.title}
                        </Link>
                    ))}
                </div>
            </nav>
            <main className="mx-auto grid w-full max-w-6xl flex-1 content-start gap-5 px-4 py-6 md:px-6 md:py-8">
                {children}
            </main>
            <p className="mx-auto w-full max-w-6xl px-4 pb-6 text-xs text-muted-foreground md:px-6">
                {t('market.notice')}
            </p>
            <SiteFooter />
        </div>
    );
}
