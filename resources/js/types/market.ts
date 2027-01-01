export const SPECIALTIES = [
    'development',
    'design',
    'writing',
    'marketing',
    'media',
    'engineering',
    'business',
    'support',
    'training',
    'other',
] as const;
export type Specialty = (typeof SPECIALTIES)[number];

export type MarketSide = 'company' | 'freelancer';
export type MarketOfferStatus = 'sent' | 'withdrawn' | 'declined' | 'accepted';
export type MarketAgreementStatus =
    | 'proposed'
    | 'active'
    | 'delivered'
    | 'completed'
    | 'cancelled';

/** How those who worked with someone rated them. */
export type Reputation = {
    rating: number | null;
    reviews: number;
    done: number;
};

type ProjectFacts = {
    id: number;
    title: string;
    description: string;
    specialty: Specialty;
    skills: string[];
    budget_min: string;
    budget_max: string;
    currency: string;
    days: number;
    closes_on: string;
    /** False once it's closed, someone is picked or its last day passed. */
    takes_offers: boolean;
    offers: number;
    posted_on: string;
};

/** Work a company posted, as anyone sees it. */
export type MarketProject = ProjectFacts & {
    company: { name: string; logo_url: string | null } & Reputation;
};

/** The same, as its company sees it. */
export type PostedProject = ProjectFacts & {
    status: 'open' | 'closed' | 'awarded';
    /** Taken down by the platform. */
    hidden: boolean;
    url: string;
    agreement?: {
        status: MarketAgreementStatus;
        freelancer: string;
        due_on: string;
    } | null;
};

export type Freelancer = Reputation & {
    id: number;
    slug: string;
    name: string;
    avatar_url: string | null;
    headline: string;
    specialty: Specialty;
    skills: string[];
    bio: string;
    city: string | null;
    available: boolean;
    verified: boolean;
    since: string;
};

export type FreelancerWork = {
    title: string;
    text: string | null;
    url: string | null;
};

export type FreelancerReview = {
    id: number;
    rating: number;
    body: string | null;
    from: string | null;
    created_at: string;
};

export type FreelancerProfile = {
    slug: string;
    headline: string;
    specialty: Specialty;
    skills: string[];
    bio: string;
    city: string | null;
    works: FreelancerWork[];
    published: boolean;
    available: boolean;
    hidden: boolean;
    verify_status: 'pending' | 'approved' | 'rejected' | null;
};

type OfferFacts = {
    id: number;
    amount: string;
    days: number;
    message: string;
    status: MarketOfferStatus;
    created_at: string;
};

/** Who sent an offer; slug is null once they took their page down. */
export type OfferFreelancer = Reputation & {
    name: string;
    avatar_url: string | null;
    headline: string | null;
    verified: boolean;
    slug: string | null;
};

export type ReceivedOffer = OfferFacts & { freelancer: OfferFreelancer };

/** One of a freelancer's own offers. */
export type SentOffer = OfferFacts & {
    project: { title: string; currency: string };
    company: string | null;
    agreement: MarketAgreementStatus | null;
    /** Someone else was picked. */
    lost: boolean;
};

export type MarketFile = { name: string; size: number };

export type MarketMessage = {
    id: number;
    mine: boolean;
    author: string | null;
    body: string | null;
    file: MarketFile | null;
    created_at: string;
};

export type MarketDelivery = {
    id: number;
    note: string;
    response: 'accepted' | 'changes' | null;
    response_note: string | null;
    file: MarketFile | null;
    created_at: string;
};

export type MarketAgreement = {
    id: number;
    amount: string;
    currency: string;
    deliverables: string;
    due_on: string;
    /** Sent back when agreeing, so nobody agrees to unseen terms. */
    revision: number;
    status: MarketAgreementStatus;
    started_at: string | null;
    completed_at: string | null;
    cancelled_side: MarketSide | null;
    cancel_reason: string | null;
    paid_at: string | null;
    received_at: string | null;
    has_expense: boolean;
    project: { id: number; name: string; url: string | null } | null;
    deliveries: MarketDelivery[];
    reviews: {
        mine: boolean;
        rating: number;
        body: string | null;
        shown: boolean;
    }[];
    can_review: boolean;
    review_until: string | null;
};

/** An offer's page, the same for both of its sides. */
export type OfferPageProps = {
    side: MarketSide;
    offer: ReceivedOffer & { lost: boolean };
    project: MarketProject;
    messages: MarketMessage[];
    agreement: MarketAgreement | null;
    can: { talk: boolean; edit_offer: boolean; propose: boolean };
    /** Where the work can happen; empty for the freelancer. */
    work_projects: { id: number; name: string }[];
    max_file_mb: number;
};
