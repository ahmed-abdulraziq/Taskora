import { Head, Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Empty, Facts, Pager, useErpFormat } from '@/components/erp/bits';
import { Budget, MarketSearch, Skills } from '@/components/market/bits';
import { MarketFrame } from '@/components/market/frame';
import { index } from '@/routes/freelance';
import { show } from '@/routes/freelance/projects';
import type { MarketProject, Paginated } from '@/types';

/** Work companies posted, open for offers. */
export default function FreelanceProjects({
    projects,
    filters,
}: {
    projects: Paginated<MarketProject>;
    filters: { q: string; specialty: string };
}) {
    const { t } = useTranslation();
    const { date } = useErpFormat();

    return (
        <>
            <Head title={t('market.projectsTitle')} />
            <MarketFrame>
                <div className="grid gap-1">
                    <h1 className="text-2xl font-semibold">
                        {t('market.projectsTitle')}
                    </h1>
                    <p className="text-muted-foreground">
                        {t('market.projectsText')}
                    </p>
                </div>
                <MarketSearch
                    url={index.url()}
                    filters={filters}
                    placeholder={t('market.searchProjects')}
                />
                {projects.data.length === 0 ? (
                    <Empty
                        title={t('market.noProjects')}
                        text={t('market.noProjectsText')}
                    />
                ) : (
                    <ul className="grid gap-3">
                        {projects.data.map((project) => (
                            <li
                                key={project.id}
                                className="relative grid gap-3 rounded-2xl border bg-card p-4 hover:border-primary"
                            >
                                <div className="flex flex-wrap items-start gap-x-4 gap-y-1">
                                    <h2
                                        className="me-auto min-w-0 font-semibold"
                                        dir="auto"
                                    >
                                        <Link
                                            href={show({ project: project.id })}
                                            className="after:absolute after:inset-0"
                                        >
                                            {project.title}
                                        </Link>
                                    </h2>
                                    <p className="text-sm font-medium">
                                        <Budget
                                            min={project.budget_min}
                                            max={project.budget_max}
                                            currency={project.currency}
                                        />
                                    </p>
                                </div>
                                <p
                                    className="line-clamp-2 text-sm text-muted-foreground"
                                    dir="auto"
                                >
                                    {project.description}
                                </p>
                                <Skills of={project.skills} />
                                <p className="text-xs text-muted-foreground">
                                    <Facts
                                        of={[
                                            project.company.name,
                                            t(
                                                `market.specialties.${project.specialty}`,
                                            ),
                                            t('market.inDays', {
                                                n: project.days,
                                            }),
                                            t('market.offersCount', {
                                                n: project.offers,
                                            }),
                                            t('market.until', {
                                                date: date(project.closes_on),
                                            }),
                                        ]}
                                    />
                                </p>
                            </li>
                        ))}
                    </ul>
                )}
                <Pager page={projects} />
            </MarketFrame>
        </>
    );
}
