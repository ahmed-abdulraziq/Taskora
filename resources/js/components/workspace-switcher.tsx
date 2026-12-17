import { Link, usePage } from '@inertiajs/react';
import { Building2, Check, ChevronsUpDown, Plus } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useLocale } from '@/hooks/use-locale';
import { useIsMobile } from '@/hooks/use-mobile';
import { onboarding } from '@/routes';
import { dashboard as companyDashboard } from '@/routes/company';

function CompanyMark({
    name,
    logoUrl,
}: {
    name: string;
    logoUrl: string | null;
}) {
    return logoUrl ? (
        <img
            src={logoUrl}
            alt=""
            className="size-8 shrink-0 rounded-lg border bg-background object-contain"
        />
    ) : (
        <span className="flex aspect-square size-8 shrink-0 items-center justify-center rounded-lg bg-violet-500 text-sm font-semibold text-white">
            {name.trim().charAt(0).toUpperCase() || (
                <Building2 className="size-4" />
            )}
        </span>
    );
}

/**
 * The current company, and a menu to switch to another one or create one.
 */
export function WorkspaceSwitcher() {
    const { t } = useTranslation();
    const { currentCompany, companies } = usePage().props;
    const { state } = useSidebar();
    const isMobile = useIsMobile();
    const { direction } = useLocale();

    return (
        <SidebarMenu>
            <SidebarMenuItem>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <SidebarMenuButton
                            size="lg"
                            className="border bg-background shadow-xs"
                            tooltip={{
                                children:
                                    currentCompany?.name ?? t('nav.noCompany'),
                            }}
                            data-test="workspace-switcher"
                        >
                            <CompanyMark
                                name={currentCompany?.name ?? ''}
                                logoUrl={currentCompany?.logo_url ?? null}
                            />
                            <span className="grid flex-1 text-start leading-tight">
                                <span className="text-[11px] text-muted-foreground">
                                    {t('nav.workspace')}
                                </span>
                                <span className="truncate text-xs font-medium">
                                    {currentCompany?.name ?? t('nav.noCompany')}
                                </span>
                            </span>
                            <ChevronsUpDown className="ms-auto size-4 text-muted-foreground" />
                        </SidebarMenuButton>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        className="w-(--radix-dropdown-menu-trigger-width) min-w-56 rounded-lg"
                        align="start"
                        side={
                            isMobile
                                ? 'bottom'
                                : state === 'collapsed'
                                  ? direction === 'rtl'
                                      ? 'left'
                                      : 'right'
                                  : 'bottom'
                        }
                    >
                        {companies.length > 0 && (
                            <>
                                <DropdownMenuLabel className="text-xs text-muted-foreground">
                                    {t('nav.switchCompany')}
                                </DropdownMenuLabel>
                                {companies.map((company) => (
                                    <DropdownMenuItem
                                        key={company.slug}
                                        asChild
                                    >
                                        <Link
                                            href={companyDashboard(
                                                company.slug,
                                            )}
                                            className="flex items-center gap-2"
                                        >
                                            <CompanyMark
                                                name={company.name}
                                                logoUrl={company.logo_url}
                                            />
                                            <span className="grid flex-1 leading-tight">
                                                <span className="truncate text-sm">
                                                    {company.name}
                                                </span>
                                                <span className="text-xs text-muted-foreground">
                                                    {t(`roles.${company.role}`)}
                                                </span>
                                            </span>
                                            {company.slug ===
                                                currentCompany?.slug && (
                                                <Check className="size-4" />
                                            )}
                                        </Link>
                                    </DropdownMenuItem>
                                ))}
                                <DropdownMenuSeparator />
                            </>
                        )}
                        <DropdownMenuItem asChild>
                            <Link
                                href={onboarding()}
                                className="flex items-center gap-2"
                            >
                                <Plus className="size-4" />
                                {t('nav.newCompany')}
                            </Link>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </SidebarMenuItem>
        </SidebarMenu>
    );
}
