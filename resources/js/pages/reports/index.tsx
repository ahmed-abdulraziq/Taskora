import { Head, Link, router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Download, FileText } from 'lucide-react';
import { useMemo, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { NativeSelect } from '@/components/native-select';
import {
    ColorDot,
    PersonAvatar,
    ProgressBar,
    useFormatDate,
} from '@/components/projects/bits';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatHours } from '@/lib/duration';
import { cn } from '@/lib/utils';
import { dashboard as companyDashboard } from '@/routes/company';
import { show as projectPage } from '@/routes/projects';
import { exportMethod, index } from '@/routes/reports';
import type {
    ClientReportRow,
    CompanyReport,
    DepartmentReportRow,
    MemberReportRow,
    ProjectReportRow,
    ReportTab,
} from '@/types';

type Props = {
    tab: ReportTab;
    report: CompanyReport;
};

const TABS: ReportTab[] = ['projects', 'members', 'departments', 'clients'];
const KEEP = { preserveState: true, preserveScroll: true, replace: true };

type Column<Row> = {
    key: string;
    label: string;
    numeric?: boolean;
    value: (row: Row) => number | string | null;
    cell: (row: Row) => ReactNode;
};

/**
 * The Reports page (T-507, T-511): progress, overdue tasks and hours for
 * every project, person and department in a period, with a PDF of the
 * whole report and a CSV of the table on screen. Owners and Admins see
 * the company, Managers their departments.
 */
