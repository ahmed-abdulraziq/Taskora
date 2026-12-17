import type { Auth } from '@/types/auth';
import type {
    CompanySummary,
    CurrentCompany,
    SocialProviderOption,
} from '@/types/company';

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
            socialProviders: SocialProviderOption[];
            turnstileSiteKey: string | null;
            [key: string]: unknown;
        };
    }
}
