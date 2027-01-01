import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import AppLogo from '@/components/app-logo';
import { LanguageSwitcher } from '@/components/language-switcher';
import { cn } from '@/lib/utils';
import { home } from '@/routes';

export type PublicCompany = { name: string; logo_url: string | null };

/**
 * A company's page for people outside it: its name and logo, the
 * language, and who runs the page. Inside the company's own site only
 * the content shows.
 */
export function PublicPage({
    company,
    embedded = false,
    children,
}: {
    company: PublicCompany;
    embedded?: boolean;
    children: ReactNode;
}) {
    const { t } = useTranslation();

    if (embedded) {
        return <div className="p-1">{children}</div>;
    }

    return (
        <div className="flex min-h-svh flex-col bg-muted/40">
            <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-5 p-4 md:p-10">
                <header className="flex items-center gap-3">
                    {company.logo_url ? (
                        <img
                            src={company.logo_url}
                            alt=""
                            className="size-10 rounded-lg object-cover"
                        />
                    ) : (
                        <span
                            className="flex size-10 items-center justify-center rounded-lg bg-primary text-lg font-semibold text-primary-foreground"
                            aria-hidden
                        >
                            {company.name.slice(0, 1)}
                        </span>
                    )}
                    <p className="me-auto min-w-0 font-semibold" dir="auto">
                        {company.name}
                    </p>
                    <LanguageSwitcher variant="ghost" />
                </header>
                <main className="grid gap-5">{children}</main>
            </div>
            <footer className="flex items-center justify-center gap-2 p-6 text-xs text-muted-foreground">
                {t('publicPage.poweredBy')}
                <Link
                    href={home()}
                    className={cn('flex items-center gap-1.5')}
                    aria-label={t('app.name')}
                >
                    <AppLogo />
                </Link>
            </footer>
        </div>
    );
}

/** A field only robots fill in. */
export function SpamTrap({
    value,
    onChange,
}: {
    value: string;
    onChange: (value: string) => void;
}) {
    return (
        <div
            aria-hidden
            className="absolute size-px overflow-hidden [clip-path:inset(50%)]"
        >
            <input
                type="text"
                name="website"
                tabIndex={-1}
                autoComplete="off"
                value={value}
                onChange={(e) => onChange(e.target.value)}
            />
        </div>
    );
}
