import type { ActivityItem, CommentItem } from '@/types/collaboration';
import type { FileItem } from '@/types/files';
export type ColorName =
    | 'gray'
    | 'red'
    | 'orange'
    | 'amber'
    | 'green'
    | 'teal'
    | 'blue'
    | 'indigo'
    | 'purple'
    | 'pink';

export type StatusCategory = 'todo' | 'in_progress' | 'review' | 'done';
export type TaskType = 'feature' | 'bug' | 'chore' | 'spike';
export type TaskPriority = 'low' | 'medium' | 'high' | 'urgent';
export type ProjectStatus = 'active' | 'on_hold' | 'done';
export type ProjectRole = 'lead' | 'member' | 'viewer';

export type Person = {
    id: number;
    name: string;
    avatar_url: string | null;
};

export type TaskStatus = {
    id: number;
    name: string;
    color: ColorName;
    category: StatusCategory;
    position: number;
    tasks_count?: number;
};

export type Label = {
    id: number;
    name: string;
    color: ColorName;
};

export type TeamSummary = {
    id: number;
    name: string;
    color: ColorName;
};

export type ProjectSummary = {
    key: string;
    name: string;
    color: ColorName;
    icon: string;
};

export type Project = {
    id: number;
    key: string;
    name: string;
    description: string | null;
    icon: string;
    color: ColorName;
    status: ProjectStatus;
    client_id: number | null;
    client?: { id: number; name: string } | null;
    billable: boolean;
    /** The status a task moves to when its pull request is merged (T-505). */
    github_merge_status_id?: number | null;
    starts_on: string | null;
    due_on: string | null;
    progress: number;
    archived: boolean;
    tasks_count?: number;
    open_tasks_count?: number;
    teams?: TeamSummary[];
    members?: (Person & { role: ProjectRole })[];
    statuses?: TaskStatus[];
    labels?: Label[];
    task_fields?: TaskField[];
};

export type Task = {
    id: number;
    ref: string;
    number: number;
    project_id: number;
    parent_id: number | null;
    milestone_id: number | null;
    sprint_id: number | null;
    status_id: number;
    title: string;
    description: string | null;
    type: TaskType;
    priority: TaskPriority;
    story_points: number | null;
    estimate_minutes: number | null;
    starts_on: string | null;
    due_on: string | null;
    completed_at: string | null;
    is_done: boolean;
    is_overdue: boolean;
    is_blocked?: boolean;
    /** On the latest task of a series that comes back. */
    repeat?: TaskRepeat | null;
    position: number;
    project?: {
        id: number;
        key: string;
        name: string;
        color: ColorName;
        icon: string;
    };
    status?: TaskStatus;
    assignees?: Person[];
    labels?: Label[];
    /** What the project's own fields hold, by field id. */
    fields: Record<string, TaskFieldValue>;
    subtasks_count?: number;
    subtasks_done_count?: number;
};

export type TaskFieldKind = 'text' | 'number' | 'date' | 'choice' | 'check';
export type TaskFieldValue = string | number | boolean;

/** A field a project adds to its tasks. */
export type TaskField = {
    id: number;
    name: string;
    kind: TaskFieldKind;
    options: string[];
    /** Shown on the project's list too. */
    on_list: boolean;
};

/** What a project may take, and how much of it is spent. */
export type ProjectBudget = {
    kind: 'hours' | 'amount';
    total: number;
    spent: number;
    percent: number;
    currency: string | null;
};

export type RepeatFrequency =
    | 'daily'
    | 'weekly'
    | 'biweekly'
    | 'monthly'
    | 'quarterly'
    | 'yearly';

export type TaskRepeat = {
    frequency: RepeatFrequency;
    next_on: string;
    ends_on: string | null;
};

/** A project kept to start new ones from. */
export type ProjectTemplate = {
    id: number;
    name: string;
    tasks_count: number;
    icon: string;
    color: ColorName;
};

export type TaskDrawerData =
    | { missing: true; ref: string }
    | {
          missing?: undefined;
          task: Task;
          parent: { id: number; title: string; ref: string } | null;
          subtasks: Task[];
          blockers: Task[];
          blocking: Task[];
          project: {
              id: number;
              key: string;
              name: string;
              color: ColorName;
              statuses: TaskStatus[];
              labels: Label[];
              task_fields: TaskField[];
              members: Person[];
              milestones: { id: number; name: string; due_on: string }[];
              sprints: {
                  id: number;
                  name: string;
                  status: 'planned' | 'active' | 'completed';
              }[];
          };
          candidates: { id: number; ref: string; title: string }[];
          canEdit: boolean;
          /** Delete it and attach files: not for a freelancer. */
          canPlan: boolean;
          /** Null for Guests, who don't see anyone's hours (T-508). */
          time: {
              logged_seconds: number;
              can_log: boolean;
              billable: boolean;
          } | null;
          canPostInternal: boolean;
          /** Pull requests and commits that name the task (T-505). */
          github: GitHubLinkItem[];
          attachments: FileItem[];
          comments: CommentItem[];
          activity: ActivityItem[];
          canComment: boolean;
      };

/** What can happen in a repository linked to a project. */
export type RepositoryEventKind =
    | 'pushed'
    | 'force_pushed'
    | 'branch_created'
    | 'branch_deleted'
    | 'tag_created'
    | 'tag_deleted'
    | 'pull_request_opened'
    | 'pull_request_ready'
    | 'pull_request_merged'
    | 'pull_request_closed'
    | 'pull_request_reopened'
    | 'pull_request_approved'
    | 'changes_requested'
    | 'pull_request_reviewed'
    | 'pull_request_commented'
    | 'issue_opened'
    | 'issue_closed'
    | 'issue_reopened'
    | 'issue_commented'
    | 'commit_commented'
    | 'released'
    | 'workflow_passed'
    | 'workflow_failed';

/** A GitHub repository linked to a project. */
export type ProjectRepository = {
    id: number;
    repository: string;
    last_delivery_at: string | null;
};

export type RepositoryEvent = {
    id: number;
    kind: RepositoryEventKind;
    repository: string;
    ref: string | null;
    title: string | null;
    url: string | null;
    author: string | null;
    count: number | null;
    commits: {
        sha: string;
        title: string;
        url: string;
        author: string | null;
    }[];
    excerpt: string | null;
    created_at: string | null;
};

/** The project's GitHub tab. */
export type RepositoryFeed = {
    repositories: ProjectRepository[];
    items: RepositoryEvent[];
    next: number | null;
};

/** A pull request or commit that names a task (T-505). */
export type GitHubLinkItem = {
    id: number;
    kind: 'pull_request' | 'commit';
    repository: string;
    number: number | null;
    sha: string | null;
    title: string;
    url: string;
    author: string | null;
    state: 'open' | 'draft' | 'closed' | 'merged' | 'pushed';
    branch: string | null;
    happened_at: string;
};
