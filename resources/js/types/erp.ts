/** Amounts come as strings ("115.00"), so nothing rounds them on the way. */
export type Amount = string;

export type ErpDocumentType = 'quote' | 'statement';

export type ErpDocumentState =
    | 'draft'
    | 'issued'
    | 'accepted'
    | 'rejected'
    | 'expired'
    | 'partial'
    | 'paid'
    | 'overdue'
    | 'void';

export type LegalDetails = Partial<
    Record<
        | 'legal_name'
        | 'tax_number'
        | 'registration_number'
        | 'building'
        | 'street'
        | 'district'
        | 'city'
        | 'postal_code'
        | 'country',
        string
    >
>;

export type ErpSettings = {
    enabled: boolean;
    currency: string;
    tax_registered: boolean;
    tax_rate: Amount;
    payment_days: number;
    quote_valid_days: number;
    terms: string | null;
    legal: LegalDetails;
    leads_see_profit: boolean;
    locked_until: string | null;
};

export type ErpProjectRef = { id: number; key: string; name: string };

export type ErpDocumentRow = {
    id: number;
    type: ErpDocumentType;
    status: 'draft' | 'issued' | 'accepted' | 'rejected' | 'void';
    state: ErpDocumentState;
    number: string | null;
    title: string | null;
    client: { id: number | null; name: string } | null;
    project: ErpProjectRef | null;
    language: 'ar' | 'en';
    currency: string;
    issued_on: string | null;
    due_on: string | null;
    total: Amount;
    paid_total: Amount;
    balance: Amount;
    updated_at: string | null;
};

export type ErpParty = {
    name: string;
    contact_name?: string | null;
    contact_email?: string | null;
    legal: LegalDetails | null;
};

export type ErpDocumentLine = {
    id: number;
    kind: 'item' | 'hours' | 'expense';
    item_id: number | null;
    project_id: number | null;
    description: string;
    unit: string | null;
    quantity: string;
    unit_price: Amount;
    tax_rate: Amount;
    net: Amount;
};

/** What a document says, which its client sees too. */
export type ErpDocumentBody = {
    period_from: string | null;
    period_to: string | null;
    discount_percent: Amount;
    subtotal: Amount;
    discount_total: Amount;
    net_total: Amount;
    tax_total: Amount;
    tax_breakdown: { rate: Amount; taxable: Amount; tax: Amount }[];
    seller: ErpParty;
    buyer: ErpParty | null;
    notes: string | null;
    terms: string | null;
    responded_at: string | null;
    response_name: string | null;
    response_note: string | null;
    lines: Omit<ErpDocumentLine, 'item_id' | 'project_id' | 'kind'>[];
};

export type ErpPaper = Omit<
    ErpDocumentRow,
    'id' | 'client' | 'project' | 'updated_at'
> &
    ErpDocumentBody & { project?: ErpProjectRef | null };

export type ErpDocument = ErpDocumentRow &
    Omit<ErpDocumentBody, 'lines'> & {
        lines: ErpDocumentLine[];
        source: {
            id: number;
            type: ErpDocumentType;
            number: string | null;
        } | null;
        created_by: { id: number; name: string } | null;
        issued_at: string | null;
        viewed_at: string | null;
        voided_at: string | null;
        void_reason: string | null;
        client_link: string | null;
        payments: {
            id: number;
            amount: Amount;
            paid_on: string;
            method: PaymentMethod;
            reference: string | null;
        }[];
    };

export type PaymentMethod = 'transfer' | 'cash' | 'card' | 'cheque' | 'other';

export type CatalogItem = {
    id: number;
    kind: 'service' | 'product';
    name: string;
    sku: string | null;
    unit: string | null;
    price: Amount;
    tax_rate: Amount | null;
    description: string | null;
    archived: boolean;
};

export type ErpExpense = {
    id: number;
    user: { id: number; name: string; avatar_url: string | null } | null;
    project: ErpProjectRef | null;
    category: string;
    vendor: string | null;
    description: string | null;
    currency: string;
    amount: Amount;
    tax_amount: Amount;
    spent_on: string;
    billable: boolean;
    billed: boolean;
    reimbursable: boolean;
    status: 'submitted' | 'approved' | 'rejected' | 'reimbursed';
    reviewer: { id: number; name: string } | null;
    review_note: string | null;
    receipt: { name: string; mime_type: string | null; size: number } | null;
    can: {
        edit: boolean;
        review: boolean;
        reopen: boolean;
        reimburse: boolean;
    };
};

