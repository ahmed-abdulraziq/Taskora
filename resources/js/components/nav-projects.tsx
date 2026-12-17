import { FolderKanban } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuItem,
} from '@/components/ui/sidebar';

/**
 * The project list under the main menu. Projects arrive in Phase 2; until
 * then it shows an empty state in the same place as the design.
 */
export function NavProjects() {
    const { t } = useTranslation();

    return (
        <SidebarGroup className="px-2 group-data-[collapsible=icon]:hidden">
            <SidebarGroupLabel>{t('nav.projects')}</SidebarGroupLabel>
            <SidebarMenu>
                <SidebarMenuItem>
                    <div className="flex items-center gap-2 rounded-md px-2 py-2 text-xs text-muted-foreground">
                        <FolderKanban className="size-4 shrink-0" />
                        <span>{t('nav.noProjects')}</span>
                    </div>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarGroup>
    );
}
