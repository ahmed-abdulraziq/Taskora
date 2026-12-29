import { Head } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { SiteFooter, SiteHeader } from '@/components/site/site-chrome';

type Props = {
    page: 'terms' | 'privacy';
    html: string;
    version: string;
};

/**
 * The terms of service or the privacy policy (T-602), from our own files
 * in resources/legal, rendered on the server.
 */
export default function LegalPage({ page, html }: Props) {
    const { t } = useTranslation();

    return (
        <>
            <Head title={t(`legal.${page}`)} />
            <div className="flex min-h-svh flex-col bg-background">
                <SiteHeader />
                <main className="mx-auto w-full max-w-3xl flex-1 px-4 py-10 md:px-6 md:py-14">
                    <article
                        className="grid gap-4 leading-7 text-foreground/90 [&_a]:text-primary [&_a]:underline [&_em]:text-sm [&_em]:text-muted-foreground [&_h1]:mb-2 [&_h1]:text-3xl [&_h1]:font-bold [&_h1]:text-foreground [&_h2]:mt-6 [&_h2]:text-xl [&_h2]:font-semibold [&_h2]:text-foreground [&_li]:ms-5 [&_li]:list-disc [&_li]:ps-1 [&_strong]:text-foreground [&_ul]:grid [&_ul]:gap-1.5"
                        dangerouslySetInnerHTML={{ __html: html }}
                    />
                </main>
                <SiteFooter />
            </div>
        </>
    );
}
