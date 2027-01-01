import type { Person } from './projects';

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
    uses_stock: boolean;
    remind_clients: boolean;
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
        repeat: StatementRepeat | null;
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

/** A statement that comes back: a draft is made on its next day. */
export type StatementRepeat = {
    frequency: 'monthly' | 'quarterly' | 'yearly';
    covers: 'current' | 'previous' | null;
    next_on: string;
    ends_on: string | null;
};

export type StatementRepeatRow = StatementRepeat & {
    id: number;
    document_id: number;
    client: string | null;
    title: string | null;
    total: Amount;
    currency: string;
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
    /** Whether its quantity is kept. */
    tracks_stock: boolean;
    on_hand: Amount;
    low_at: Amount | null;
};

export type StockItem = {
    id: number;
    name: string;
    sku: string | null;
    unit: string | null;
    on_hand: Amount;
    stock_value: Amount;
    /** The average cost of one; null before any came. */
    unit_cost: Amount | null;
    low_at: Amount | null;
    low: boolean;
    archived: boolean;
};

export type StockReason =
    | 'opening'
    | 'received'
    | 'returned'
    | 'sold'
    | 'unsold'
    | 'counted'
    | 'damaged'
    | 'used';

export type StockMovement = {
    id: number;
    reason: StockReason;
    day: string;
    /** Below zero for what left. */
    quantity: Amount;
    value: Amount;
    on_hand: Amount;
    note: string | null;
    item: { id: number; name: string; unit: string | null };
    document: { id: number; number: string | null } | null;
    purchase: { id: number; number: string | null } | null;
    project: ErpProjectRef | null;
    by: string | null;
};

export type Supplier = {
    id: number;
    name: string;
    contact_name: string | null;
    email: string | null;
    phone: string | null;
    tax_number: string | null;
    address: string | null;
    note: string | null;
    archived: boolean;
};

export type PurchaseStatus = 'draft' | 'ordered' | 'received' | 'cancelled';

export type PurchaseRow = {
    id: number;
    number: string | null;
    status: PurchaseStatus;
    supplier: { id: number; name: string };
    supplier_ref: string | null;
    currency: string;
    ordered_on: string | null;
    expected_on: string | null;
    late: boolean;
    total: Amount;
    paid_total: Amount;
    /** Below zero when the supplier owes some back. */
    balance: Amount;
};

export type PurchaseLine = {
    id: number;
    item_id: number;
    description: string;
    unit: string | null;
    quantity: Amount;
    received: Amount;
    unit_price: Amount;
    tax_rate: Amount;
    net: Amount;
    unit_cost: Amount | null;
    on_hand: Amount;
};

export type Purchase = Omit<PurchaseRow, 'supplier'> & {
    supplier: Supplier;
    extra_costs: Amount;
    subtotal: Amount;
    tax_total: Amount;
    note: string | null;
    created_by: string | null;
    lines: PurchaseLine[];
    payments: {
        id: number;
        amount: Amount;
        paid_on: string;
        method: PaymentMethod;
        reference: string | null;
    }[];
    movements: StockMovement[];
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
    /** What it pays as it goes on, and nothing after. */
    pay_steps: { days: number; percent: string }[];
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
    /** Null when it wasn't checked. */
    from: 'office' | 'home' | null;
    place: string | null;
    device: string | null;
    /** They clocked out without being seen at the company. */
    left_elsewhere: boolean;
};

export type AttendanceCheck =
    | 'none'
    | 'location'
    | 'device'
    | 'either'
    | 'both';

/** What the clock needs from this person on this device. */
export type ClockNeeds = {
    mode: AttendanceCheck;
    uses_location: boolean;
    uses_device: boolean;
    asks_location: boolean;
    device: 'approved' | 'waiting' | null;
    home: boolean;
};

export type WorkPlace = {
    id: number;
    name: string;
    latitude: number;
    longitude: number;
    radius: number;
};

export type AttendanceDevice = {
    id: number;
    name: string;
    /** Whose it is; everyone's when null. */
    user: ErpPersonRef | null;
    approved: boolean;
    last_used_at: string | null;
    this_one: boolean;
};

