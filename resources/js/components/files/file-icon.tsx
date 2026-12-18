import { Folder, FolderLock, Lock } from 'lucide-react';
import { fileTypeColor } from '@/lib/files';
import { cn } from '@/lib/utils';
import type { LibraryItem } from '@/types';

/**
 * The badge in front of a file (its extension on the type's colour, like
 * the Source file column) or the folder icon, with a lock when restricted.
 */
export function ItemIcon({
    item,
    className,
}: {
    item: LibraryItem;
    className?: string;
}) {
    if (item.type === 'folder') {
        const Icon = item.restricted ? FolderLock : Folder;

        return (
            <Icon
                aria-hidden="true"
                className={cn(
                    'size-5 shrink-0 text-muted-foreground',
                    className,
                )}
            />
        );
    }

    return (
        <span className="relative inline-flex shrink-0">
            <span
                aria-hidden="true"
                className={cn(
                    'inline-flex h-6 min-w-9 items-center justify-center rounded px-1 text-[10px] font-semibold uppercase',
                    fileTypeColor(item.file_type),
                    className,
                )}
            >
                {(item.extension ?? '?').slice(0, 4)}
            </span>
            {item.restricted && (
                <Lock
                    aria-hidden="true"
                    className="absolute -end-1.5 -bottom-1.5 size-3 rounded-full bg-background p-px"
                />
            )}
        </span>
    );
}
