/** The shapes of /api/v1 (see /docs/api on any Taskora server). */

export type Locale = 'ar' | 'en';

export type Person = { id: number; name: string; avatar_url: string | null };

export type User = Person & {
    email: string;
    email_verified: boolean;
    has_password: boolean;
    locale: Locale;
};

export type Company = {
    id: number;
    name: string;
    slug: string;
    logo_url: string | null;
    timezone: string;
    week_starts_on: number;
    role: 'owner' | 'admin' | 'manager' | 'member' | 'guest';
    permissions: string[];
};

export type AppInfo = {
    name: string;
    /** browser: the providers on the server's own sign-in page. */
    sign_in: {
        google: boolean;
        microsoft: boolean;
        browser: ('google' | 'microsoft')[];
    };
    push: boolean;
    live: { key: string; host: string; port: number; scheme: string } | null;
    links: {
        register: string;
        forgot_password: string;
        terms: string;
        privacy: string;
    };
};

export type ProjectRef = {
    id: number;
    key: string;
    name: string;
    color: string;
};

export type Status = {
    id: number;
    name: string;
    color: string;
    category: 'todo' | 'in_progress' | 'review' | 'done';
    position: number;
};

export type Label = { id: number; name: string; color: string };

export type Priority = 'low' | 'medium' | 'high' | 'urgent';

export type Task = {
    id: number;
    ref: string;
    project_id: number;
    parent_id: number | null;
    status_id: number;
    title: string;
    description: string | null;
    type: 'feature' | 'bug' | 'chore' | 'spike';
    priority: Priority;
    estimate_minutes: number | null;
    due_on: string | null;
    is_done: boolean;
    is_overdue: boolean;
    is_blocked?: boolean;
    project: ProjectRef;
    status: Status;
    assignees: Person[];
    labels: Label[];
    subtasks_count: number;
    subtasks_done_count: number;
};

export type TaskDetail = {
    data: Task;
    can: { edit: boolean; comment: boolean; log_time: boolean };
};

export type MyTasks = Record<'overdue' | 'today' | 'upcoming' | 'done', Task[]>;

export type Project = ProjectRef & {
    description: string | null;
    status: 'active' | 'on_hold' | 'done';
    due_on: string | null;
    progress: number;
    archived: boolean;
    tasks_count?: number;
    open_tasks_count?: number;
    members?: (Person & { role: 'lead' | 'member' | 'viewer' })[];
    statuses?: Status[];
    labels?: Label[];
};

export type FileItem = {
    id: number;
    name: string;
    extension: string | null;
    file_type: string;
    mime_type: string | null;
    size: number;
    can: { download: boolean };
};

export type Comment = {
    id: number;
    body: string;
    internal: boolean;
    author: Person | null;
    mentions: Pick<Person, 'id' | 'name'>[];
    files: FileItem[];
    created_at: string;
    edited: boolean;
    can: { edit: boolean; delete: boolean };
};

export type Timer = {
    id: number;
    started_at: string;
    server_time: string;
    seconds: number;
    task: { id: number; ref: string; title: string; project: ProjectRef };
};

export type TimeEntry = {
    id: number;
    spent_on: string;
    seconds: number;
    running: boolean;
    note: string | null;
    task: { id: number; ref: string; title: string; project: ProjectRef };
};

export type Timesheet = {
    week_start: string;
    previous_week: string;
    next_week: string;
    days: string[];
    today: string;
    rows: { task: TimeEntry['task']; minutes: number[]; total: number }[];
    day_totals: number[];
    total: number;
    status: 'draft' | 'submitted' | 'approved' | 'rejected';
    locked: boolean;
    reviewer: { id: number; name: string } | null;
    review_note: string | null;
};

export type Answer = 'accepted' | 'tentative' | 'declined';

export type Meeting = {
    id: number;
    title: string;
    starts_at: string;
    ends_at: string;
    provider: 'in_person' | 'link' | 'teams' | 'google_meet';
    location: string | null;
    join_url: string | null;
    status: 'scheduled' | 'cancelled';
    project: ProjectRef | null;
    organizer: Person | null;
    is_organizer: boolean;
    my_response: Answer | 'pending' | null;
    attendee_count: number;
    accepted_count: number;
};

