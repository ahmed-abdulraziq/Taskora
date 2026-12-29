import type { Person } from './projects';

export type ReportTab = 'projects' | 'members' | 'departments' | 'clients';

export type ReportFilters = {
    from: string;
    to: string;
    department_id: number | null;
};

/** Seconds of time, and tasks, that every row of a report carries. */
type ReportNumbers = {
    seconds: number;
    billable_seconds: number;
    completed: number;
    open: number;
    overdue: number;
};

export type ProjectReportRow = ReportNumbers & {
    project: { id: number; key: string; name: string; color: string };
    status: 'active' | 'on_hold' | 'done';
    progress: number;
    due_on: string | null;
    total: number;
};

export type MemberReportRow = ReportNumbers & {
    user: Person;
    job_title: string | null;
    department: { id: number; name: string } | null;
    capacity_seconds: number;
    utilization: number | null;
};

export type DepartmentReportRow = ReportNumbers & {
    department: { id: number; name: string } | null;
    unassigned: boolean;
    members: number;
    capacity_seconds: number;
    utilization: number | null;
};

/** One client's hours in the period (T-508); client null is work with no client. */
export type ClientReportRow = {
    client: { id: number; name: string } | null;
    seconds: number;
    billable_seconds: number;
    non_billable_seconds: number;
    projects: {
        id: number;
        key: string;
        name: string;
        color: string;
        archived: boolean;
        seconds: number;
        billable_seconds: number;
    }[];
};

export type CompanyReport = {
    filters: ReportFilters;
    scope: { company: boolean; departments: { id: number; name: string }[] };
    summary: ReportNumbers & {
        capacity_seconds: number;
        utilization: number | null;
        projects: number;
        members: number;
    };
    projects: ProjectReportRow[];
    members: MemberReportRow[];
    departments: DepartmentReportRow[];
    clients: ClientReportRow[];
};
