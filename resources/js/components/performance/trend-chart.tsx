import { cn } from '@/lib/utils';

export type TrendBar = {
    key: string;
    label: string;
    value: number;
    /** Said on hover and to screen readers. */
    title: string;
};

/**
 * One column for each week or month, the newest at the end. Clicking one
 * looks into it; the page's table says the same numbers.
 */
export function TrendChart({
    bars,
    current,
    label,
    onPick,
}: {
    bars: TrendBar[];
    current?: string;
    label: string;
    /** Without it, the columns only say their numbers. */
    onPick?: (key: string) => void;
}) {
    const max = Math.max(1, ...bars.map((bar) => bar.value));

    return (
        <div
            role="group"
            aria-label={label}
            className="flex h-48 items-stretch gap-1 border-b sm:gap-2"
        >
            {bars.map((bar) => (
                <button
                    key={bar.key}
                    type="button"
                    title={bar.title}
                    aria-label={bar.title}
                    aria-pressed={onPick && bar.key === current}
                    onClick={() => onPick?.(bar.key)}
                    className={cn(
                        !onPick && 'cursor-default',
                        'group flex min-w-0 flex-1 flex-col items-center justify-end rounded-t-md pt-2 outline-none hover:bg-muted/60 focus-visible:bg-muted',
                    )}
                >
                    <span
                        className={cn(
                            'mb-1 text-xs tabular-nums',
                            bar.key === current || !onPick
                                ? 'font-semibold'
                                : 'text-muted-foreground opacity-0 group-hover:opacity-100 group-focus-visible:opacity-100',
                        )}
                    >
                        {bar.value}
                    </span>
                    <span
                        className={cn(
                            'w-full max-w-6 rounded-t',
                            bar.key === current
                                ? 'bg-primary'
                                : 'bg-primary/35 group-hover:bg-primary/55',
                        )}
                        style={{ height: `${(bar.value / max) * 70}%` }}
                    />
                    <span className="w-full truncate py-1 text-center text-[10px] text-muted-foreground">
                        {bar.label}
                    </span>
                </button>
            ))}
        </div>
    );
}
