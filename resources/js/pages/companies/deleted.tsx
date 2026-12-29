import { Head, Link, router } from '@inertiajs/react';
import { Building2, RotateCcw } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useLocale } from '@/hooks/use-locale';
import { dashboard } from '@/routes';
import { restore } from '@/routes/companies';

type DeletedCompany = {
    id: number;
    name: string;
    slug: string;
    logo_url: string | null;
    deleted_at: string | null;
    purge_at: string | null;
};

const INTL_LOCALES = { ar: 'ar-EG', en: 'en-GB' } as const;
const DAY_MONTH: Intl.DateTimeFormatOptions = { day: 'numeric', month: 'long' };

/**
 * Companies the user deleted as an Owner and can still bring back (T-603).
 */
export default function DeletedCompanies({
    companies,
}: {
    companies: DeletedCompany[];
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const [restoring, setRestoring] = useState<number | null>(null);
    const format = (iso: string | null) =>
        iso
            ? new Intl.DateTimeFormat(INTL_LOCALES[locale], DAY_MONTH).format(
                  new Date(iso),
              )
            : '';

    const bringBack = (id: number) => {
        setRestoring(id);
        router.post(
            restore.url(id),
            {},
            { onFinish: () => setRestoring(null) },
        );
    };

    return (
        <>
            <Head title={t('deletedCompanies.title')} />

            <div className="grid gap-3">
                {companies.length === 0 && (
                    <p className="text-center text-sm text-muted-foreground">
                        {t('deletedCompanies.empty')}
                    </p>
                )}

                {companies.map((company) => (
                    <div
                        key={company.id}
                        className="flex items-center gap-3 rounded-xl border p-3"
                    >
                        {company.logo_url ? (
                            <img
                                src={company.logo_url}
                                alt=""
                                className="size-9 shrink-0 rounded-lg border object-contain"
                            />
                        ) : (
                            <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-accent">
                                <Building2 className="size-4" />
                            </span>
                        )}
                        <div className="grid flex-1 leading-tight">
                            <span className="text-sm font-medium">
                                {company.name}
                            </span>
                            <span className="text-xs text-muted-foreground">
                                {t('deletedCompanies.dates', {
                                    deleted: format(company.deleted_at),
                                    purge: format(company.purge_at),
                                })}
                            </span>
                        </div>
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={restoring !== null}
                            onClick={() => bringBack(company.id)}
                            data-test={`restore-${company.slug}`}
                        >
                            {restoring === company.id ? (
                                <Spinner />
                            ) : (
                                <RotateCcw />
                            )}
                            {t('deletedCompanies.restore')}
                        </Button>
                    </div>
                ))}

                <Button variant="ghost" className="mt-3" asChild>
                    <Link href={dashboard()}>{t('deletedCompanies.back')}</Link>
                </Button>
            </div>
        </>
    );
}

DeletedCompanies.layout = {
    title: 'deletedCompanies.title',
    description: 'deletedCompanies.description',
};
