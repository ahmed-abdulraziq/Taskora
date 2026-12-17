import type { ColorName, Person } from '@/types/projects';

export type AccessLevel = 'view' | 'comment' | 'edit' | 'manage';

export type FolderKind =
    | 'company'
    | 'department'
    | 'project'
    | 'personal'
    | 'folder';

export type FileType =
    | 'image'
    | 'pdf'
    | 'document'
    | 'spreadsheet'
    | 'presentation'
    | 'video'
    | 'audio'
    | 'archive'
    | 'code'
    | 'other';

export type Abilities = {
    view: boolean;
    download: boolean;
    comment: boolean;
    edit: boolean;
    manage: boolean;
};

export type FolderItem = {
    id: number;
    type: 'folder';
    name: string;
    kind: FolderKind;
    parent_id: number | null;
    restricted: boolean;
    is_root: boolean;
    color: ColorName | null;
    level: AccessLevel | null;
    can: Abilities;
    updated_at: string | null;
    deleted_at?: string | null;
    /** Locked, shown only to the Owner so they can take back access. */
    locked_out?: boolean;
};

export type FileItem = {
    id: number;
    type: 'file';
    name: string;
    extension: string | null;
    file_type: FileType;
    mime_type: string | null;
    size: number;
    folder_id: number;
    restricted: boolean;
    previewable: boolean;
    version: number | null;
    task: { id: number; ref: string; title: string } | null;
    uploaded_by: Person | null;
    location: string | null;
    level: AccessLevel | null;
    can: Abilities;
    updated_at: string | null;
    deleted_at?: string | null;
    /** Locked, shown only to the Owner so they can take back access. */
    locked_out?: boolean;
};

export type LibraryItem = FolderItem | FileItem;

export type FileTree = {
    roots: FolderItem[];
    shared: LibraryItem[];
};

export type Grant = {
    id: number;
    person: Person | null;
    email: string | null;
    level: AccessLevel;
    allow_download: boolean;
    expires_at: string | null;
    inherited_from: { id: number; name: string } | null;
};

export type FileVersion = {
    id: number;
    number: number;
    size: number;
    current: boolean;
    uploaded_by: Person | null;
    created_at: string | null;
};

export type FileActivityRow = {
    id: number;
    action: string;
    person: Person | null;
    email: string | null;
    data: Record<string, unknown> | null;
    created_at: string | null;
};

export type ItemDetails = {
    item: LibraryItem;
    versions: FileVersion[];
    access: {
        restricted: boolean;
        locked: boolean;
        default: { kind: FolderKind; name: string } | null;
        grants: Grant[];
    } | null;
    activity: FileActivityRow[] | null;
};

export type ShareCandidate = Person & { email: string; role: string };

export type AccessRequestRow = {
    id: number;
    level: AccessLevel;
    message: string | null;
    created_at: string | null;
    person: Person;
    item: LibraryItem | null;
};