export type HomeRequest = {
    id: number;
    user: ErpPersonRef | null;
    starts_on: string;
    /** Null until further notice. */
    ends_on: string | null;
    /** ISO days, null for every day. */
    weekdays: number[] | null;
    reason: string | null;
    status: LeaveStatus;
    reviewer: { id: number; name: string } | null;
    review_note: string | null;
    can: { review: boolean; cancel: boolean };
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
    /** Approved to work from home. */
    home: boolean;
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
    home: number;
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
        /** Taken off a salary, so it can't be removed on its own. */
        by_payroll: boolean;
    }[];
    can: {
        review: boolean;
        cancel: boolean;
        pay: boolean;
        repay: boolean;
        remove_repayment: boolean;
    };
};

export type PayrollInsurance =
    | 'sa_before'
    | 'sa_new'
    | 'sa_foreign'
    | 'eg_insurance';

export type PayrollScheme = PayrollInsurance | 'eg_tax';

export type ContractAlert = {
    kind:
        | 'none'
        | 'finished'
        | 'inactive'
        | 'ending'
        | 'probation'
        | 'no_iban'
        | 'id_ending'
        | 'id_expired';
    date: string | null;
};

export type Contract = {
    id: number;
    kind: 'open' | 'fixed';
    job_title: string | null;
    starts_on: string;
    ends_on: string | null;
    probation_ends_on: string | null;
    currency: string;
    basic: Amount;
    housing: Amount;
    transport: Amount;
    other: Amount;
    gross: Amount;
    insurance: PayrollInsurance | null;
    insurance_wage: Amount | null;
    taxed: boolean;
    note: string | null;
    end_reason: string | null;
    ended: boolean;
    state: 'upcoming' | 'active' | 'finished';
    file_name: string | null;
    /** A salary was approved on it, so its amounts are fixed. */
    used?: boolean;
    settlement?: { id: number; status: PayrollStatus; total: Amount } | null;
};

export type EmployeeFile = {
    id_number: string | null;
    id_expires_on: string | null;
    bank_name: string | null;
    iban: string | null;
};

export type PayrollStatus = 'draft' | 'approved' | 'paid';

export type Payroll = {
    id: number;
    month: string;
    status: PayrollStatus;
    currency: string;
    people: number;
    gross: Amount;
    deductions: Amount;
    net: Amount;
    employer: Amount;
    /** The last day an absence was counted, when absence is. */
    counted_to: string | null;
    month_over: boolean;
    approver: { id: number; name: string } | null;
    approved_on: string | null;
    paid_on: string | null;
    method: PaymentMethod | null;
    reference: string | null;
};

export type PayslipLineKind =
    | 'basic'
    | 'housing'
    | 'transport'
    | 'other'
    | 'overtime'
    | 'addition'
    | 'absence'
    | 'unpaid_leave'
    | 'sick_leave'
    | 'insurance'
    | 'tax'
    | 'levy'
    | 'advance'
    | 'deduction'
    | 'employer_insurance';

export type PayslipLine = {
    id: number;
    kind: PayslipLineKind;
    side: 'earning' | 'deduction' | 'employer';
    manual: boolean;
    label: string | null;
    amount: Amount;
};

export type Payslip = {
    id: number;
    month: string;
    status: PayrollStatus;
    paid_on: string | null;
    currency: string;
    user: { id: number; name: string; avatar_url: string | null } | null;
    person_name: string;
    job_title: string | null;
    gross: Amount;
    deductions: Amount;
    net: Amount;
    employer: Amount;
    advance_amount: Amount | null;
    /** Hours by when they were worked. */
    overtime: Partial<Record<OvertimeKind, string>>;
    facts: {
        basis: number;
        days: number;
        absent_days: number;
        unpaid_days: number;
        /** Leave paid below the whole wage, by what it pays. */
        reduced_days: { percent: string; days: number }[];
        /** Found in the attendance, and not paid on their own. */
        extra_hours: { day: number; rest: number } | null;
        late_days: number;
        late_minutes: number;
        insurance: {
            scheme: string;
            employee: string;
            employer: string;
        } | null;
        insurance_wage: Amount | null;
        yearly_taxable: Amount | null;
        warnings: ('inactive' | 'no_rate' | 'negative')[];
    };
    lines: PayslipLine[];
    can: { change: boolean };
};

export type OvertimeKind = 'day' | 'night' | 'rest';

export type PayBase = 'basic' | 'gross';

export type PayRules = {
    overtime: { hours: string; base: PayBase } & Record<OvertimeKind, string>;
    service: {
        award: boolean;
        base: PayBase;
        bands: { to: string | null; months: string }[];
        resigned: { years: string; percent: string; over: boolean }[];
        long_term: string | null;
    };
};

/** The company as its bank knows it. */
export type WagesFile = {
    bank: string;
    account: string;
    establishment: string;
    labor_id: string;
};

