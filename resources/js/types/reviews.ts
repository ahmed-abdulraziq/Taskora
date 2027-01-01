import type { PerformanceNumbers, PerformancePeriod } from './performance';
import type { Person } from './projects';

export type ReviewLevel = 'exceeds' | 'meets' | 'partly' | 'below';

export type ReviewSummary = {
    id: number;
    /** Months, as 2027-01. */
    from: string;
    to: string;
    reviewer: string;
    level: ReviewLevel | null;
    /** Null is a draft only its writer sees. */
    shared_at: string | null;
    acknowledged_at: string | null;
};

export type PerformanceReview = ReviewSummary & {
    person: Person;
    strengths: string | null;
    improve: string | null;
    goals: string | null;
    reply: string | null;
    numbers: { periods: PerformancePeriod[]; total: PerformanceNumbers } | null;
    can: { write: boolean; take_back: boolean; acknowledge: boolean };
};
