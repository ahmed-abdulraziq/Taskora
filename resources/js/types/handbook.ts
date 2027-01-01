import type { Person } from './projects';

export type PageKind = 'announcement' | 'handbook';

export type CompanyPageSummary = {
    id: number;
    kind: PageKind;
    title: string;
    excerpt: string;
    section: string | null;
    pinned: boolean;
    /** People say they read it, not only open it. */
    confirm: boolean;
    /** With no department, its department was deleted. */
    one_department: boolean;
    department: { id: number; name: string } | null;
    author: Person | null;
    /** Null is a draft. */
    published_at: string | null;
    updated_at: string;
    read: boolean;
};

export type CompanyPage = CompanyPageSummary & { body: string };

export type PageReader = {
    person: Person;
    read_at: string | null;
    confirmed_at: string | null;
};

export type HandbookOptions = {
    departments: { id: number; name: string }[];
    sections: string[];
};
