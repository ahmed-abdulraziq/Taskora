import {
    Briefcase,
    Building2,
    CalendarDays,
    ChartColumn,
    ClipboardCheck,
    FolderOpen,
    Gauge,
    LayoutGrid,
    ListChecks,
    MessagesSquare,
    Network,
    PlugZap,
    ScrollText,
    Settings,
    ShieldCheck,
    Timer,
    UserCog,
    Users,
    Video,
} from 'lucide-react';
import { dashboard } from '@/routes';
import { index as approvals } from '@/routes/approvals';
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
import { index as departments } from '@/routes/departments';
import { index as files } from '@/routes/files';
import { index as integrations } from '@/routes/integrations';
import { index as meetings } from '@/routes/meetings';
import { index as members } from '@/routes/members';
import { index as myTasks } from '@/routes/my-tasks';
import { edit as settings } from '@/routes/profile';
import { index as reports } from '@/routes/reports';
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
        { title: 'nav.settings', href: settings(), icon: Settings },
    ];
}

/**
 * Company administration links, each shown only with the permission for it.
 */
export function companyNavItems(company: CurrentCompany | null): NavItem[] {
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
            title: 'nav.auditLog',
            href: audit(),
            icon: ScrollText,
            permission: 'audit.view',
        },
    ];

    return items
        .filter((item) => company.permissions.includes(item.permission))
        .map(({ permission: _permission, ...item }) => item);
}
