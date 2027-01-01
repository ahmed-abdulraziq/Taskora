import { Head, Link, router, setLayoutProps } from '@inertiajs/react';
import { Copy, ExternalLink, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import {
    Cell,
    DataTable,
    Empty,
    ErpPage,
    Pager,
    Pill,
    useErpFormat,
} from '@/components/erp/bits';
import { confirmDelete } from '@/components/erp/dialogs';
import {
    HIRING_STAGES,
    HiringStagePill,
    JobFacts,
} from '@/components/hiring/bits';
import { JobDialog } from '@/components/hiring/job-dialog';
import { Button } from '@/components/ui/button';
import { destroy, index, show } from '@/routes/hiring';
import { show as showApplication } from '@/routes/hiring/applications';
import type {
    HiringStage,
    JobApplicant,
    JobOpening,
    JobOptions,
    Paginated,
} from '@/types';

type Props = {
    job: JobOpening;
    stage: HiringStage | null;
    applications: Paginated<JobApplicant>;
    options: JobOptions;
};

/** One job, and who applied to it. */
export default function ShowJob({ job, stage, applications, options }: Props) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const [editing, setEditing] = useState(false);
    const all = Object.values(job.stages).reduce((a, b) => a + b, 0);

    setLayoutProps({
        breadcrumbs: [
            { title: t('hiring.title'), href: index() },
            { title: job.title, href: show({ jobOpening: job.id }) },
        ],
    });

    const filter = (next: HiringStage | null) =>
        router.get(
            show.url(
                { jobOpening: job.id },
                { query: next ? { stage: next } : {} },
            ),
            {},
            { preserveScroll: true, preserveState: true },
        );

    return (
        <>
            <Head title={job.title} />
            <ErpPage
                title={job.title}
                description={
                    <span className="flex flex-wrap items-center gap-2">
                        <Pill
                            tone={job.takes_applications ? 'good' : 'neutral'}
                        >
                            {t(
                                job.takes_applications
                                    ? 'hiring.states.open'
                                    : 'hiring.states.closed',
                            )}
                        </Pill>
                        <JobFacts job={job} />
                    </span>
                }
                actions={
                    <>
                        <Button
                            onClick={() =>
                                void navigator.clipboard
                                    .writeText(job.url)
                                    .then(() =>
                                        toast.success(t('forms.copied')),
                                    )
                            }
                        >
                            <Copy />
                            {t('hiring.copyLink')}
                        </Button>
                        <Button variant="outline" asChild>
                            <a href={job.url} target="_blank" rel="noreferrer">
                                <ExternalLink />
                                {t('hiring.openJob')}
                            </a>
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() => setEditing(true)}
                        >
                            <Pencil />
                            {t('hiring.edit')}
                        </Button>
                        <Button
                            variant="ghost"
                            className="text-destructive"
                            onClick={() =>
                                confirmDelete(
                                    t('hiring.confirmDelete'),
                                    destroy.url({ jobOpening: job.id }),
                                )
                            }
                        >
                            <Trash2 />
                            {t('forms.delete')}
                        </Button>
                    </>
                }
            >
                <div className="flex flex-wrap gap-2">
                    {[null, ...HIRING_STAGES].map((value) => (
                        <Button
                            key={value ?? 'all'}
                            size="sm"
                            variant={stage === value ? 'secondary' : 'outline'}
                            aria-pressed={stage === value}
                            onClick={() => filter(value)}
                        >
                            {value
                                ? t(`hiring.stages.${value}`)
                                : t('hiring.all')}
                            <span className="text-muted-foreground tabular-nums">
                                {value ? job.stages[value] : all}
                            </span>
                        </Button>
                    ))}
                </div>
                {applications.data.length === 0 ? (
                    <Empty
                        title={t(
                            stage ? 'hiring.noneAtStage' : 'hiring.noneYet',
                        )}
                        text={stage ? undefined : t('hiring.noneYetText')}
                    />
                ) : (
                    <DataTable
                        head={[
                            { label: t('hiring.applicant') },
                            { label: t('hiring.phone') },
                            { label: t('hiring.appliedOn') },
                            { label: t('hiring.stage') },
                        ]}
                    >
                        {applications.data.map((applicant) => (
                            <tr
                                key={applicant.id}
                                className="hover:bg-muted/40"
                            >
                                <Cell className="min-w-40">
                                    <Link
                                        href={showApplication({
                                            jobOpening: job.id,
                                            application: applicant.id,
                                        })}
                                        className="font-medium hover:underline"
                                        dir="auto"
                                    >
                                        {applicant.name}
                                    </Link>
                                    <p className="text-xs text-muted-foreground">
                                        <bdi>{applicant.email}</bdi>
                                    </p>
                                </Cell>
                                <Cell className="whitespace-nowrap">
                                    <bdi dir="ltr">{applicant.phone}</bdi>
                                </Cell>
                                <Cell className="whitespace-nowrap">
                                    {date(applicant.created_at)}
                                </Cell>
                                <Cell>
                                    <HiringStagePill stage={applicant.stage} />
                                </Cell>
                            </tr>
                        ))}
                    </DataTable>
                )}
                <Pager page={applications} />
            </ErpPage>
            {editing && (
                <JobDialog
                    job={job}
                    options={options}
                    onClose={() => setEditing(false)}
                />
            )}
        </>
    );
}
