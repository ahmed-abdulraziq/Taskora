import type { AccessLevel, FileType } from '@/types';

export const ACCESS_LEVELS: AccessLevel[] = [
    'view',
    'comment',
    'edit',
    'manage',
];

/** Levels a Guest or someone outside the company can get. */
export const GUEST_LEVELS: AccessLevel[] = ['view', 'comment'];

export const FILE_TYPES: FileType[] = [
    'image',
    'pdf',
    'document',
    'spreadsheet',
    'presentation',
    'video',
    'audio',
    'archive',
    'code',
    'other',
];

/**
 * A file size people can read: 980 B, 12.4 KB, 3.1 MB. Digits stay Latin
 * in both languages, like the rest of the app's numbers.
 */
export function formatBytes(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    const units = ['KB', 'MB', 'GB', 'TB'];
    let value = bytes / 1024;
    let unit = 0;

    while (value >= 1024 && unit < units.length - 1) {
        value /= 1024;
        unit++;
    }

    return `${value >= 100 ? Math.round(value) : Math.round(value * 10) / 10} ${units[unit]}`;
}

/** The badge colour for a type of file, as Tailwind classes. */
export function fileTypeColor(type: FileType): string {
    switch (type) {
        case 'pdf':
            return 'bg-red-600 text-white';
        case 'document':
            return 'bg-blue-600 text-white';
        case 'spreadsheet':
            return 'bg-green-600 text-white';
        case 'presentation':
            return 'bg-orange-600 text-white';
        case 'image':
            return 'bg-purple-600 text-white';
        case 'video':
            return 'bg-pink-600 text-white';
        case 'audio':
            return 'bg-teal-600 text-white';
        case 'archive':
            return 'bg-amber-600 text-white';
        case 'code':
            return 'bg-slate-700 text-white';
        default:
            return 'bg-muted-foreground text-white';
    }
}
