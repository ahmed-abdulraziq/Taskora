import { Head, Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { JobFacts } from '@/components/hiring/bits';
import { PublicPage } from '@/components/public/public-page';
import type { PublicCompany } from '@/components/public/public-page';
import { show } from '@/routes/public-jobs';
import type { PublicJobSummary } from '@/types';

/** A company's jobs, as anyone sees them. */
export default function PublicJobs({
    slug,
    company,
    jobs,
}: {
    slug: string;
    company: PublicCompany;
    jobs: PublicJobSummary[];
}) {
    const { t } = useTranslation();
    const title = t('hiring.public.title', { company: company.name });

    return (
        <>
            <Head title={title} />
            <PublicPage company={company}>
                <h1 className="text-2xl font-semibold" dir="auto">
                    {title}
                </h1>
                {jobs.length === 0 ? (
                    <p className="rounded-2xl border bg-card p-8 text-center text-muted-foreground">
                        {t('hiring.public.none')}
                    </p>
                ) : (
                    <ul className="grid gap-3">
                        {jobs.map((job) => (
                            <li key={job.id}>
                                <Link
                                    href={show({ slug, job: job.id })}
                                    className="grid gap-1 rounded-2xl border bg-card p-4 hover:border-primary"
                                >
                                    <span className="font-medium" dir="auto">
                                        {job.title}
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        <JobFacts job={job} />
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </PublicPage>
        </>
    );
}
