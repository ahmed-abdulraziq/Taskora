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
    subtasks_count?: number;
    subtasks_done_count?: number;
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
          /** Null for Guests, who don't see anyone's hours (T-508). */
          time: {
              logged_seconds: number;
              can_log: boolean;
              billable: boolean;
          } | null;
          canPostInternal: boolean;
          attachments: FileItem[];
          comments: CommentItem[];
          activity: ActivityItem[];
          canComment: boolean;
      };
