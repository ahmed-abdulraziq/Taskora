import {
    BadgePercent,
    Banknote,
    BookOpen,
    BookText,
    Boxes,
    Briefcase,
    BriefcaseBusiness,
    Building2,
    CalendarDays,
    ChartColumn,
    ClipboardCheck,
    Clock,
    FileCheck,
    FileQuestion,
    FileSignature,
    FileText,
    Fingerprint,
    FolderOpen,
    Gauge,
    HandCoins,
    Handshake,
    HardDrive,
    IdCard,
    Inbox,
    Landmark,
    Laptop,
    LayoutGrid,
    ListChecks,
    Megaphone,
    MessagesSquare,
    Network,
    PackagePlus,
    PlugZap,
    Receipt,
    ScrollText,
    Settings,
    ShieldCheck,
    Timer,
    TreePalm,
    TrendingUp,
    Truck,
    UserCog,
    UserPlus,
    Users,
    Video,
    Wallet,
} from 'lucide-react';
import { dashboard } from '@/routes';
import { index as approvals } from '@/routes/approvals';
import { index as assets } from '@/routes/assets';
import { index as audit } from '@/routes/audit';
import { index as calendar } from '@/routes/calendar';
import { index as chat } from '@/routes/chat';
import { index as clients } from '@/routes/clients';
import {
    admin as adminPanel,
    dashboard as companyDashboard,
    edit as companySettings,
} from '@/routes/company';
import { edit as companySecurity } from '@/routes/company/security';
import { show as companyStorage } from '@/routes/company/storage';
import { index as departments } from '@/routes/departments';
import {
    index as erpHome,
    me as erpMe,
    settings as erpSettings,
} from '@/routes/erp';
import { index as erpAdvances } from '@/routes/erp/advances';
import { index as erpAttendance } from '@/routes/erp/attendance';
import { index as erpClients } from '@/routes/erp/clients';
import { index as erpContracts } from '@/routes/erp/contracts';
import { index as erpExpenses } from '@/routes/erp/expenses';
import { index as erpJournal } from '@/routes/erp/journal';
import { index as erpItems } from '@/routes/erp/items';
import { index as erpLeads } from '@/routes/erp/leads';
import { index as erpLeave } from '@/routes/erp/leave';
import { index as erpPayroll } from '@/routes/erp/payroll';
import { index as erpPayslips } from '@/routes/erp/payslips';
import { index as erpProfit } from '@/routes/erp/profit';
import { index as erpPurchases } from '@/routes/erp/purchases';
import { index as erpQuotes } from '@/routes/erp/quotes';
import { index as erpRates } from '@/routes/erp/rates';
import { index as erpStatements } from '@/routes/erp/statements';
import { index as erpStock } from '@/routes/erp/stock';
import { index as erpSuppliers } from '@/routes/erp/suppliers';
import { index as files } from '@/routes/files';
import { index as forms } from '@/routes/forms';
import { index as handbook } from '@/routes/handbook';
import { index as hiring } from '@/routes/hiring';
import { index as integrations } from '@/routes/integrations';
import { index as market } from '@/routes/market';
import { index as meetings } from '@/routes/meetings';
import { index as members } from '@/routes/members';
import { index as myTasks } from '@/routes/my-tasks';
import { show as performance } from '@/routes/performance';
import { edit as settings } from '@/routes/profile';
import { index as reports } from '@/routes/reports';
import { index as requests } from '@/routes/requests';
import { index as teams } from '@/routes/teams';
import { index as time } from '@/routes/time';
import type {
    ApprovalsBadge,
    CompanyPermission,
    CurrentCompany,
    NavItem,
} from '@/types';

/**
 * The sidebar's main menu, in the order of the UI prototype.
 * Titles are translation keys. Without a company, only the dashboard
 * (which leads to onboarding) and settings make sense. Approvals shows
 * for people who review someone's timesheets or file access requests,
 * with the number waiting. Chat shows how many messages are unread.
 * Reports shows for Owners, Admins and Managers.
 */
