import { Link, usePage } from '@inertiajs/react';
import { FolderKanban, LayoutList } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { ColorDot } from '@/components/projects/bits';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { index, show } from '@/routes/projects';

/**
 * The project list under the main menu: the active projects the user can
 * see, and a link to all of them.
 */
export function NavProjects() {
    const { t } = useTranslation();
    const { projects } = usePage().props;
    const { isCurrentOrParentUrl } = useCurrentUrl();

    return (
        <SidebarGroup className="px-2 group-data-[collapsible=icon]:hidden">
            <SidebarGroupLabel>{t('nav.projects')}</SidebarGroupLabel>
            <SidebarMenu>
                {projects.length === 0 && (
                    <SidebarMenuItem>
                        <div className="flex items-center gap-2 rounded-md px-2 py-2 text-xs text-muted-foreground">
                            <FolderKanban className="size-4 shrink-0" />
                            <span>{t('nav.noProjects')}</span>
                        </div>
                    </SidebarMenuItem>
                )}
                {projects.map((project) => {
                    const href = show({ project: project.key });

                    return (
                        <SidebarMenuItem key={project.key}>
                            <SidebarMenuButton
                                asChild
                                isActive={isCurrentOrParentUrl(href)}
                            >
                                <Link href={href} prefetch>
                                    <ColorDot
                                        color={project.color}
                                        className="mx-1"
                                    />
                                    <span className="truncate">
                                        {project.name}
                                    </span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    );
                })}
                <SidebarMenuItem>
                    <SidebarMenuButton
                        asChild
                        isActive={isCurrentOrParentUrl(index())}
                    >
                        <Link href={index()} prefetch>
                            <LayoutList />
                            <span>{t('nav.allProjects')}</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarGroup>
    );
}
