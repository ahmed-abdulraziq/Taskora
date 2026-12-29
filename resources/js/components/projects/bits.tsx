import {
    Bug,
    Briefcase,
    Code,
    Database,
    Folder,
    FlaskConical,
    Globe,
    Lock,
    Megaphone,
    Palette,
    Rocket,
    Smartphone,
    Sparkles,
    Wrench,
    Repeat,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import { useLocale } from '@/hooks/use-locale';
import { colorOf } from '@/lib/colors';
import { cn } from '@/lib/utils';
import type {
    Label,
    Person,
    TaskPriority,
    TaskStatus,
    TaskType,
} from '@/types';

/** Icons a project can pick, by the name stored in projects.icon. */
export const PROJECT_ICONS: Record<string, LucideIcon> = {
    folder: Folder,
    rocket: Rocket,
    code: Code,
    smartphone: Smartphone,
    globe: Globe,
    palette: Palette,
    briefcase: Briefcase,
    database: Database,
    megaphone: Megaphone,
    sparkles: Sparkles,
};

export function ProjectIcon({
    icon,
    color,
    className,
}: {
    icon: string;
    color: string;
    className?: string;
}) {
    const Icon = PROJECT_ICONS[icon] ?? Folder;

    return (
        <span
            className={cn(
                'flex size-7 shrink-0 items-center justify-center rounded-lg',
                colorOf(color).soft,
                className,
            )}
        >
            <Icon className="size-4" />
        </span>
    );
}

export function ColorDot({
    color,
    className,
}: {
    color: string;
    className?: string;
}) {
    return (
        <span
            aria-hidden="true"
            className={cn(
                'inline-block size-2 shrink-0 rounded-full',
                colorOf(color).dot,
                className,
            )}
        />
    );
}

export function StatusBadge({ status }: { status: TaskStatus | undefined }) {
    if (!status) {
        return null;
    }

    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap',
                colorOf(status.color).soft,
            )}
        >
            <ColorDot color={status.color} />
            {status.name}
        </span>
    );
}

const PRIORITY_COLORS: Record<TaskPriority, string> = {
    low: 'gray',
    medium: 'blue',
    high: 'orange',
    urgent: 'red',
};

export function PriorityBadge({ priority }: { priority: TaskPriority }) {
    const { t } = useTranslation();

    return (
        <span
            className={cn(
                'inline-flex items-center rounded-md px-1.5 py-0.5 text-xs font-medium',
                colorOf(PRIORITY_COLORS[priority]).soft,
            )}
        >
            {t(`tasks.priorities.${priority}`)}
        </span>
    );
}

const TYPE_ICONS: Record<TaskType, LucideIcon> = {
    feature: Sparkles,
    bug: Bug,
    chore: Wrench,
    spike: FlaskConical,
};

export function TypeIcon({
    type,
    className,
}: {
    type: TaskType;
    className?: string;
}) {
    const { t } = useTranslation();
    const Icon = TYPE_ICONS[type];

    return (
        <Icon
            role="img"
            aria-label={t(`tasks.types.${type}`)}
            className={cn(
                'size-3.5 shrink-0',
                type === 'bug' ? 'text-red-500' : 'text-muted-foreground',
                className,
            )}
        />
    );
}

export function LabelChip({ label }: { label: Label }) {
    return (
        <span
            className={cn(
                'inline-flex items-center rounded px-1.5 py-0.5 text-[11px] font-medium',
                colorOf(label.color).soft,
            )}
        >
            {label.name}
        </span>
    );
}

/** On a task that comes back. */
export function RepeatMark() {
    const { t } = useTranslation();

    return (
        <Repeat
            className="size-3.5 shrink-0 text-muted-foreground"
            role="img"
            aria-label={t('tasks.repeat.badge')}
        />
    );
}

export function BlockedBadge() {
    const { t } = useTranslation();

    return (
        <span className="inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-[11px] font-medium text-red-700 ring-1 ring-red-500/40 dark:text-red-300">
            <Lock className="size-3" />
            {t('tasks.blocked')}
        </span>
    );
}

export function PersonAvatar({
    person,
    className,
    fallbackClassName,
}: {
    person: Person;
    className?: string;
    /** Styles the initials shown when there is no picture. */
    fallbackClassName?: string;
}) {
    const getInitials = useInitials();

    return (
        <Avatar className={cn('size-6 ring-2 ring-background', className)}>
            {person.avatar_url && (
                <AvatarImage src={person.avatar_url} alt={person.name} />
            )}
            <AvatarFallback className={cn('text-[10px]', fallbackClassName)}>
                {getInitials(person.name)}
            </AvatarFallback>
        </Avatar>
    );
}

const SEPARATOR = ', ';

export function AvatarStack({
    people,
    max = 3,
}: {
    people: Person[];
    max?: number;
}) {
    if (people.length === 0) {
        return null;
    }

    const shown = people.slice(0, max);
    const rest = people.length - shown.length;

    return (
        <div
            className="flex items-center -space-x-2 rtl:space-x-reverse"
            title={people.map((p) => p.name).join(SEPARATOR)}
        >
            {shown.map((person) => (
                <PersonAvatar key={person.id} person={person} />
            ))}
            {rest > 0 && (
                <span className="flex size-6 items-center justify-center rounded-full bg-muted text-[10px] font-medium ring-2 ring-background">
                    +{rest}
                </span>
            )}
        </div>
    );
}

export function ProgressBar({
    value,
    color = 'blue',
    className,
}: {
    value: number;
    color?: string;
    className?: string;
}) {
    const { t } = useTranslation();

    return (
        <div className={cn('flex items-center gap-2', className)}>
            <div
                role="progressbar"
                aria-valuemin={0}
                aria-valuemax={100}
                aria-valuenow={value}
                aria-label={t('projects.progress')}
                className="h-1.5 min-w-16 flex-1 overflow-hidden rounded-full bg-muted"
            >
                <div
                    className={cn('h-full rounded-full', colorOf(color).bar)}
                    style={{ width: `${Math.min(100, Math.max(0, value))}%` }}
                />
            </div>
            <span className="w-9 text-end text-xs text-muted-foreground tabular-nums">
                {value}%
            </span>
        </div>
    );
}

/** Formats a date-only string (2026-12-17) in the interface language. */
export function useFormatDate(): (date: string | null) => string {
    const { locale } = useLocale();

    return (date) => {
        if (!date) {
            return '';
        }

        const [y, m, d] = date.slice(0, 10).split('-').map(Number);

        return new Intl.DateTimeFormat(locale === 'ar' ? 'ar-EG' : 'en-GB', {
            day: 'numeric',
            month: 'short',
        }).format(new Date(y, m - 1, d));
    };
}

export function DueDate({
    date,
    overdue,
}: {
    date: string | null;
    overdue?: boolean;
}) {
    const format = useFormatDate();

    if (!date) {
        return <span className="text-xs text-muted-foreground">—</span>;
    }

    return (
        <span
            className={cn(
                'text-xs whitespace-nowrap tabular-nums',
                overdue
                    ? 'font-medium text-red-600 dark:text-red-400'
                    : 'text-muted-foreground',
            )}
        >
            {format(date)}
        </span>
    );
}