export function mainNavItems(
    company: CurrentCompany | null,
    approvalsBadge: ApprovalsBadge | null = null,
    chatUnread = 0,
    requestsWaiting = 0,
    handbookUnread = 0,
): NavItem[] {
    if (!company) {
        return [
            { title: 'nav.dashboard', href: dashboard(), icon: LayoutGrid },
            { title: 'nav.settings', href: settings(), icon: Settings },
        ];
    }

    return [
        { title: 'nav.dashboard', href: companyDashboard(), icon: LayoutGrid },
        { title: 'nav.teams', href: teams(), icon: Users },
        { title: 'nav.calendar', href: calendar(), icon: CalendarDays },
        { title: 'nav.time', href: time(), icon: Timer },
        { title: 'nav.myTasks', href: myTasks(), icon: ListChecks },
        {
            title: 'nav.chat',
            href: chat(),
            icon: MessagesSquare,
            badge: chatUnread > 0 ? chatUnread : undefined,
        },
        { title: 'nav.meetings', href: meetings(), icon: Video },
        { title: 'nav.files', href: files(), icon: FolderOpen },
        ...(approvalsBadge
            ? [
                  {
                      title: 'nav.approvals',
                      href: approvals(),
                      icon: ClipboardCheck,
                      badge: approvalsBadge.pending,
                  },
              ]
            : []),
        ...(company.permissions.includes('reports.view')
            ? [{ title: 'nav.reports', href: reports(), icon: ChartColumn }]
            : []),
        ...(company.role === 'guest'
            ? []
            : [
                  {
                      title: 'nav.handbook',
                      href: handbook(),
                      icon: Megaphone,
                      badge: handbookUnread > 0 ? handbookUnread : undefined,
                  },
                  {
                      title: 'nav.requests',
                      href: requests(),
                      icon: FileQuestion,
                      badge: requestsWaiting > 0 ? requestsWaiting : undefined,
                  },
                  {
                      title: 'nav.assets',
                      href: assets(),
                      icon: Laptop,
                  },
                  {
                      title: 'nav.performance',
                      href: performance(),
                      icon: TrendingUp,
                  },
              ]),
        { title: 'nav.settings', href: settings(), icon: Settings },
    ];
}

/**
 * Company administration links, each shown only with the permission for it.
 */
export function companyNavItems(
    company: CurrentCompany | null,
    marketOpen = false,
): NavItem[] {
    if (!company) {
        return [];
    }

    const items: (NavItem & { permission: CompanyPermission })[] = [
        {
            title: 'nav.admin',
            href: adminPanel(),
            icon: Gauge,
            permission: 'members.manage',
        },
        {
            title: 'nav.members',
            href: members(),
            icon: UserCog,
            permission: 'members.view',
        },
        {
            title: 'nav.departments',
            href: departments(),
            icon: Network,
            permission: 'members.view',
        },
        {
            title: 'nav.clients',
            href: clients(),
            icon: Briefcase,
            permission: 'clients.manage',
        },
        {
            title: 'nav.forms',
            href: forms(),
            icon: Inbox,
            permission: 'clients.manage',
        },
        {
            title: 'nav.hiring',
            href: hiring(),
            icon: UserPlus,
            permission: 'hiring.manage',
        },
        ...(marketOpen
            ? [
                  {
                      title: 'nav.market' as const,
                      href: market(),
                      icon: BriefcaseBusiness,
                      permission: 'market.manage' as const,
                  },
              ]
            : []),
        {
            title: 'nav.companySettings',
            href: companySettings(),
            icon: Building2,
            permission: 'company.update',
        },
        {
            title: 'nav.security',
            href: companySecurity(),
            icon: ShieldCheck,
            permission: 'company.update',
        },
        {
            title: 'nav.integrations',
            href: integrations(),
            icon: PlugZap,
            permission: 'company.update',
        },
        {
            title: 'nav.storage',
            href: companyStorage(),
            icon: HardDrive,
            permission: 'company.update',
        },
        {
            title: 'nav.auditLog',
            href: audit(),
            icon: ScrollText,
            permission: 'audit.view',
        },
    ];

    // Where a company turns the ERP on; once it's on it has its own menu.
    if (!company.erp) {
        items.push({
            title: 'nav.sectionErp',
            href: erpSettings(),
            icon: Landmark,
            permission: 'company.update',
        });
    }

    return items
        .filter((item) => company.permissions.includes(item.permission))
        .map(({ permission: _permission, ...item }) => item);
}

