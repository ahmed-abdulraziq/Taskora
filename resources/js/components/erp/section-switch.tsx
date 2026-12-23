import { Link } from '@inertiajs/react';
import { Landmark, LayoutGrid } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { cn } from '@/lib/utils';
import { dashboard as companyDashboard } from '@/routes/company';
import { index as erpHome } from '@/routes/erp';

/**
 * Switches the menu between the company's work and its ERP, once the ERP
 * is on. Each side has its own dashboard and pages.
 */
export function SectionSwitch({ inErp }: { inErp: boolean }) {
    const { t } = useTranslation();
    const { state, isMobile } = useSidebar();
    const sections = [
        {
            title: t('nav.sectionWork'),
            href: companyDashboard(),
            icon: LayoutGrid,
            active: !inErp,
        },
        {
            title: t('nav.sectionErp'),
            href: erpHome(),
            icon: Landmark,
            active: inErp,
        },
    ];

    // Folded to icons, only the way to the other side is left.
    if (state === 'collapsed' && !isMobile) {
        const other = inErp ? sections[0] : sections[1];

        return (
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        asChild
                        tooltip={{ children: other.title }}
                    >
                        <Link href={other.href}>
                            <other.icon />
                            <span>{other.title}</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        );
    }

    return (
        <nav
            aria-label={t('nav.sections')}
            className="grid grid-cols-2 gap-1 rounded-lg bg-sidebar-accent/60 p-1"
        >
            {sections.map((section) => (
                <Link
                    key={section.title}
                    href={section.href}
                    aria-current={section.active ? 'true' : undefined}
                    className={cn(
                        'flex items-center justify-center gap-1.5 rounded-md px-2 py-1.5 text-xs font-medium transition-colors',
                        section.active
                            ? 'bg-background text-foreground shadow-xs'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    <section.icon className="size-3.5" />
                    {section.title}
                </Link>
            ))}
        </nav>
    );
}
