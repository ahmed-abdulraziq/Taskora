import {
    CalendarDays,
    LayoutGrid,
    ListChecks,
    Settings,
    Timer,
    Users,
} from 'lucide-react';
import { dashboard } from '@/routes';
import { index as calendar } from '@/routes/calendar';
import { index as myTasks } from '@/routes/my-tasks';
import { edit as settings } from '@/routes/profile';
import { index as teams } from '@/routes/teams';
import { index as time } from '@/routes/time';
import type { NavItem } from '@/types';

/**
 * The sidebar's main menu, in the order of the UI prototype.
 * Titles are translation keys.
 */
export function mainNavItems(): NavItem[] {
    return [
        { title: 'nav.dashboard', href: dashboard(), icon: LayoutGrid },
        { title: 'nav.teams', href: teams(), icon: Users },
        { title: 'nav.calendar', href: calendar(), icon: CalendarDays },
        { title: 'nav.time', href: time(), icon: Timer },
        { title: 'nav.myTasks', href: myTasks(), icon: ListChecks },
        { title: 'nav.settings', href: settings(), icon: Settings },
    ];
}
