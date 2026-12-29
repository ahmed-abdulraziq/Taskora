import type { ColorName, Person } from '@/types/projects';
import type { Velocity } from '@/types/sprints';

export type ProjectRef = {
    id: number;
    key: string;
    name: string;
    color: ColorName;
};

export type TaskRef = {
    id: number;
    ref: string;
    title: string;
    project: ProjectRef;
};

/** The running timer, shared with every page. */
export type TimerState = {
    id: number;
    started_at: string;
    server_time: string;
    seconds: number;
    note: string | null;
    billable: boolean;
    task: TaskRef;
};

export type ApprovalsBadge = { pending: number };

export type TimesheetStatus = 'draft' | 'submitted' | 'approved' | 'rejected';

export type TimesheetRow = {
    task: TaskRef;
    minutes: number[];
    total: number;
};

export type TimesheetGrid = {
    week_start: string;
    previous_week: string;
    next_week: string;
    days: string[];
    today: string;
    rows: TimesheetRow[];
    day_totals: number[];
    total: number;
    status: TimesheetStatus;
    locked: boolean;
    submitted_at: string | null;
    reviewed_at: string | null;
    reviewer: { id: number; name: string } | null;
    review_note: string | null;
};

export type TimeEntry = {
    id: number;
    user_id: number;
    task_id: number;
    project_id: number;
    spent_on: string;
    started_at: string | null;
    ended_at: string | null;
    seconds: number;
    running: boolean;
    source: 'timer' | 'manual' | 'meeting';
    note: string | null;
    billable: boolean;
    user?: Person;
    task?: {
        id: number;
        ref: string | null;
        title: string;
        estimate_minutes: number | null;
        project: ProjectRef | null;
    };
};

export type TaskOption = TaskRef & {
    estimate_minutes: number | null;
    is_done: boolean;
    /** New time on it is billable by default (its project is). */
    billable?: boolean;
    logged_seconds?: number;
};

export type TimeReport = {
    filters: {
        from: string;
        to: string;
        project_id: number | null;
        user_id: number | null;
    };
    total_seconds: number;
    billable_seconds: number;
    by_project: {
        project: ProjectRef;
        seconds: number;
        billable_seconds: number;
    }[];
    by_member: { user: Person; seconds: number; billable_seconds: number }[];
    by_task: {
        task: { id: number; ref: string; title: string };
        estimate_minutes: number | null;
        seconds: number;
    }[];
    entries: TimeEntry[];
    options: { projects: ProjectRef[]; members: Person[] };
};

export type TimesheetSummary = {
    id: number;
    user_id: number;
    week_start: string;
    status: TimesheetStatus;
    total_seconds: number;
    billable_seconds?: number;
    submitted_at: string | null;
    reviewed_at: string | null;
    review_note: string | null;
    user?: Person & { job_title: string | null; department: string | null };
    reviewer?: { id: number; name: string } | null;
};

export type DashboardStats = {
    overall: {
        total: number;
        projects: number;
        ongoing: number;
        review: number;
        done: number;
    };
    track: {
        project_id: number | null;
        months: 3 | 6 | 12;
        series: {
            month: string;
            completed: number;
            created: number;
            hours: number;
        }[];
        completed: number;
        this_month: number;
        last_month: number;
        difference: number;
        change: number | null;
        /** One project's sprint velocity instead of tasks (T-502). */
        metric: 'tasks' | 'velocity';
        velocity: Velocity | null;
    };
    progress: {
        performing: number | null;
        performing_change: number | null;
        on_time: number | null;
        on_time_change: number | null;
    };
};
