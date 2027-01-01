import { Link } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import { useTranslation } from 'react-i18next';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn, toUrl } from '@/lib/utils';
import { log, overview } from '@/routes/platform';
import { index as companies } from '@/routes/platform/companies';
import { index as market } from '@/routes/platform/market';
import { index as users } from '@/routes/platform/users';

const NAV = [
    { title: 'platform.nav.overview', href: overview(), exact: true },
    { title: 'platform.nav.companies', href: companies(), exact: false },
    { title: 'platform.nav.users', href: users(), exact: false },
    { title: 'platform.nav.market', href: market(), exact: false },
    { title: 'platform.nav.log', href: log(), exact: false },
] as const;

/**
 * The platform admin panel's frame (T-605): its title and its sections.
 */
export default function PlatformLayout({ children }: PropsWithChildren) {
    const { t } = useTranslation();
    const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();

    return (
        <div className="flex flex-col gap-6 p-4 md:p-6">
            <Heading
                title={t('platform.title')}
                description={t('platform.description')}
            />

            <nav
                className="-mt-2 flex flex-wrap gap-1 border-b pb-2"
                aria-label={t('platform.title')}
            >
                {NAV.map((item) => {
                    const active = item.exact
                        ? isCurrentUrl(item.href)
                        : isCurrentOrParentUrl(item.href);

                    return (
                        <Button
                            key={toUrl(item.href)}
                            size="sm"
                            variant="ghost"
                            asChild
                            className={cn({ 'bg-muted': active })}
                        >
                            <Link href={item.href}>{t(item.title)}</Link>
                        </Button>
                    );
                })}
            </nav>

            {children}
        </div>
    );
}
