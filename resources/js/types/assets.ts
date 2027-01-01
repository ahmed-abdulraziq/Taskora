import type { Person } from './projects';

export type AssetState = 'held' | 'free' | 'overdue' | 'retired';

/** One person having it, until they give it back. */
export type AssetCustody = {
    id: number;
    person: Person | null;
    name: string;
    /** They no longer work here, and it's still with them. */
    left: boolean;
    given_on: string;
    due_on: string | null;
    overdue: boolean;
    given_note: string | null;
    confirmed_at: string | null;
    returned_on: string | null;
    returned_note: string | null;
};

/** Something the company lends its people. */
export type CompanyAsset = {
    id: number;
    name: string;
    category: string | null;
    serial: string | null;
    note: string | null;
    /** Sold, lost or broken. */
    retired: boolean;
    holder: AssetCustody | null;
};

export type CompanyAssetDetails = CompanyAsset & { history: AssetCustody[] };
