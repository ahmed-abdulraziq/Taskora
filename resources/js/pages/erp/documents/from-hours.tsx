import { Head, Link, router, setLayoutProps, usePage } from '@inertiajs/react';
import { Info, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    Cell,
    DataTable,
    Empty,
    ErpPage,
    Facts,
    Field,
    Money,
    Panel,
    useErpFormat,
} from '@/components/erp/bits';
import { documentCrumbs } from '@/components/erp/crumbs';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatHours } from '@/lib/duration';
import { index as rates } from '@/routes/erp/rates';
import { build, builder } from '@/routes/erp/statements';
import type { Amount, ErpExpense, ErpProjectRef } from '@/types';

const GROUPS = ['project', 'person', 'task'] as const;

type Filters = {
    client_id: number | null;
    project_id: number | null;
    from: string | null;
    to: string;
    group_by: 'project' | 'person' | 'task';
};
type Props = {
    filters: Filters;
    clients: { id: number; name: string }[];
    projects: (ErpProjectRef & { client_id: number | null })[];
    currency: string;
    work: {
        groups: {
            key: string;
            project: ErpProjectRef;
            person: { id: number; name: string } | null;
            task: { id: number; reference: string; title: string } | null;
            rate: Amount | null;
            seconds: number;
            hours: string;
            amount: Amount;
        }[];
        expenses: ErpExpense[];
        waiting_seconds: number;
        seconds: number;
        amount: Amount;
        expenses_amount: Amount;
    } | null;
};

/**
 * A statement from the work itself: a client's approved billable hours
 * and expenses that aren't on a statement yet.
 */
