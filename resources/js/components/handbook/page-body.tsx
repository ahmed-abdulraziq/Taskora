import type { ReactNode } from 'react';
import { blocksOf } from '@/lib/page-blocks';

const INLINE = /(\*\*[^*\n]+\*\*|https?:\/\/[^\s<>()]+)/g;

const LISTS = {
    bullets: ['ul', 'list-disc'],
    numbers: ['ol', 'list-decimal'],
} as const;

/** **Bold** and links. Everything else is text. */
function inline(text: string): ReactNode[] {
    return text.split(INLINE).map((part, i) => {
        if (/^\*\*.+\*\*$/.test(part)) {
            return <strong key={i}>{part.slice(2, -2)}</strong>;
        }

        if (/^https?:\/\//.test(part)) {
            return (
                <a
                    key={i}
                    href={part}
                    target="_blank"
                    rel="noreferrer"
                    className="text-primary underline underline-offset-2"
                    dir="ltr"
                >
                    {part}
                </a>
            );
        }

        return part;
    });
}

/** A page as it's written: headings, lists, bold and links. */
export function PageBody({ body }: { body: string }) {
    return (
        <div className="grid gap-3 leading-relaxed wrap-anywhere" dir="auto">
            {blocksOf(body).map((block, i) => {
                switch (block.kind) {
                    case 'heading':
                        return (
                            <h2 key={i} className="mt-2 text-lg font-semibold">
                                {inline(block.lines[0])}
                            </h2>
                        );
                    case 'small':
                        return (
                            <h3 key={i} className="mt-1 font-semibold">
                                {inline(block.lines[0])}
                            </h3>
                        );
                    case 'bullets':
                    case 'numbers': {
                        const [List, marks] = LISTS[block.kind];

                        return (
                            <List
                                key={i}
                                className={`grid gap-1 ps-6 ${marks}`}
                            >
                                {block.lines.map((line, n) => (
                                    <li key={n}>{inline(line)}</li>
                                ))}
                            </List>
                        );
                    }
                    default:
                        return (
                            <p key={i} className="whitespace-pre-wrap">
                                {inline(block.lines.join('\n'))}
                            </p>
                        );
                }
            })}
        </div>
    );
}
