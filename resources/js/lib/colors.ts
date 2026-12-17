import type { ColorName } from '@/types';

/**
 * Tailwind classes for each named colour. Written out in full so Tailwind
 * finds them when it scans the code.
 */
export const COLORS: Record<
    ColorName,
    { dot: string; soft: string; bar: string }
> = {
    gray: {
        dot: 'bg-zinc-400',
        soft: 'bg-zinc-500/15 text-zinc-700 dark:text-zinc-300',
        bar: 'bg-zinc-500',
    },
    red: {
        dot: 'bg-red-500',
        soft: 'bg-red-500/15 text-red-700 dark:text-red-300',
        bar: 'bg-red-500',
    },
    orange: {
        dot: 'bg-orange-500',
        soft: 'bg-orange-500/15 text-orange-700 dark:text-orange-300',
        bar: 'bg-orange-500',
    },
    amber: {
        dot: 'bg-amber-500',
        soft: 'bg-amber-500/15 text-amber-800 dark:text-amber-300',
        bar: 'bg-amber-500',
    },
    green: {
        dot: 'bg-emerald-500',
        soft: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
        bar: 'bg-emerald-500',
    },
    teal: {
        dot: 'bg-teal-500',
        soft: 'bg-teal-500/15 text-teal-700 dark:text-teal-300',
        bar: 'bg-teal-500',
    },
    blue: {
        dot: 'bg-blue-500',
        soft: 'bg-blue-500/15 text-blue-700 dark:text-blue-300',
        bar: 'bg-blue-500',
    },
    indigo: {
        dot: 'bg-indigo-500',
        soft: 'bg-indigo-500/15 text-indigo-700 dark:text-indigo-300',
        bar: 'bg-indigo-500',
    },
    purple: {
        dot: 'bg-purple-500',
        soft: 'bg-purple-500/15 text-purple-700 dark:text-purple-300',
        bar: 'bg-purple-500',
    },
    pink: {
        dot: 'bg-pink-500',
        soft: 'bg-pink-500/15 text-pink-700 dark:text-pink-300',
        bar: 'bg-pink-500',
    },
};

export const COLOR_NAMES = Object.keys(COLORS) as ColorName[];

export function colorOf(
    name: string | null | undefined,
): (typeof COLORS)[ColorName] {
    return COLORS[(name ?? 'gray') as ColorName] ?? COLORS.gray;
}
