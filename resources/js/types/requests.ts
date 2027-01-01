import type { FormQuestion } from './forms';
import type { Person } from './projects';

export type RequestApproval = 'manager' | 'person' | 'both';
export type RequestStatus = 'pending' | 'approved' | 'rejected' | 'cancelled';
export type RequestView = 'mine' | 'review' | 'all';

/** Something people can ask the company for. */
export type RequestType = {
    id: number;
    name: string;
    description: string | null;
    approval: RequestApproval;
    /** Null is whoever manages requests. */
    approver: { id: number; name: string } | null;
    questions: FormQuestion[];
    open: boolean;
};

export type StaffRequest = {
    id: number;
    name: string;
    person: Person;
    answers: { label: string; answer: string }[];
    note: string | null;
    status: RequestStatus;
    waits_for: { manager: boolean; name: string | null } | null;
    decisions: {
        name: string;
        approved: boolean;
        note: string | null;
        at: string;
    }[];
    created_at: string;
    can: { decide: boolean; cancel: boolean };
};
