import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { ExternalLink, Plus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Empty, ErpPage, Facts, useErpFormat } from '@/components/erp/bits';
import { AgreementPill, Budget } from '@/components/market/bits';
import { ProjectDialog } from '@/components/market/project-dialog';
import { ProjectPill } from '@/components/market/project-pill';
import { Button } from '@/components/ui/button';
import { index as people } from '@/routes/freelance/people';
import { index, show } from '@/routes/market';
import type { PostedProject } from '@/types';

/** The work a company posted for freelancers. */
export default function Market({
    posted,
    currency,
}: {
    posted: PostedProject[];
    currency: string;
}) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const [adding, setAdding] = useState(false);

    setLayoutProps({
        breadcrumbs: [{ title: t('market.title'), href: index() }],
    });

    return (
        <>
            <Head title={t('market.title')} />
            <ErpPage
                title={t('market.title')}
                description={t('market.companyText')}
                actions={
                    <>
                        <Button variant="outline" asChild>
                            <a
                                href={people.url()}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <ExternalLink />
                                {t('market.browsePeople')}
                            </a>
                        </Button>
                        <Button onClick={() => setAdding(true)}>
                            <Plus />
                            {t('market.newProject')}
                        </Button>
                    </>
                }
            >
                {posted.length === 0 ? (
                    <Empty
                        title={t('market.emptyTitle')}
                        text={t('market.emptyText')}
                    />
                ) : (
                    <ul className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        {posted.map((project) => (
                            <li key={project.id}>
                                <Link
                                    href={show({ marketProject: project.id })}
                                    className="grid h-full content-start gap-2 rounded-2xl border bg-card p-4 hover:bg-muted/40"
                                >
                                    <span className="flex items-start gap-2">
                                        <span
                                            className="me-auto font-medium"
                                            dir="auto"
                                        >
                                            {project.title}
                                        </span>
                                        {project.agreement ? (
                                            <AgreementPill
                                                status={
                                                    project.agreement.status
                                                }
                                            />
                                        ) : (
                                            <ProjectPill project={project} />
                                        )}
                                    </span>
                                    <span className="text-sm">
                                        <Budget
                                            min={project.budget_min}
                                            max={project.budget_max}
                                            currency={project.currency}
                                        />
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        <Facts
                                            of={
                                                project.agreement
                                                    ? [
                                                          project.agreement
                                                              .freelancer,
                                                          t('market.dueBy', {
                                                              date: date(
                                                                  project
                                                                      .agreement
                                                                      .due_on,
                                                              ),
                                                          }),
                                                      ]
                                                    : [
                                                          t(
                                                              'market.offersCount',
                                                              {
                                                                  n: project.offers,
                                                              },
                                                          ),
                                                          t('market.until', {
                                                              date: date(
                                                                  project.closes_on,
                                                              ),
                                                          }),
                                                      ]
                                            }
                                        />
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </ErpPage>
            {adding && (
                <ProjectDialog
                    project={null}
                    currency={currency}
                    onClose={() => setAdding(false)}
                />
            )}
        </>
    );
}
