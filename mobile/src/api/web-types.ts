import type { Message, Notice } from './types';

/**
 * Stands in for the web app's "@/types" (tsconfig.json) when its helpers
 * are used here: only the types those helpers name.
 */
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

export type ChatMessage = Message;
export type NotificationItem = Notice;
export type RepositoryEventKind = string;
export type AccessLevel = 'view' | 'comment' | 'edit' | 'manage';
export type FileType = string;
