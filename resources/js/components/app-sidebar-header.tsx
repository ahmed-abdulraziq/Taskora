import { Breadcrumbs } from '@/components/breadcrumbs';
import { ChatButton } from '@/components/chat/chat-button';
import { NotificationBell } from '@/components/collaboration/notification-bell';
import { LanguageSwitcher } from '@/components/language-switcher';
import { TimerWidget } from '@/components/time/timer-widget';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    return (
        <header className="flex h-16 shrink-0 items-center gap-2 border-b border-sidebar-border/50 px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4">
            <div className="flex min-w-0 flex-1 items-center gap-2">
                <SidebarTrigger className="-ms-1 rtl:-scale-x-100" />
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            <TimerWidget />
            <ChatButton />
            <NotificationBell />
            <LanguageSwitcher variant="ghost" />
        </header>
    );
}
