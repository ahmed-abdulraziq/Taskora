import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { Copy, ExternalLink, Plus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import { Empty, ErpPage, Pill } from '@/components/erp/bits';
import { JobFacts } from '@/components/hiring/bits';
import { JobDialog } from '@/components/hiring/job-dialog';
import { Button } from '@/components/ui/button';
import { index, show } from '@/routes/hiring';
import type { JobOpening, JobOptions } from '@/types';

/** The jobs the company is hiring for. */
export default function Hiring({
    jobs,
    options,
    page_url,
}: {
    jobs: JobOpening[];
    options: JobOptions;
    page_url: string;
}) {
    const { t } = useTranslation();
    const [adding, setAdding] = useState(false);

    setLayoutProps({
        breadcrumbs: [{ title: t('hiring.title'), href: index() }],
    });

    const copy = async () => {
        await navigator.clipboard.writeText(page_url);
        toast.success(t('forms.copied'));
    };

    return (
        <>
            <Head title={t('hiring.title')} />
            <ErpPage
                title={t('hiring.title')}
                description={t('hiring.description')}
                actions={
                    <>
                        {jobs.length > 0 && (
                            <>
                                <Button
                                    variant="outline"
                                    onClick={() => void copy()}
                                >
                                    <Copy />
                                    {t('hiring.copyPage')}
                                </Button>
                                <Button variant="outline" asChild>
                                    <a
                                        href={page_url}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <ExternalLink />
                                        {t('hiring.openPage')}
                                    </a>
                                </Button>
                            </>
                        )}
                        <Button onClick={() => setAdding(true)}>
                            <Plus />
                            {t('hiring.new')}
                        </Button>
                    </>
                }
            >
                {jobs.length === 0 ? (
                    <Empty
                        title={t('hiring.emptyTitle')}
                        text={t('hiring.emptyText')}
                    />
                ) : (
                    <ul className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        {jobs.map((job) => (
                            <li key={job.id}>
                                <Link
                                    href={show({ jobOpening: job.id })}
                                    className="grid h-full content-start gap-2 rounded-2xl border bg-card p-4 hover:bg-muted/40"
                                >
                                    <span className="flex items-start gap-2">
                                        <span
                                            className="me-auto font-medium"
                                            dir="auto"
                                        >
                                            {job.title}
                                        </span>
                                        <Pill
                                            tone={
                                                job.takes_applications
                                                    ? 'good'
                                                    : 'neutral'
                                            }
                                        >
                                            {t(
                                                job.takes_applications
                                                    ? 'hiring.states.open'
                                                    : 'hiring.states.closed',
                                            )}
                                        </Pill>
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        <JobFacts job={job} />
                                    </span>
                                    <span className="flex gap-3 text-sm">
                                        <span>
                                            {t('hiring.applied', {
                                                n: Object.values(
                                                    job.stages,
                                                ).reduce((a, b) => a + b, 0),
                                            })}
                                        </span>
                                        {job.stages.new > 0 && (
                                            <span className="font-medium text-primary">
                                                {t('hiring.newOnes', {
                                                    n: job.stages.new,
                                                })}
                                            </span>
                                        )}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </ErpPage>
            {adding && (
                <JobDialog
                    job={null}
                    options={options}
                    onClose={() => setAdding(false)}
                />
            )}
        </>
    );
}