export default function FromHours({
    filters,
    clients,
    projects,
    currency,
    work,
}: Props) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const errors = usePage().props.errors as Partial<Record<string, string>>;
    const [withExpenses, setWithExpenses] = useState(true);
    const [building, setBuilding] = useState(false);
    const unpriced = work?.groups.some((group) => group.rate === null);
    const nothing =
        !!work &&
        work.groups.length === 0 &&
        (work.expenses.length === 0 || !withExpenses);

    setLayoutProps({
        breadcrumbs: documentCrumbs('statement', {
            title: 'erp.statements.fromHours',
            href: builder(),
        }),
    });

    const query = (next: Partial<Filters>) =>
        Object.fromEntries(
            Object.entries({ ...filters, ...next }).filter(([, v]) => v),
        );
    const apply = (next: Partial<Filters>) =>
        router.get(builder.url(), query(next), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    const make = () =>
        router.post(
            build.url(),
            { ...query({}), include_expenses: withExpenses },
            {
                onStart: () => setBuilding(true),
                onFinish: () => setBuilding(false),
            },
        );

    return (
        <>
            <Head title={t('erp.statements.fromHours')} />
            <ErpPage
                title={t('erp.statements.fromHours')}
                description={t('erp.fromHours.description')}
            >
                <Panel>
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                        <Field
                            id="fh-client"
                            label={t('erp.document.client')}
                            error={errors.client_id}
                        >
                            <NativeSelect
                                id="fh-client"
                                value={filters.client_id ?? ''}
                                onChange={(e) =>
                                    apply({
                                        client_id: Number(e.target.value),
                                        project_id: null,
                                    })
                                }
                            >
                                <option value="">{t('erp.pick')}</option>
                                {clients.map((client) => (
                                    <option key={client.id} value={client.id}>
                                        {client.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Field
                            id="fh-project"
                            label={t('erp.document.project')}
                        >
                            <NativeSelect
                                id="fh-project"
                                disabled={!filters.client_id}
                                value={filters.project_id ?? ''}
                                onChange={(e) =>
                                    apply({
                                        project_id: Number(e.target.value),
                                    })
                                }
                            >
                                <option value="">
                                    {t('erp.fromHours.allProjects')}
                                </option>
                                {projects
                                    .filter(
                                        (project) =>
                                            project.client_id ===
                                            filters.client_id,
                                    )
                                    .map((project) => (
                                        <option
                                            key={project.id}
                                            value={project.id}
                                        >
                                            {project.name}
                                        </option>
                                    ))}
                            </NativeSelect>
                        </Field>
                        <Field
                            id="fh-from"
                            label={t('erp.profit.from')}
                            error={errors.from}
                        >
                            <Input
                                id="fh-from"
                                type="date"
                                value={filters.from ?? ''}
                                onChange={(e) =>
                                    apply({ from: e.target.value })
                                }
                            />
                        </Field>
                        <Field
                            id="fh-to"
                            label={t('erp.profit.to')}
                            error={errors.to}
                        >
                            <Input
                                id="fh-to"
                                type="date"
                                value={filters.to}
                                onChange={(e) => apply({ to: e.target.value })}
                            />
                        </Field>
                        <Field
                            id="fh-group"
                            label={t('erp.fromHours.groupBy')}
                            error={errors.group_by}
                        >
                            <NativeSelect
                                id="fh-group"
                                value={filters.group_by}
                                onChange={(e) =>
                                    apply({
                                        group_by: e.target
                                            .value as Filters['group_by'],
                                    })
                                }
                            >
                                {GROUPS.map((key) => (
                                    <option key={key} value={key}>
                                        {t(`erp.fromHours.groups.${key}`)}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    </div>
                </Panel>

                {!work && (
                    <Empty
                        title={t('erp.fromHours.pickTitle')}
                        text={t('erp.fromHours.pickText')}
                    />
                )}

                {work && (
                    <>
                        {work.waiting_seconds > 0 && (
                            <Note>
                                {t('erp.fromHours.waiting', {
                                    hours: formatHours(work.waiting_seconds),
                                })}
                            </Note>
                        )}
                        {unpriced && (
                            <Note warn>
                                {t('erp.fromHours.unpriced')}{' '}
                                <Link
                                    href={rates()}
                                    className="font-medium underline"
                                >
                                    {t('nav.erpRates')}
                                </Link>
                            </Note>
                        )}
                        {work.groups.length > 0 && (
                            <DataTable
                                head={[
                                    { label: t('erp.fromHours.work') },
                                    {
                                        label: t('erp.profit.hours'),
                                        numeric: true,
                                    },
                                    {
                                        label: t('erp.rates.perHour'),
                                        numeric: true,
                                    },
                                    {
                                        label: t('erp.document.amount'),
                                        numeric: true,
                                    },
                                ]}
                                foot={
                                    <tr>
                                        <Cell>{t('erp.document.total')}</Cell>
                                        <Cell numeric>
                                            {formatHours(work.seconds)}
                                        </Cell>
                                        <Cell />
                                        <Cell numeric>
                                            <Money
                                                amount={work.amount}
                                                currency={currency}
                                            />
                                        </Cell>
                                    </tr>
                                }
                            >
                                {work.groups.map((group) => (
                                    <tr key={group.key}>
                                        <Cell>
                                            <span
                                                className="font-medium"
                                                dir="auto"
                                            >
                                                {group.project.name}
                                            </span>
                                            {(group.person || group.task) && (
                                                <p
                                                    className="text-xs text-muted-foreground"
                                                    dir="auto"
                                                >
                                                    {group.person?.name ??
                                                        `${group.task?.reference} ${group.task?.title}`}
                                                </p>
                                            )}
                                        </Cell>
                                        <Cell numeric>
                                            {formatHours(group.seconds)}
                                        </Cell>
                                        <Cell numeric>
                                            {group.rate === null ? (
                                                <span className="text-amber-800 dark:text-amber-300">
                                                    {t('erp.fromHours.noRate')}
                                                </span>
                                            ) : (
                                                <Money
                                                    amount={group.rate}
                                                    currency={currency}
                                                />
                                            )}
                                        </Cell>
                                        <Cell numeric>
                                            <Money
                                                amount={group.amount}
                                                currency={currency}
                                            />
                                        </Cell>
                                    </tr>
                                ))}
                            </DataTable>
                        )}
                        {work.expenses.length > 0 && (
                            <Panel>
                                <div className="flex items-center gap-2.5">
                                    <Checkbox
                                        id="with-expenses"
                                        checked={withExpenses}
                                        onCheckedChange={(on) =>
                                            setWithExpenses(on === true)
                                        }
                                    />
                                    <Label
                                        htmlFor="with-expenses"
                                        className="me-auto"
                                    >
                                        {t('erp.fromHours.expenses', {
                                            n: work.expenses.length,
                                        })}
                                    </Label>
                                    <Money
                                        amount={work.expenses_amount}
                                        currency={currency}
                                        className="text-sm font-medium"
                                    />
                                </div>
                                <ul className="mt-2 divide-y text-sm">
                                    {work.expenses.map((expense) => (
                                        <li
                                            key={expense.id}
                                            className="flex justify-between gap-3 py-2 text-muted-foreground"
                                        >
                                            <span dir="auto">
                                                <Facts
                                                    of={[
                                                        expense.description ??
                                                            expense.vendor ??
                                                            t(
                                                                `erp.expenses.categories.${expense.category}`,
                                                            ),
                                                        date(expense.spent_on),
                                                    ]}
                                                />
                                            </span>
                                            <Money
                                                amount={expense.amount}
                                                currency={expense.currency}
                                            />
                                        </li>
                                    ))}
                                </ul>
                            </Panel>
                        )}
                        {nothing ? (
                            <Empty
                                title={t('erp.fromHours.nothingTitle')}
                                text={t('erp.fromHours.nothingText')}
                            />
                        ) : (
                            <div className="flex flex-wrap items-center gap-3">
                                <Button onClick={make} disabled={building}>
                                    {building && <Spinner />}
                                    {t('erp.fromHours.make')}
                                </Button>
                                <p className="text-sm text-muted-foreground">
                                    {t('erp.fromHours.makeHelp')}
                                </p>
                            </div>
                        )}
                        <InputError message={errors.document} />
                    </>
                )}
            </ErpPage>
        </>
    );
}

function Note({
    warn = false,
    children,
}: {
    warn?: boolean;
    children: React.ReactNode;
}) {
    const Icon = warn ? TriangleAlert : Info;

    return (
        <p
            className={`flex items-start gap-2 rounded-xl px-3 py-2 text-sm ${warn ? 'bg-amber-500/15 text-amber-900 dark:text-amber-200' : 'bg-muted/60 text-muted-foreground'}`}
        >
            <Icon className="mt-0.5 size-4 shrink-0" />
            <span>{children}</span>
        </p>
    );
}