export type MeetingDetail = Meeting & {
    description: string | null;
    attendees: {
        id: number;
        person: Person | null;
        email: string | null;
        response: Answer | 'pending';
        is_organizer: boolean;
    }[];
    agenda: { id: number; title: string; duration_minutes: number | null }[];
    minutes: string | null;
    decisions: string | null;
    action_items: {
        id: number;
        title: string;
        assignee: Person | null;
        due_on: string | null;
        task: { id: number; ref: string; title: string } | null;
    }[];
    can: { edit: boolean; attend: boolean };
};

export type Chat = {
    id: number;
    type: 'direct' | 'group' | 'room';
    name: string;
    archived: boolean;
    muted: boolean;
    people: Person[];
    last_message_at: string | null;
    unread: number;
    last_message: {
        from: string | null;
        mine: boolean;
        text: string | null;
        has_files: boolean;
        at: string;
    } | null;
};

export type ChatDetail = Omit<Chat, 'unread' | 'last_message'> & {
    member_count: number;
    members: Person[];
    can: { post: boolean; join: boolean };
};

export type Message = {
    id: number;
    conversation_id: number;
    user: Person | null;
    mine: boolean;
    body: string | null;
    deleted: boolean;
    edited: boolean;
    reply_count: number;
    created_at: string;
    reactions: { emoji: string; count: number; mine: boolean }[];
    files: FileItem[];
    tasks: { ref: string; title: string }[];
};

export type MessagePage = { messages: Message[]; has_more: boolean };

export type Notice = {
    id: string;
    type: string;
    data: Record<string, unknown>;
    read: boolean;
    created_at: string;
    /** Its page in the web app. */
    url: string;
};

export type NoticePage = {
    data: Notice[];
    next: string | null;
    unread: number;
};

export type Member = {
    id: number;
    user: Person & { email: string };
    status: string;
    job_title: string | null;
};

export type Device = {
    id: number;
    name: string;
    last_used_at: string | null;
    current: boolean;
};

export type AttendanceEntry = {
    id: number;
    in: string;
    out: string | null;
    in_at: string;
    open: boolean;
    forgotten: boolean;
};

export type AttendanceDay = {
    day: string;
    status:
        | 'present'
        | 'late'
        | 'absent'
        | 'leave'
        | 'holiday'
        | 'off'
        | 'upcoming'
        | 'untracked';
    late_minutes: number;
    seconds: number;
    entries: AttendanceEntry[];
};

export type AttendanceTotals = {
    present: number;
    late: number;
    absent: number;
    leave: number;
    seconds: number;
};

export type Leave = {
    id: number;
    user: Person | null;
    type: { id: number; name: string };
    starts_on: string;
    ends_on: string;
    part: 'full' | 'morning' | 'afternoon';
    days: number;
    reason: string | null;
    status: 'submitted' | 'approved' | 'rejected' | 'cancelled';
    review_note: string | null;
    can: { review: boolean; cancel: boolean };
};

export type LeaveBalance = {
    name: string;
    type_id: number;
    total: number | null;
    used: number;
    waiting: number;
    left: number | null;
};

export type LeaveType = { id: number; name: string; archived: boolean };

export type Payslip = {
    id: number;
    month: string;
    status: 'draft' | 'approved' | 'paid';
    paid_on: string | null;
    currency: string;
    gross: string;
    deductions: string;
    net: string;
    lines: {
        id: number;
        kind: string;
        side: 'earning' | 'deduction' | 'employer';
        label: string | null;
        amount: string;
    }[];
};

export type MyErp = {
    currency: string;
    attendance: {
        enabled: boolean;
        open: AttendanceEntry | null;
        today: AttendanceDay | null;
        totals: AttendanceTotals;
    };
    leave: { balances: LeaveBalance[]; next: Leave[] };
    payslip: Payslip | null;
    review: { leave: number; advances: number; expenses: number };
};
