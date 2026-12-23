import type {
    MeetingPerson,
    MeetingProjectOption,
    MeetingProvider,
} from '@/types/meetings';
import type { ColorName, Person } from '@/types/projects';

export type CalendarProject = {
    id: number;
    key: string;
    name: string;
    color: ColorName;
};

export type CalendarMeeting = {
    id: number;
    title: string;
    starts_at: string;
    ends_at: string;
    provider: MeetingProvider;
    location: string | null;
    join_url: string | null;
    recurring: boolean;
    project: CalendarProject | null;
    can_edit: boolean;
};

export type CalendarTask = {
    id: number;
    ref: string;
    title: string;
    starts_on: string | null;
    due_on: string | null;
    milestone_id: number | null;
    is_done: boolean;
    is_overdue: boolean;
    project: CalendarProject;
    assignees: Person[];
    can_edit: boolean;
};

export type Milestone = {
    id: number;
    project_id: number;
    name: string;
    description: string | null;
    due_on: string;
    tasks_count: number;
    tasks_done_count: number;
    progress: number;
    is_done: boolean;
    is_overdue: boolean;
};

export type CalendarMilestone = Milestone & {
    project: CalendarProject;
    can_edit: boolean;
};

export type CalendarFeed = {
    meetings: CalendarMeeting[];
    tasks: CalendarTask[];
    milestones: CalendarMilestone[];
};

export type WorkHours = {
    start: string;
    end: string;
    break_start: string | null;
    break_end: string | null;
};

export type TimelineData = {
    mode: 'day' | 'week';
    date: string;
    from: string;
    to: string;
    today: string;
    timezone: string;
    workWeek: number[];
    /** Company holidays in range: day => name. */
    holidays: Record<string, string>;
    workHours: WorkHours;
    feed: CalendarFeed;
};

export type MeetingFormOptions = {
    canOrganize: boolean;
    providers: MeetingProvider[];
    defaultProvider: MeetingProvider;
    timezone: string;
    projects: MeetingProjectOption[];
    people: MeetingPerson[];
};
