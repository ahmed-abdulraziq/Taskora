import { Building2, ChevronsUpDown } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';

/**
 * Shows the current company. Companies (multi-tenancy) arrive in Phase 1,
 * so for now this is a placeholder in the design's position.
 */
export function WorkspaceSwitcher() {
    const { t } = useTranslation();

    return (
        <SidebarMenu>
            <SidebarMenuItem>
                <SidebarMenuButton
                    size="lg"
                    className="border bg-background shadow-xs"
                    tooltip={{ children: t('nav.workspaceSoon') }}
                    aria-disabled="true"
                    data-test="workspace-switcher"
                >
                    <span className="flex aspect-square size-8 shrink-0 items-center justify-center rounded-lg bg-violet-500 text-white">
                        <Building2 className="size-4" />
                    </span>
                    <span className="grid flex-1 text-start leading-tight">
                        <span className="text-[11px] text-muted-foreground">
                            {t('nav.workspace')}
                        </span>
                        <span className="truncate text-xs font-medium">
                            {t('nav.workspaceSoon')}
                        </span>
                    </span>
                    <ChevronsUpDown className="ms-auto size-4 text-muted-foreground" />
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    );
}
