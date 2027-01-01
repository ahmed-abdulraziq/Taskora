import { Link, usePage } from '@inertiajs/react';
import AppLogo from '@/components/app-logo';
import { SectionSwitch } from '@/components/erp/section-switch';
import { NavMain } from '@/components/nav-main';
import { NavProjects } from '@/components/nav-projects';
import { NavUser } from '@/components/nav-user';
import { SearchDialog } from '@/components/search-dialog';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { WorkspaceSwitcher } from '@/components/workspace-switcher';
import { useLocale } from '@/hooks/use-locale';
import { useCompany } from '@/hooks/use-company';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { companyNavItems, erpNavItems, mainNavItems } from '@/lib/navigation';
import { dashboard } from '@/routes';
import { index as erpHome } from '@/routes/erp';

/** Translation key of the company administration menu's title. */
const COMPANY_MENU = 'nav.company';

/** And of the ERP's menu. */
const ERP_MENU = 'nav.sectionErp';

export function AppSidebar() {
    const { direction } = useLocale();
    const { company } = useCompany();
    const { approvals, chatUnread, requestsWaiting, handbookUnread, market } =
        usePage().props;
    const items = mainNavItems(
        company,
        approvals,
        chatUnread,
        requestsWaiting,
        handbookUnread,
    );
    const adminItems = companyNavItems(company, market);
    const erpItems = erpNavItems(company);
    const { isCurrentOrParentUrl } = useCurrentUrl();
    // The ERP has a menu of its own.
    const inErp = !!company?.erp && isCurrentOrParentUrl(erpHome());

    return (
        // The sidebar sits on the reading-start side: right in Arabic,
        // left in English.
        <Sidebar
            collapsible="icon"
            variant="inset"
            side={direction === 'rtl' ? 'right' : 'left'}
        >
            <SidebarHeader className="gap-3">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
                <WorkspaceSwitcher />
                {company?.erp && <SectionSwitch inErp={inErp} />}
                <SearchDialog items={[...items, ...adminItems, ...erpItems]} />
            </SidebarHeader>

            <SidebarContent>
                {inErp ? (
                    <NavMain items={erpItems} label={ERP_MENU} />
                ) : (
                    <>
                        <NavMain items={items} />
                        {adminItems.length > 0 && (
                            <NavMain items={adminItems} label={COMPANY_MENU} />
                        )}
                        {company && <NavProjects />}
                    </>
                )}
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
