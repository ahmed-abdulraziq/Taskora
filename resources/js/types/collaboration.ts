import type { FileItem } from './files';
import type { Person } from './projects';

/** A comment on a task or a project (T-401). */
export type CommentItem = {
    id: number;
    body: string;
    /** Kept from Guests (T-508). */
    internal: boolean;
    author: Person | null;
    mentions: { id: number; name: string }[];
    files: FileItem[];
    created_at: string | null;
    edited: boolean;
    can: { edit: boolean; delete: boolean };
};

/** One entry of the activity log (T-402). */
export type ActivityItem = {
    id: number;
    event: string;
    properties: Record<string, unknown>;
    task: { id: number | null; ref: string } | null;
    user: Person | null;
    created_at: string | null;
};

export type ActivityPage = {
    items: ActivityItem[];
    next: number | null;
};

/** A notification in the bell (T-403). */
export type NotificationItem = {
    id: string;
    type: string;
    data: Record<string, unknown>;
    read: boolean;
    created_at: string | null;
    url: string;
};

export type NotificationPage = {
    items: NotificationItem[];
    next: string | null;
};

export type NotificationKind =
    | 'assigned'
    | 'mentioned'
    | 'due_soon'
    | 'meeting'
    | 'repository';

export type NotificationPreferences = Record<
    NotificationKind,
    { app: boolean; mail: boolean }
>;