export default function Reports({ tab: initialTab, report }: Props) {
    const { t } = useTranslation();
    const [tab, setTab] = useState<ReportTab>(initialTab);
    const [form, setForm] = useState({
        from: report.filters.from,
        to: report.filters.to,
        department_id: report.filters.department_id
            ? String(report.filters.department_id)
            : '',
    });
    const filters = {
        from: report.filters.from,
        to: report.filters.to,
        ...(report.filters.department_id
            ? { department_id: String(report.filters.department_id) }
            : {}),
    };
    const counts: Record<ReportTab, number> = {
        projects: report.projects.length,
        members: report.members.length,
        departments: report.departments.length,
        clients: report.clients.length,
    };

    const apply = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            index.url(undefined, {
                query: {
                    from: form.from,
                    to: form.to,
                    tab,
                    ...(form.department_id
                        ? { department_id: form.department_id }
                        : {}),
                },
            }),
            {},
            { preserveScroll: true },
        );
    };

    const pick = (next: ReportTab) => {
        setTab(next);
        router.get(
            index.url(undefined, { query: { ...filters, tab: next } }),
            {},
            { ...KEEP, only: ['tab'] },
        );
    };

    return (
        <>
            <Head title={t('reports.title')} />
            <div className="flex flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-wrap items-start gap-3">
                    <div className="me-auto space-y-1">
                        <h1 className="text-2xl font-semibold">
                            {t('reports.title')}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {t('reports.intro')}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" asChild>
                            <a
                                href={exportMethod.url(undefined, {
                                    query: { ...filters, tab, format: 'pdf' },
                                })}
                                title={t('reports.pdfHint')}
                            >
                                <FileText className="size-4" />
                                {t('reports.downloadPdf')}
                            </a>
                        </Button>
                        <Button variant="outline" asChild>
                            <a
                                href={exportMethod.url(undefined, {
                                    query: { ...filters, tab, format: 'csv' },
                                })}
                                title={t('reports.pdfHint')}
                            >
                                <Download className="size-4" />
                                {t('reports.downloadCsv')}
                            </a>
                        </Button>
                    </div>
                </div>

                <form
                    onSubmit={apply}
                    className="flex flex-wrap items-end gap-3 rounded-2xl border bg-card p-4"
                >
                    <div className="grid gap-1.5">
                        <Label htmlFor="report-from">{t('reports.from')}</Label>
                        <Input
                            id="report-from"
                            type="date"
                            value={form.from}
                            onChange={(e) =>
                                setForm({ ...form, from: e.target.value })
                            }
                        />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="report-to">{t('reports.to')}</Label>
                        <Input
                            id="report-to"
                            type="date"
                            value={form.to}
                            onChange={(e) =>
                                setForm({ ...form, to: e.target.value })
                            }
                        />
                    </div>
                    {report.scope.departments.length > 0 && (
                        <div className="grid gap-1.5">
                            <Label htmlFor="report-department">
                                {t('reports.department')}
                            </Label>
                            <NativeSelect
                                id="report-department"
                                value={form.department_id}
                                onChange={(e) =>
                                    setForm({
                                        ...form,
                                        department_id: e.target.value,
                                    })
                                }
                            >
                                <option value="">
                                    {t('reports.allDepartments')}
                                </option>
                                {report.scope.departments.map((d) => (
                                    <option key={d.id} value={d.id}>
                                        {d.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    )}
                    <Button type="submit">{t('reports.apply')}</Button>
                </form>

                {!report.scope.company && (
                    <p className="rounded-lg bg-muted px-3 py-2 text-sm text-muted-foreground">
                        {t('reports.managerNote')}
                    </p>
                )}

                <Summary report={report} />

                <section className="rounded-2xl border bg-card">
                    <div
                        className="flex flex-wrap gap-1 border-b p-2 text-sm"
                        role="tablist"
                    >
                        {TABS.map((key) => (
                            <button
                                key={key}
                                type="button"
                                role="tab"
                                aria-selected={tab === key}
                                onClick={() => pick(key)}
                                className={cn(
                                    'flex items-center gap-1.5 rounded-md px-3 py-1.5',
                                    tab === key
                                        ? 'bg-muted font-medium'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {t(`reports.tabs.${key}`)}
                                <span className="text-xs text-muted-foreground tabular-nums">
                                    {counts[key]}
                                </span>
                            </button>
                        ))}
                    </div>
                    <div role="tabpanel">
                        {tab === 'projects' && (
                            <ProjectsTable rows={report.projects} />
                        )}
                        {tab === 'members' && (
                            <MembersTable rows={report.members} />
                        )}
                        {tab === 'departments' && (
                            <DepartmentsTable rows={report.departments} />
                        )}
                        {tab === 'clients' && (
                            <ClientsTable rows={report.clients} />
                        )}
                    </div>
                </section>
            </div>
        </>
    );
}

function Summary({ report }: { report: CompanyReport }) {
    const { t } = useTranslation();
    const s = report.summary;
    const tiles = [
        { key: 'hours', value: formatHours(s.seconds) },
        { key: 'billable', value: formatHours(s.billable_seconds) },
        {
            key: 'utilization',
            value: percent(s.utilization),
            hint: t('reports.summary.utilizationHint'),
        },
        { key: 'completed', value: String(s.completed) },
        {
            key: 'overdue',
            value: String(s.overdue),
            hint: t('reports.summary.overdueHint'),
        },
    ];

    return (
        <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
            {tiles.map((tile) => (
                <div key={tile.key} className="rounded-2xl border bg-card p-4">
                    <span className="text-sm text-muted-foreground">
                        {t(`reports.summary.${tile.key}`)}
                    </span>
                    <p
                        className="text-3xl font-semibold tabular-nums"
                        dir="ltr"
                    >
                        <span className="inline-block">{tile.value}</span>
                    </p>
                    {tile.hint && (
                        <span className="text-xs text-muted-foreground">
                            {tile.hint}
                        </span>
                    )}
                </div>
            ))}
        </div>
    );
}

function percent(value: number | null): string {
    return value === null ? '—' : `${value}%`;
}

function Count({ value, late = false }: { value: number; late?: boolean }) {
    return (
        <span
            className={cn(
                late &&
                    value > 0 &&
                    'font-medium text-red-600 dark:text-red-400',
                !late && value === 0 && 'text-muted-foreground',
            )}
        >
            {value}
        </span>
    );
}

function Utilization({ value }: { value: number | null }) {
    const { t } = useTranslation();

    if (value === null) {
        return <span className="text-muted-foreground">—</span>;
    }

    return (
        <div className="flex items-center justify-end gap-2">
            <div
                role="meter"
                aria-valuemin={0}
                aria-valuemax={100}
                aria-valuenow={value}
                aria-label={t('reports.columns.utilization')}
                className="h-1.5 w-16 overflow-hidden rounded-full bg-muted"
            >
                <div
                    className="h-full rounded-full bg-primary"
                    style={{ width: `${Math.min(100, value)}%` }}
                />
            </div>
            <span className="w-10 text-end tabular-nums" dir="ltr">
                {value}%
            </span>
        </div>
    );
}

function ProjectsTable({ rows }: { rows: ProjectReportRow[] }) {
    const { t } = useTranslation();
    const formatDate = useFormatDate();
    const columns: Column<ProjectReportRow>[] = [
        {
            key: 'project',
            label: t('reports.columns.project'),
            value: (r) => r.project.name,
            cell: (r) => (
                <Link
                    href={projectPage.url({ project: r.project.key })}
                    className="flex min-w-0 items-center gap-2 hover:underline"
                >
                    <ColorDot color={r.project.color} />
                    <span className="shrink-0 text-xs text-muted-foreground">
                        {r.project.key}
                    </span>
                    <span className="truncate">{r.project.name}</span>
                </Link>
            ),
        },
        {
            key: 'status',
            label: t('reports.columns.status'),
            value: (r) => r.status,
            cell: (r) => (
                <span className="rounded-full bg-muted px-2 py-0.5 text-xs">
                    {t(`projects.statuses.${r.status}`)}
                </span>
            ),
        },
        {
            key: 'progress',
            label: t('reports.columns.progress'),
            numeric: true,
            value: (r) => r.progress,
            cell: (r) => (
                <ProgressBar
                    value={r.progress}
                    color={r.project.color}
                    className="min-w-28"
                />
            ),
        },
        ...counts<ProjectReportRow>(t),
        ...hours<ProjectReportRow>(t),
        {
            key: 'due',
            label: t('reports.columns.due'),
            numeric: true,
            value: (r) => r.due_on,
            cell: (r) =>
                r.due_on ? (
                    formatDate(r.due_on)
                ) : (
                    <span className="text-muted-foreground">—</span>
                ),
        },
    ];

    return (
        <ReportTable
            rows={rows}
            columns={columns}
            rowKey={(r) => r.project.id}
        />
    );
}

function MembersTable({ rows }: { rows: MemberReportRow[] }) {
    const { t } = useTranslation();
    const columns: Column<MemberReportRow>[] = [
        {
            key: 'member',
            label: t('reports.columns.member'),
            value: (r) => r.user.name,
            cell: (r) => (
                <span className="flex min-w-0 items-center gap-2">
                    <PersonAvatar person={r.user} />
                    <span className="grid min-w-0">
                        <span className="truncate">{r.user.name}</span>
                        {r.job_title && (
                            <span className="truncate text-xs text-muted-foreground">
                                {r.job_title}
                            </span>
                        )}
                    </span>
                </span>
            ),
        },
        {
            key: 'department',
            label: t('reports.columns.department'),
            value: (r) => r.department?.name ?? null,
            cell: (r) =>
                r.department?.name ?? (
                    <span className="text-muted-foreground">—</span>
                ),
        },
        ...hours<MemberReportRow>(t, true),
        ...utilization<MemberReportRow>(t),
        ...counts<MemberReportRow>(t),
    ];

    return (
        <ReportTable rows={rows} columns={columns} rowKey={(r) => r.user.id} />
    );
}

function DepartmentsTable({ rows }: { rows: DepartmentReportRow[] }) {
    const { t } = useTranslation();
    const columns: Column<DepartmentReportRow>[] = [
        {
            key: 'department',
            label: t('reports.columns.department'),
            value: (r) => r.department?.name ?? null,
            cell: (r) =>
                r.department?.name ?? (
                    <span className="text-muted-foreground">
                        {t('reports.noDepartment')}
                    </span>
                ),
        },
        {
            key: 'people',
            label: t('reports.columns.people'),
            numeric: true,
            value: (r) => r.members,
            cell: (r) => r.members,
        },
        ...hours<DepartmentReportRow>(t, true),
        ...utilization<DepartmentReportRow>(t),
        ...counts<DepartmentReportRow>(t),
    ];

    return (
        <ReportTable
            rows={rows}
            columns={columns}
            rowKey={(r) => r.department?.id ?? 0}
        />
    );
}

function ClientsTable({ rows }: { rows: ClientReportRow[] }) {
    const { t } = useTranslation();
    const columns: Column<ClientReportRow>[] = [
        {
            key: 'client',
            label: t('reports.columns.client'),
            value: (r) => r.client?.name ?? null,
            cell: (r) => (
                <div className="grid min-w-0 gap-1">
                    <span
                        className={cn(
                            'font-medium',
                            !r.client && 'text-muted-foreground',
                        )}
                    >
                        {r.client?.name ?? t('reports.noClient')}
                    </span>
                    <ul className="grid gap-0.5 text-xs text-muted-foreground">
                        {r.projects.map((p) => (
                            <li
                                key={p.id}
                                className="flex items-center gap-1.5"
                            >
                                <ColorDot color={p.color} />
                                <Link
                                    href={projectPage.url({ project: p.key })}
                                    className="truncate hover:underline"
                                >
                                    {p.name}
                                </Link>
                                <span className="tabular-nums" dir="ltr">
                                    {formatHours(p.seconds)}
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>
            ),
        },
        ...hours<ClientReportRow>(t),
        {
            key: 'non_billable',
            label: t('reports.columns.nonBillable'),
            numeric: true,
            value: (r) => r.non_billable_seconds,
            cell: (r) => formatHours(r.non_billable_seconds),
        },
    ];

    return (
        <ReportTable
            rows={rows}
            columns={columns}
            rowKey={(r) => r.client?.id ?? 0}
        />
    );
}

type T = (key: string) => string;

/** Finished, open and overdue tasks. */
function counts<
    Row extends { completed: number; open: number; overdue: number },
>(t: T): Column<Row>[] {
    return [
        {
            key: 'completed',
            label: t('reports.columns.completed'),
            numeric: true,
            value: (r) => r.completed,
            cell: (r) => <Count value={r.completed} />,
        },
        {
            key: 'open',
            label: t('reports.columns.open'),
            numeric: true,
            value: (r) => r.open,
            cell: (r) => <Count value={r.open} />,
        },
        {
            key: 'overdue',
            label: t('reports.columns.overdue'),
            numeric: true,
            value: (r) => r.overdue,
            cell: (r) => <Count value={r.overdue} late />,
        },
    ];
}

/** Hours logged, billable hours and, for people, working hours. */
function hours<
    Row extends {
        seconds: number;
        billable_seconds: number;
        capacity_seconds?: number;
    },
>(t: T, capacity = false): Column<Row>[] {
    return [
        {
            key: 'hours',
            label: t('reports.columns.hours'),
            numeric: true,
            value: (r) => r.seconds,
            cell: (r) => formatHours(r.seconds),
        },
        {
            key: 'billable',
            label: t('reports.columns.billable'),
            numeric: true,
            value: (r) => r.billable_seconds,
            cell: (r) => formatHours(r.billable_seconds),
        },
        ...(capacity
            ? [
                  {
                      key: 'capacity',
                      label: t('reports.columns.capacity'),
                      numeric: true,
                      value: (r: Row) => r.capacity_seconds ?? 0,
                      cell: (r: Row) => formatHours(r.capacity_seconds ?? 0),
                  },
              ]
            : []),
    ];
}

function utilization<Row extends { utilization: number | null }>(
    t: T,
): Column<Row>[] {
    return [
        {
            key: 'utilization',
            label: t('reports.columns.utilization'),
            numeric: true,
            value: (r) => r.utilization,
            cell: (r) => <Utilization value={r.utilization} />,
        },
    ];
}

/**
 * A report table: names on the start side, numbers on the end side, and
 * a header that sorts by its column (numbers from the largest).
 */
function ReportTable<Row>({
    rows,
    columns,
    rowKey,
}: {
    rows: Row[];
    columns: Column<Row>[];
    rowKey: (row: Row) => number;
}) {
    const { t } = useTranslation();
    const [sort, setSort] = useState<{ key: string; desc: boolean } | null>(
        null,
    );

    const sorted = useMemo(() => {
        const column = columns.find((c) => c.key === sort?.key);

        if (!sort || !column) {
            return rows;
        }

        return [...rows].sort((a, b) => {
            const x = column.value(a);
            const y = column.value(b);

            if (x === y) {
                return 0;
            }

            if (x === null) {
                return 1;
            }

            if (y === null) {
                return -1;
            }

            const order =
                typeof x === 'number' && typeof y === 'number'
                    ? x - y
                    : String(x).localeCompare(String(y));

            return sort.desc ? -order : order;
        });
    }, [rows, columns, sort]);

    if (rows.length === 0) {
        return (
            <p className="p-6 text-center text-sm text-muted-foreground">
                {t('reports.empty')}
            </p>
        );
    }

    const toggle = (column: Column<Row>) =>
        setSort((current) =>
            current?.key === column.key
                ? { key: column.key, desc: !current.desc }
                : { key: column.key, desc: Boolean(column.numeric) },
        );

    return (
        <div className="overflow-x-auto">
            <table className="w-full min-w-[760px] text-sm">
                <thead>
                    <tr className="border-b text-xs text-muted-foreground">
                        {columns.map((column) => {
                            const active = sort?.key === column.key;

                            return (
                                <th
                                    key={column.key}
                                    scope="col"
                                    aria-sort={
                                        active
                                            ? sort.desc
                                                ? 'descending'
                                                : 'ascending'
                                            : undefined
                                    }
                                    className={cn(
                                        'px-3 py-2 font-medium first:ps-4 last:pe-4',
                                        column.numeric
                                            ? 'text-end'
                                            : 'text-start',
                                    )}
                                >
                                    <button
                                        type="button"
                                        onClick={() => toggle(column)}
                                        aria-label={t('reports.sortBy', {
                                            column: column.label,
                                        })}
                                        className={cn(
                                            'inline-flex items-center gap-1 hover:text-foreground',
                                            active && 'text-foreground',
                                        )}
                                    >
                                        {column.label}
                                        {active &&
                                            (sort.desc ? (
                                                <ArrowDown className="size-3" />
                                            ) : (
                                                <ArrowUp className="size-3" />
                                            ))}
                                    </button>
                                </th>
                            );
                        })}
                    </tr>
                </thead>
                <tbody>
                    {sorted.map((row) => (
                        <tr
                            key={rowKey(row)}
                            className="border-b last:border-0"
                        >
                            {columns.map((column) => (
                                <td
                                    key={column.key}
                                    className={cn(
                                        'px-3 py-2.5 first:ps-4 last:pe-4',
                                        column.numeric
                                            ? 'text-end tabular-nums'
                                            : 'max-w-72 text-start',
                                    )}
                                >
                                    {column.cell(row)}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

Reports.layout = {
    breadcrumbs: [
        { title: 'nav.dashboard', href: companyDashboard() },
        { title: 'nav.reports', href: index() },
    ],
};
