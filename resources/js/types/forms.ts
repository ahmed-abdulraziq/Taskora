export type FormAsk = 'email' | 'phone' | 'organization';
export type FormAskMode = 'required' | 'optional' | 'hidden';

export type FormQuestion = {
    id: string;
    label: string;
    type: 'text' | 'long' | 'choice';
    required: boolean;
    options: string[];
};

/** A public form: what it asks, and where its answers go. */
export type RequestForm = {
    id: number;
    name: string;
    intro: string | null;
    thanks: string | null;
    target: 'lead' | 'task';
    project: { id: number; key: string; name: string } | null;
    owner: { id: number; name: string } | null;
    asks: Record<FormAsk, FormAskMode>;
    questions: FormQuestion[];
    open: boolean;
    /** False while there's nowhere to put an answer. */
    takes_answers: boolean;
    entries_count: number;
    url: string;
};

/** What someone sent, and what it became. */
export type FormEntry = {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    organization: string | null;
    message: string;
    answers: { label: string; answer: string }[];
    lead: { id: number; stage: string } | null;
    task: { project: string; ref: string; done: boolean } | null;
    created_at: string;
};

export type FormOptions = {
    leads: boolean;
    projects: { id: number; key: string; name: string }[];
    sellers: { id: number; name: string }[];
    members: { id: number; name: string }[];
};
