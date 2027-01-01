import { Head } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import {
    Cell,
    DataTable,
    Facts,
    Money,
    Pill,
    StatePill,
    useErpFormat,
} from '@/components/erp/bits';
import { PublicPage } from '@/components/public/public-page';
import type { PublicCompany } from '@/components/public/public-page';
import type { Amount, ErpDocumentState } from '@/types';

type Document = {
    type: 'quote' | 'statement';
    state: ErpDocumentState;
    number: string;
    title: string | null;
    currency: string;
    issued_on: string;
    due_on: string | null;
    total: Amount;
    balance: Amount;
    url: string;
};

type Props = {
    company: PublicCompany;
    page: {
        client: string;
        projects: {
            name: string;
            status: 'active' | 'on_hold' | 'done';
            progress: number;
            starts_on: string | null;
            due_on: string | null;
            milestones: { name: string; due_on: string; progress: number }[];
        }[];
        money: {
            currency: string;
            owed: Amount;
            late: Amount;
            quotes: Document[];
            statements: Document[];
        } | null;
    };
};

const SUMS = ['owed', 'late'] as const;
const KINDS = ['statements', 'quotes'] as const;
const TONES = { active: 'info', on_hold: 'warn', done: 'good' } as const;

/** What a client sees from their link: their projects and documents. */
export default function SharedClientPage({ company, page }: Props) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const { money, projects } = page;
    const waiting = money?.quotes.filter((q) => q.state === 'issued') ?? [];

    return (
        <>
            <Head title={`${page.client} - ${company.name}`}>
                <meta name="robots" content="noindex" />
            </Head>
            <PublicPage company={company}>
                <h1 className="text-2xl font-semibold" dir="auto">
                    {page.client}
                </h1>

                {waiting.length > 0 && (
                    <section className="grid gap-2 rounded-2xl border border-primary/40 bg-card p-4">
                        <h2 className="font-semibold">
                            {t('clients.shared.waiting')}
                        </h2>
                        <ul className="grid gap-2 text-sm">
                            {waiting.map((quote) => (
                                <li key={quote.url}>
                                    <a
                                        href={quote.url}
                                        className="flex flex-wrap items-center gap-2 hover:underline"
                                    >
                                        <span className="me-auto font-medium">
                                            <Facts
                                                of={[quote.number, quote.title]}
                                            />
                                        </span>
                                        <Money
                                            amount={quote.total}
                                            currency={quote.currency}
                                        />
                                    </a>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {money && (
                    <dl className="grid grid-cols-2 gap-3">
                        {SUMS.map((key) => (
                            <div
                                key={key}
                                className="grid gap-1 rounded-2xl border bg-card p-4"
                            >
                                <dt className="text-sm text-muted-foreground">
                                    {t(`clients.shared.${key}`)}
                                </dt>
                                <dd className="text-xl font-semibold">
                                    <Money
                                        amount={money[key]}
                                        currency={money.currency}
                                    />
                                </dd>
                            </div>
                        ))}
                    </dl>
                )}

                <h2 className="text-lg font-semibold">
                    {t('clients.shared.projects')}
                </h2>
                {projects.length === 0 && (
                    <p className="rounded-2xl border bg-card p-6 text-center text-sm text-muted-foreground">
                        {t('clients.shared.noProjects')}
                    </p>
                )}
                {projects.map((project, i) => (
                    <section
                        key={i}
                        className="grid gap-3 rounded-2xl border bg-card p-4 sm:p-5"
                    >
                        <div className="flex flex-wrap items-center gap-2">
                            <h3 className="me-auto font-semibold" dir="auto">
                                {project.name}
                            </h3>
                            <Pill tone={TONES[project.status]}>
                                {t(`clients.shared.statuses.${project.status}`)}
                            </Pill>
                        </div>
                        <Progress
                            value={project.progress}
                            label={project.name}
                        />
                        <p className="text-sm text-muted-foreground">
                            <Facts
                                of={[
                                    project.starts_on &&
                                        t('clients.shared.starts', {
                                            date: date(project.starts_on),
                                        }),
                                    project.due_on &&
                                        t('clients.shared.due', {
                                            date: date(project.due_on),
                                        }),
                                ]}
                            />
                        </p>
                        {project.milestones.length > 0 && (
                            <ul className="grid gap-3 border-t pt-3 text-sm">
                                {project.milestones.map((milestone, j) => (
                                    <li key={j} className="grid gap-1.5">
                                        <span className="flex flex-wrap gap-2">
                                            <span
                                                className="me-auto"
                                                dir="auto"
                                            >
                                                {milestone.name}
                                            </span>
                                            <span className="text-muted-foreground">
                                                {date(milestone.due_on)}
                                            </span>
                                        </span>
                                        <Progress
                                            value={milestone.progress}
                                            label={milestone.name}
                                        />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                ))}

                {money &&
                    KINDS.map(
                        (kind) =>
                            money[kind].length > 0 && (
                                <section key={kind} className="grid gap-3">
                                    <h2 className="text-lg font-semibold">
                                        {t(`clients.shared.${kind}`)}
                                    </h2>
                                    <Documents documents={money[kind]} />
                                </section>
                            ),
                    )}
            </PublicPage>
        </>
    );
}

function Documents({ documents }: { documents: Document[] }) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const statements = documents[0].type === 'statement';

    return (
        <DataTable
            head={[
                { label: t('clients.shared.number') },
                { label: t('clients.shared.state') },
                {
                    label: t(
                        statements
                            ? 'clients.shared.dueOn'
                            : 'clients.shared.validUntil',
                    ),
                },
                { label: t('clients.shared.total'), numeric: true },
                ...(statements
                    ? [{ label: t('clients.shared.left'), numeric: true }]
                    : []),
            ]}
        >
            {documents.map((document) => (
                <tr key={document.url} className="hover:bg-muted/40">
                    <Cell className="min-w-36">
                        <a
                            href={document.url}
                            className="font-medium text-primary hover:underline"
                        >
                            <bdi>{document.number}</bdi>
                        </a>
                        <p className="text-xs text-muted-foreground">
                            <Facts
                                of={[document.title, date(document.issued_on)]}
                            />
                        </p>
                    </Cell>
                    <Cell>
                        <StatePill state={document.state} />
                    </Cell>
                    <Cell className="whitespace-nowrap">
                        {document.due_on ? date(document.due_on) : '—'}
                    </Cell>
                    <Cell numeric>
                        <Money
                            amount={document.total}
                            currency={document.currency}
                        />
                    </Cell>
                    {statements && (
                        <Cell numeric>
                            <Money
                                amount={document.balance}
                                currency={document.currency}
                            />
                        </Cell>
                    )}
                </tr>
            ))}
        </DataTable>
    );
}

function Progress({ value, label }: { value: number; label: string }) {
    return (
        <div className="flex items-center gap-3">
            <div
                role="progressbar"
                aria-label={label}
                aria-valuenow={value}
                aria-valuemin={0}
                aria-valuemax={100}
                className="h-2 flex-1 overflow-hidden rounded-full bg-muted"
            >
                <div
                    className="h-full rounded-full bg-primary"
                    style={{ width: `${value}%` }}
                />
            </div>
            <span className="w-10 text-end text-sm tabular-nums" dir="ltr">
                {`${value}%`}
            </span>
        </div>
    );
}
