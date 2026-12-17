/**
 * The fixed choices the project and task forms offer. They mirror the PHP
 * enums; their labels come from the translations.
 */
export const TASK_TYPES = ['feature', 'bug', 'chore', 'spike'] as const;
export const TASK_PRIORITIES = ['low', 'medium', 'high', 'urgent'] as const;
export const PROJECT_STATUSES = ['active', 'on_hold', 'done'] as const;
export const TASK_FILTERS = [
    'all',
    'open',
    'ongoing',
    'review',
    'done',
    'overdue',
] as const;
export const TASK_SORTS = ['manual', 'due', 'priority', 'title'] as const;