type ErpPersonRef = { id: number; name: string; avatar_url: string | null };

export type ErpPerson = ErpPersonRef & { department: string | null };

export type LeaveType = {
    id: number;
    name: string;
    paid: boolean;
    /** Null when it has no limit. */
    yearly_days: number | null;
    counts_weekends: boolean;
    /** The type whose balance its days also come off. */
    parent_id: number | null;
    archived: boolean;
};

export type LeaveBalance = {
    type_id: number;
    yearly: number | null;
    adjustment: number;
    /** Whether the person's year differs from the type's. */
    custom: boolean;
    total: number | null;
    used: number;
    waiting: number;
    left: number | null;
};

export type LeavePart = 'full' | 'morning' | 'afternoon';
export type LeaveStatus = 'submitted' | 'approved' | 'rejected' | 'cancelled';

export type LeaveRequest = {
    id: number;
    user: ErpPersonRef | null;
    type: { id: number; name: string };
    starts_on: string;
    ends_on: string;
    part: LeavePart;
    days: number;
    reason: string | null;
    status: LeaveStatus;
    reviewer: { id: number; name: string } | null;
    review_note: string | null;
    /** On the ones to decide: what the balance has left after it. */
    left?: number | null;
    can: { review: boolean; cancel: boolean };
};

export type AttendanceEntry = {
    id: number;
    day: string;
    in: string;
    out: string | null;
    in_at: string;
    open: boolean;
    forgotten: boolean;
    note: string | null;
    edited_by: string | null;
};

export type AttendanceStatus =
    | 'present'
    | 'late'
    | 'leave'
    | 'holiday'
    | 'off'
    | 'upcoming'
    | 'untracked'
    | 'absent';

export type AttendanceDay = {
    day: string;
    status: AttendanceStatus;
    late_minutes: number;
    seconds: number;
    leave: { name: string | null; days: number } | null;
    holiday: string | null;
    entries: AttendanceEntry[];
};

export type AttendanceTotals = {
    present: number;
    late: number;
    late_minutes: number;
    absent: number;
    leave: number;
    seconds: number;
    forgotten: number;
};

export type AdvanceStatus =
    | 'submitted'
    | 'approved'
    | 'rejected'
    | 'cancelled'
    | 'paid'
    | 'settled';

export type RepaymentMethod = 'salary' | 'cash' | 'transfer' | 'other';

export type Advance = {
    id: number;
    user: ErpPersonRef | null;
    currency: string;
    amount: Amount;
    installments: number;
    first_month: string;
    reason: string | null;
    status: AdvanceStatus;
    reviewer: { id: number; name: string } | null;
    review_note: string | null;
    paid_on: string | null;
    method: PaymentMethod | null;
    reference: string | null;
    repaid_total: Amount;
    balance: Amount;
    schedule: { month: string; amount: Amount; repaid: Amount }[];
    repayments: {
        id: number;
        amount: Amount;
        repaid_on: string;
        method: RepaymentMethod;
        note: string | null;
    }[];
    can: {
        review: boolean;
        cancel: boolean;
        pay: boolean;
        repay: boolean;
        remove_repayment: boolean;
    };
};

export type MyErp = {
    currency: string;
    attendance: {
        enabled: boolean;
        open: AttendanceEntry | null;
        today: AttendanceDay | null;
        totals: AttendanceTotals;
    };
    leave: {
        balances: (LeaveBalance & { name: string })[];
        next: LeaveRequest[];
    };
    advances: { outstanding: Amount };
    expenses: { waiting: number; to_reimburse: Amount };
    review: { leave: number; advances: number; expenses: number };
};

export type ErpResult = {
    revenue: Amount;
    cost: Amount;
    profit: Amount;
    margin: number | null;
    unbilled: Amount;
};

export type ProfitReport = {
    rows: (ErpResult & {
        project: (ErpProjectRef & { color: string }) | null;
        client: { id: number; name: string } | null;
        seconds: number;
        labor: Amount | null;
        expenses: Amount | null;
        uncosted_seconds: number | null;
    })[];
    clients: (ErpResult & { client: { id: number; name: string } | null })[];
    totals: ErpResult & {
        seconds: number;
        labor: Amount | null;
        expenses: Amount | null;
        uncosted_seconds: number | null;
    };
};

export type Paginated<Row> = {
    data: Row[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};
