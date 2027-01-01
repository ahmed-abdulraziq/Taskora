import type { FormQuestion } from './forms';
import type { Person } from './projects';

export type HiringStage =
    | 'new'
    | 'screening'
    | 'interview'
    | 'offer'
    | 'hired'
    | 'rejected';

export type JobKind = 'full_time' | 'part_time' | 'contract' | 'internship';
export type JobPlace = 'office' | 'hybrid' | 'remote';

/** What a job's card shows to anyone. */
export type PublicJobSummary = {
    id: number;
    title: string;
    kind: JobKind;
    place: JobPlace;
    city: string | null;
    pay: string | null;
    department: { id: number; name: string } | null;
    closes_on: string | null;
    /** False once it's closed or its last day has passed. */
    takes_applications: boolean;
    posted_on: string;
};

export type PublicJob = PublicJobSummary & {
    description: string;
    questions: FormQuestion[];
};

export type JobOpening = PublicJob & {
    owner: { id: number; name: string } | null;
    open: boolean;
    /** How many are at each stage. */
    stages: Record<HiringStage, number>;
    url: string;
};

export type JobOptions = {
    people: { id: number; name: string }[];
    departments: { id: number; name: string }[];
};

export type JobApplicant = {
    id: number;
    name: string;
    email: string;
    phone: string;
    link: string | null;
    stage: HiringStage;
    /** Hired, and in the company now. */
    joined: boolean;
    created_at: string;
};

export type JobApplication = JobApplicant & {
    job: { id: number; title: string };
    message: string | null;
    answers: { label: string; answer: string }[];
    cv: { name: string; mime_type: string | null; size: number };
    others: {
        id: number;
        job: { id: number; title: string };
        stage: HiringStage;
        created_at: string;
    }[];
    notes: {
        id: number;
        user: Person | null;
        stage: HiringStage | null;
        body: string | null;
        created_at: string;
    }[];
    can_hire: boolean;
};
