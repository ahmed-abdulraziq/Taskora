import type { FileItem } from '@/types/files';
import type { ColorName, Person } from '@/types/projects';

export type MeetingProvider = 'in_person' | 'link' | 'teams' | 'google_meet';

/** The services a company connects with its own account. */
export type OnlineProvider = 'teams' | 'google_meet';

export type AttendeeResponse =
    | 'pending'
    | 'accepted'
    | 'tentative'
    | 'declined';

export type Recurrence = 'daily' | 'weekly' | 'biweekly';

export type MeetingSummary = {
    id: number;
    title: string;
    starts_at: string;
    ends_at: string;
    provider: MeetingProvider;
    location: string | null;
    join_url: string | null;
    status: 'scheduled' | 'cancelled';
    recurring: boolean;
    frequency: Recurrence | null;
    project: {
        id: number;
        key: string;
        name: string;
        color: ColorName;
    } | null;
    organizer: Person | null;
    is_organizer: boolean;
    my_response: AttendeeResponse | null;
    attendee_count: number;
    accepted_count: number;
};

export type MeetingAttendeeRow = {
    id: number;
    person: Person | null;
    email: string | null;
    response: AttendeeResponse;
    attended: boolean | null;
    attendance_source: 'manual' | 'self' | 'teams' | 'google_meet' | null;
    is_organizer: boolean;
};

export type MeetingActionItemRow = {
    id: number;
    title: string;
    assignee: Person | null;
    due_on: string | null;
    task: { id: number; ref: string; title: string } | null;
};

export type MeetingDetail = MeetingSummary & {
    description: string | null;
    attendees: MeetingAttendeeRow[];
    agenda: { id: number; title: string; duration_minutes: number | null }[];
    minutes: string | null;
    decisions: string | null;
    minutes_closed_at: string | null;
    action_items: MeetingActionItemRow[];
    files: FileItem[];
    folder_id: number | null;
    series_id: number | null;
    duration_minutes: number;
    online: MeetingOnline;
    /** Null for who doesn't write the minutes, or when they're sent. */
    summary: MeetingSummaryDraft | null;
    can: { edit: boolean; attend: boolean };
    me: {
        attendee_id: number;
        response: AttendeeResponse;
        attended: boolean | null;
        time_suggestion: number | null;
    } | null;
    tasks: { id: number; ref: string; title: string }[];
};

/** A draft of the minutes, written from the meeting's text. */
export type MeetingSummaryDraft = {
    on: boolean;
    can_turn_on: boolean;
    left: number;
    status: 'pending' | 'ready' | 'failed' | null;
    error: 'unavailable' | 'refused' | 'unusable' | null;
    draft: {
        minutes: string;
        decisions: string;
        items: {
            title: string;
            assignee_id: number | null;
            due_on: string | null;
        }[];
    } | null;
};

/**
 * The meeting's Teams or Google Meet side: why the service refused, what
 * can be done, and who its attendance report found.
 */
export type MeetingOnline = {
    error: OnlineReason | null;
    linked: boolean;
    can_retry: boolean;
    can_link: boolean;
    link_services: OnlineProvider[];
    can_sync: boolean;
    reads_attendance: boolean;
    attendance_synced_at: string | null;
    attendance: OnlineAttendance[];
};

export type OnlineReason =
    | 'credentials'
    | 'organizer'
    | 'permission'
    | 'throttled'
    | 'unavailable'
    | 'not_found'
    | 'rejected';

export type OnlineAttendance = {
    person: Person | null;
    name: string;
    email: string | null;
    role: string | null;
    matched: boolean;
    seconds: number;
    joined_at: string;
    left_at: string;
    times: number;
};

/** A meeting made in Teams that can be linked. */
export type OnlineCandidate = {
    provider: OnlineProvider;
    join_url: string;
    title: string | null;
    starts_at: string | null;
    ends_at: string | null;
};

export type MeetingPerson = Person & { email: string };

export type MeetingProjectOption = {
    id: number;
    name: string;
    key: string;
    color: ColorName;
    member_ids: number[];
};
