import type { Auth } from '@/types/auth';
import type { NotificationItem } from '@/types/collaboration';
import type {
    CompanySummary,
    CurrentCompany,
    SocialProviderOption,
} from '@/types/company';
import type { ProjectSummary } from '@/types/projects';
import type { ApprovalsBadge, TimerState } from '@/types/time';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            currentCompany: CurrentCompany | null;
            companies: CompanySummary[];
            projects: ProjectSummary[];
            socialProviders: SocialProviderOption[];
            /** Whether the freelancer marketplace is there for this visitor. */
            market: boolean;
            turnstileSiteKey: string | null;
            timer: TimerState | null;
            approvals: ApprovalsBadge | null;
            requestsWaiting: number;
            handbookUnread: number;
            chatUnread: number;
            notificationsUnread: number;
            notificationFeed?: NotificationItem[];
            [key: string]: unknown;
        };
    }
}
