export type CompanyRole = 'owner' | 'admin' | 'manager' | 'member' | 'guest';

export type CompanyPermission =
    | 'company.update'
    | 'company.delete'
    | 'company.export'
    | 'company.transfer'
    | 'members.view'
    | 'members.invite'
    | 'members.manage'
    | 'departments.manage'
    | 'projects.create'
    | 'projects.view-all'
    | 'projects.manage-all'
    | 'projects.delete'
    | 'teams.manage'
    | 'reports.view'
    | 'timesheets.manage'
    | 'usage.view'
    | 'files.manage'
    | 'meetings.manage'
    | 'chat.manage'
    | 'audit.view'
    | 'clients.manage'
    | 'hiring.manage'
    | 'market.manage'
    | 'requests.manage'
    | 'handbook.manage'
    | 'assets.manage'
    | 'erp.sales'
    | 'erp.expenses'
    | 'erp.finance'
    | 'erp.people'
    | 'erp.payroll'
    | 'erp.stock';

export type CurrentCompany = {
    id: number;
    name: string;
    slug: string;
    logo_url: string | null;
    role: CompanyRole;
    permissions: CompanyPermission[];
    /** The ERP section: null while it's off, and for Guests. */
    erp: { profit: boolean; stock: boolean } | null;
};

export type CompanySummary = {
    name: string;
    slug: string;
    logo_url: string | null;
    role: CompanyRole;
};

export type SocialProviderOption = {
    key: 'google' | 'microsoft';
    label: string;
};

export type Usage = {
    used: number;
    limit: number;
};

export type GettingStartedStep =
    | 'project'
    | 'tasks'
    | 'people'
    | 'client'
    | 'logo'
    | 'erp';

export type GettingStartedData = {
    steps: { key: GettingStartedStep; done: boolean }[];
    /** The key of the project to add tasks to. */
    project: string | null;
};
