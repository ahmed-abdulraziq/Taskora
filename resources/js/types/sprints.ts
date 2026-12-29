import type { Task } from './projects';

export type SprintStatus = 'planned' | 'active' | 'completed';

/** A sprint as the Backlog tab and the Board show it (T-501). */
export type Sprint = {
    id: number;
    name: string;
    goal: string | null;
    status: SprintStatus;
    starts_on: string;
    ends_on: string;
    /** Days left counting today, while it runs; below 1 once overdue. */
    days_left: number | null;
    is_overdue: boolean;
};

export type SprintWithTasks = Sprint & { tasks: Task[] };

export type SprintPlan = {
    sprints: SprintWithTasks[];
    backlog: Task[];
    completed_count: number;
    /** Today in the company's time zone. */
    today: string;
};

/** Story points, or task counts when the sprint's tasks have no points. */
export type SprintUnit = 'points' | 'tasks';

export type Burndown = {
    sprint: { id: number; name: string; status: SprintStatus };
    unit: SprintUnit;
    start: number;
    scope_change: number;
    days: { day: string; remaining: number | null; ideal: number }[];
};

export type Velocity = {
    unit: SprintUnit;
    sprints: {
        id: number;
        name: string;
        ends_on: string;
        committed: number;
        completed: number;
    }[];
    average: number | null;
};

export type SprintReport = {
    burndown: Burndown | null;
    velocity: Velocity;
};

/** The Board's running sprint, and whether only its tasks are shown. */
export type BoardSprint = Sprint & { only: boolean };
