type Use = { files: number; bytes: number };

export type StorageField =
    | 'bucket'
    | 'region'
    | 'account'
    | 'key'
    | 'secret'
    | 'site';

/** A service a company can keep its files in. */
export type StorageProvider = {
    value: string;
    label: string;
    /** Connected by signing in there, rather than with a key. */
    signs_in: boolean;
    /** False shows it as coming soon. */
    ready: boolean;
    fields: StorageField[];
};

/** Storage the company connected. Its keys never come back. */
export type StorageConnection = Use & {
    id: number;
    provider: string;
    label: string;
    account: string | null;
    active: boolean;
    problem: string | null;
    checked_at: string | null;
};

export type PlatformStorage = Use & { active: boolean; limit_mb: number };