/** Whether a month has a wages file, and who it leaves out. */
export type WagesCheck = {
    ready: boolean;
    people: number;
    left_out: { name: string; why: ('nothing' | 'id' | 'iban' | 'name')[] }[];
    unknown_bank: string[];
};

export type LeavingReason =
    | 'ended'
    | 'resigned'
    | 'resigned_full'
    | 'dismissed'
    | 'long_term'
    | 'after_sixty';

export type SettlementLine = {
    kind: 'addition' | 'deduction';
    label: string;
    amount: Amount;
};

export type SettlementStart = {
    service_from: string;
    left_on: string;
    leave_days: number;
    leave_type: string | null;
    unpaid_days: number;
};

export type Settlement = {
    id: number;
    contract_id: number;
    user: { id: number; name: string; avatar_url: string | null } | null;
    person_name: string;
    job_title: string | null;
    status: PayrollStatus;
    currency: string;
    reason: LeavingReason;
    service_from: string;
    left_on: string;
    excluded_days: number;
    wage: Amount;
    award: Amount;
    leave_days: number;
    leave_pay: Amount;
    lines: SettlementLine[];
    advances: Amount;
    total: Amount;
    facts: {
        years: number;
        days: number;
        months: string;
        percent: string;
        steps: { years: string; months: string; amount: Amount }[];
        due_on: string | null;
        leave_wage: Amount;
        /** Advances past what this covers. */
        owed: Amount;
    };
    note: string | null;
    approver: { id: number; name: string } | null;
    approved_on: string | null;
    paid_on: string | null;
    method: PaymentMethod | null;
    reference: string | null;
    can: { change: boolean };
};

export type PayrollSettings = {
    country: 'SA' | 'EG' | null;
    day_basis: '30' | 'calendar';
    deducts_absence: boolean;
    pay_rules: PayRules;
    wages_file: WagesFile | null;
    attendance_on: boolean;
    reviewer: string | null;
    reviewed_on: string | null;
};

export type InsuranceRates = {
    employee: string;
    employer: string;
    min: string | null;
    max: string | null;
};

export type TaxRates = {
    exemption: string;
    levy: string;
    brackets: { to: string | null; percent: string }[];
    floors: { over: string; percent: string }[];
};

export type PayrollRate = {
    id: number;
    scheme: PayrollScheme;
    effective_from: string;
} & (
    | { is_tax: false; data: InsuranceRates }
    | { is_tax: true; data: TaxRates }
);

export type MyErp = {
    currency: string;
    attendance: {
        enabled: boolean;
        open: AttendanceEntry | null;
        today: AttendanceDay | null;
        totals: AttendanceTotals;
        check: ClockNeeds;
    };
    leave: {
        balances: (LeaveBalance & { name: string })[];
        next: LeaveRequest[];
    };
    advances: { outstanding: Amount };
    /** Their last approved one. */
    payslip: Payslip | null;
    expenses: { waiting: number; to_reimburse: Amount };
    review: {
        leave: number;
        home: number;
        devices: number;
        advances: number;
        expenses: number;
    };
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
        /** Products sold or used, at what they cost. */
        goods: Amount | null;
        uncosted_seconds: number | null;
    })[];
    clients: (ErpResult & { client: { id: number; name: string } | null })[];
    totals: ErpResult & {
        seconds: number;
        labor: Amount | null;
        expenses: Amount | null;
        /** Products sold or used, at what they cost. */
        goods: Amount | null;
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

export type LeadStage =
    | 'new'
    | 'contacted'
    | 'interested'
    | 'quoted'
    | 'won'
    | 'lost';

export type LeadSource =
    | 'referral'
    | 'website'
    | 'social'
    | 'ad'
    | 'call'
    | 'event'
    | 'other';

export type Lead = {
    id: number;
    name: string;
    contact_name: string | null;
    email: string | null;
    phone: string | null;
    source: LeadSource | null;
    stage: LeadStage;
    value: Amount | null;
    owner: Person | null;
    next_step: string | null;
    next_on: string | null;
    /** To get back to today, or late. */
    due: boolean;
    note: string | null;
    lost_reason: string | null;
    closed_at: string | null;
    created_at: string;
};

export type LeadDetails = Lead & {
    client: { id: number; name: string } | null;
    quotes: ErpDocumentRow[];
    notes: {
        id: number;
        stage: LeadStage | null;
        body: string | null;
        by: { id: number; name: string } | null;
        created_at: string;
    }[];
};
