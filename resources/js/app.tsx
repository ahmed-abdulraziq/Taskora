import '@fontsource-variable/inter';
import '@fontsource/ibm-plex-sans-arabic/400.css';
import '@fontsource/ibm-plex-sans-arabic/500.css';
import '@fontsource/ibm-plex-sans-arabic/600.css';
import '@fontsource/ibm-plex-sans-arabic/700.css';
import './i18n';
import { createInertiaApp } from '@inertiajs/react';
import { LocaleProvider } from '@/components/locale-provider';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import PlatformLayout from '@/layouts/platform-layout';
import SettingsLayout from '@/layouts/settings/layout';

const appName = import.meta.env.VITE_APP_NAME || 'Taskora';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'welcome':
            case name.startsWith('legal/'):
            case name === 'files/shared':
            case name === 'erp/shared':
            case name === 'clients/shared':
            case name === 'forms/public':
            case name.startsWith('freelance/'):
            case name === 'hiring/public':
            case name === 'hiring/apply':
            case name === 'meetings/rsvp':
                return null;
            case name.startsWith('auth/'):
            case name.startsWith('invitations/'):
            case name === 'companies/create':
            case name === 'companies/deleted':
            case name === 'companies/suspended':
                return AuthLayout;
            case name.startsWith('platform/'):
                return [AppLayout, PlatformLayout];
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <LocaleProvider>
                <TooltipProvider delayDuration={0}>
                    {app}
                    <Toaster />
                </TooltipProvider>
            </LocaleProvider>
        );
    },
    progress: {
        color: '#4F46E5',
    },
});

// This will set light / dark mode on load...
initializeTheme();
