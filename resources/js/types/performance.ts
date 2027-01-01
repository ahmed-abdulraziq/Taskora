export type PerformanceNumbers = {
    work_days: number;
    leave_days: number;
    done: number;
    points: number;
    with_due: number;
    on_time: number;
    estimated_seconds: number;
    actual_seconds: number;
    compared: number;
    reopened: number;
};

/** What someone finished in one week or month. */
export type PerformancePeriod = PerformanceNumbers & {
    start: string;
    end: string;
};

export type PerformanceTask = {
    ref: string;
    project: string;
    title: string;
    points: number | null;
    priority: 'low' | 'medium' | 'high' | 'urgent';
    completed_on: string;
    due_on: string | null;
    estimated_seconds: number | null;
    actual_seconds: number;
};

export type PerformanceReport = {
    by: 'week' | 'month';
    at: string;
    periods: PerformancePeriod[];
    /** What their own earlier periods come to in as many working days. */
    usual: {
        done: number | null;
        points: number | null;
        on_time: number | null;
        time: number | null;
        reopened: number | null;
    } | null;
    tasks: PerformanceTask[];
    hidden_tasks: number;
};