/**
 * The ERP's own menu, each page shown only to whoever may open it.
 * Everyone but Guests has their own page, leave, attendance, advances,
 * salary and expenses.
 */
export function erpNavItems(company: CurrentCompany | null): NavItem[] {
    if (!company?.erp) {
        return [];
    }

    const can = (permission: CompanyPermission) =>
        company.permissions.includes(permission);
    const sales = can('erp.sales');
    const payroll = can('erp.payroll');
    const items: (NavItem & { show: boolean })[] = [
        {
            title: 'nav.erpDashboard',
            href: erpHome(),
            icon: LayoutGrid,
            exact: true,
            show: sales,
        },
        { title: 'nav.erpMe', href: erpMe(), icon: IdCard, show: true },
        {
            title: 'nav.erpLeave',
            href: erpLeave(),
            icon: TreePalm,
            show: true,
        },
        {
            title: 'nav.erpAttendance',
            href: erpAttendance(),
            icon: Fingerprint,
            show: true,
        },
        {
            title: 'nav.erpAdvances',
            href: erpAdvances(),
            icon: HandCoins,
            show: true,
        },
        {
            title: 'nav.erpPayslips',
            href: erpPayslips(),
            icon: Wallet,
            show: true,
        },
        {
            title: 'nav.erpPayroll',
            href: erpPayroll(),
            icon: Banknote,
            show: payroll,
        },
        {
            title: 'nav.erpContracts',
            href: erpContracts(),
            icon: FileSignature,
            show: payroll,
        },
        {
            title: 'nav.erpLeads',
            href: erpLeads(),
            icon: Handshake,
            show: sales,
        },
        {
            title: 'nav.erpQuotes',
            href: erpQuotes(),
            icon: FileText,
            show: sales,
        },
        {
            title: 'nav.erpStatements',
            href: erpStatements(),
            icon: FileCheck,
            show: sales,
        },
        {
            title: 'nav.erpExpenses',
            href: erpExpenses(),
            icon: Receipt,
            show: true,
        },
        {
            title: 'nav.erpProfit',
            href: erpProfit(),
            icon: BadgePercent,
            show: company.erp.profit,
        },
        {
            title: 'nav.erpJournal',
            href: erpJournal(),
            icon: BookText,
            show: can('erp.finance'),
        },
        {
            title: 'nav.erpClients',
            href: erpClients(),
            icon: Briefcase,
            show: sales,
        },
        {
            title: 'nav.erpItems',
            href: erpItems(),
            icon: BookOpen,
            show: sales,
        },
        {
            title: 'nav.erpStock',
            href: erpStock(),
            icon: Boxes,
            show: company.erp.stock,
        },
        {
            title: 'nav.erpPurchases',
            href: erpPurchases(),
            icon: PackagePlus,
            show: company.erp.stock,
        },
        {
            title: 'nav.erpSuppliers',
            href: erpSuppliers(),
            icon: Truck,
            show: company.erp.stock,
        },
        { title: 'nav.erpRates', href: erpRates(), icon: Clock, show: sales },
        {
            title: 'nav.erpSettings',
            href: erpSettings(),
            icon: Settings,
            show: can('company.update') || can('erp.finance'),
        },
    ];

    return items
        .filter((item) => item.show)
        .map(({ show: _show, ...item }) => item);
}
