import { Paperclip, X } from 'lucide-react';
import { useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { PersonAvatar } from '@/components/projects/bits';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { matchPeople, mentionedIds, mentionQuery } from '@/lib/chat';
import { formatBytes } from '@/lib/files';
import { cn } from '@/lib/utils';
import type { Person } from '@/types';

export type CommentPayload = {
    body: string;
    mention_ids: number[];
    files: File[];
};

type Props = {
    /** People who can be @mentioned: the project's members. */
    people: Person[];
    initial?: string;
    allowFiles?: boolean;
    submitLabel: string;
    autoFocus?: boolean;
    onSubmit: (payload: CommentPayload, done: (ok: boolean) => void) => void;
    onCancel?: () => void;
};

/**
 * Writing or editing a comment (T-401). "@" suggests people to mention;
 * Ctrl+Enter (or Cmd+Enter) sends, Enter starts a new line.
 */
export function CommentEditor({
    people,
    initial = '',
    allowFiles = false,
    submitLabel,
    autoFocus = false,
    onSubmit,
    onCancel,
}: Props) {
    const { t } = useTranslation();
    const input = useRef<HTMLTextAreaElement>(null);
    const fileInput = useRef<HTMLInputElement>(null);
    const [body, setBody] = useState(initial);
    const [files, setFiles] = useState<File[]>([]);
    const [mention, setMention] = useState<{
        start: number;
        query: string;
    } | null>(null);
    const [highlight, setHighlight] = useState(0);
    const [sending, setSending] = useState(false);

    const suggestions = mention ? matchPeople(people, mention.query) : [];
    const empty = body.trim() === '' && files.length === 0;

    const pick = (person: Person) => {
        if (!mention) {
            return;
        }

        const caret = mention.start + 1 + mention.query.length;
        const insert = `@${person.name} `;
        const next = body.slice(0, mention.start) + insert + body.slice(caret);
        const position = mention.start + insert.length;

        setBody(next);
        setMention(null);
        requestAnimationFrame(() => {
            input.current?.focus();
            input.current?.setSelectionRange(position, position);
        });
    };

    const send = () => {
        if (sending || empty) {
            return;
        }

        setSending(true);
        onSubmit(
            { body, mention_ids: mentionedIds(body, people), files },
            (ok) => {
                setSending(false);

                if (ok) {
                    setBody('');
                    setFiles([]);
                }
            },
        );
    };

    return (
        <div className="relative grid gap-2">
            {suggestions.length > 0 && (
                <ul
                    role="listbox"
                    className="absolute start-0 top-full z-20 mt-1 w-64 overflow-hidden rounded-md border bg-popover p-1 shadow-md"
                >
                    {suggestions.map((person, i) => (
                        <li key={person.id}>
                            <button
                                type="button"
                                role="option"
                                aria-selected={i === highlight}
                                className={cn(
                                    'flex w-full items-center gap-2 rounded-sm px-2 py-1.5 text-start text-sm',
                                    i === highlight
                                        ? 'bg-accent text-accent-foreground'
                                        : 'hover:bg-accent/60',
                                )}
                                onMouseDown={(e) => {
                                    e.preventDefault();
                                    pick(person);
                                }}
                            >
                                <PersonAvatar
                                    person={person}
                                    className="size-5"
                                />
                                <span className="truncate">{person.name}</span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}

            <Textarea
                ref={input}
                value={body}
                dir="auto"
                rows={3}
                autoFocus={autoFocus}
                placeholder={t('collaboration.comments.placeholder')}
                aria-label={t('collaboration.comments.placeholder')}
                className="min-h-20 resize-y"
                onChange={(e) => {
                    setBody(e.target.value);
                    setMention(
                        mentionQuery(e.target.value, e.target.selectionStart),
                    );
                    setHighlight(0);
                }}
                onBlur={() => setMention(null)}
                onPaste={(e) => {
                    const pasted = Array.from(e.clipboardData.files);

                    if (allowFiles && pasted.length > 0) {
                        e.preventDefault();
                        setFiles((list) => [...list, ...pasted].slice(0, 10));
                    }
                }}
                onKeyDown={(e) => {
                    if (suggestions.length > 0) {
                        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                            e.preventDefault();
                            setHighlight(
                                (h) =>
                                    (h +
                                        (e.key === 'ArrowDown' ? 1 : -1) +
                                        suggestions.length) %
                                    suggestions.length,
                            );

                            return;
                        }

                        if (e.key === 'Enter' || e.key === 'Tab') {
                            e.preventDefault();
                            pick(suggestions[highlight] ?? suggestions[0]);

                            return;
                        }

                        if (e.key === 'Escape') {
                            e.stopPropagation();
                            setMention(null);

                            return;
                        }
                    }

                    if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
                        e.preventDefault();
                        send();
                    }

                    if (e.key === 'Escape' && onCancel) {
                        e.stopPropagation();
                        onCancel();
                    }
                }}
            />

            {files.length > 0 && (
                <ul className="flex flex-wrap gap-1">
                    {files.map((file, i) => (
                        <li
                            key={`${file.name}-${i}`}
                            className="flex items-center gap-1 rounded-md border px-2 py-1 text-xs"
                        >
                            <span className="max-w-40 truncate" dir="auto">
                                {file.name}
                            </span>
                            <span className="text-muted-foreground">
                                {formatBytes(file.size)}
                            </span>
                            <button
                                type="button"
                                aria-label={t('common.remove')}
                                onClick={() =>
                                    setFiles((list) =>
                                        list.filter((_, j) => j !== i),
                                    )
                                }
                            >
                                <X className="size-3" />
                            </button>
                        </li>
                    ))}
                </ul>
            )}

            <div className="flex items-center gap-2">
                {allowFiles && (
                    <>
                        <input
                            ref={fileInput}
                            type="file"
                            multiple
                            className="hidden"
                            onChange={(e) => {
                                const picked = Array.from(e.target.files ?? []);
                                setFiles((list) =>
                                    [...list, ...picked].slice(0, 10),
                                );
                                e.target.value = '';
                            }}
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            className="size-8"
                            aria-label={t('collaboration.comments.attach')}
                            onClick={() => fileInput.current?.click()}
                        >
                            <Paperclip className="size-4" />
                        </Button>
                    </>
                )}
                <span className="me-auto text-xs text-muted-foreground">
                    {t('collaboration.comments.sendHint')}
                </span>
                {onCancel && (
                    <Button type="button" variant="ghost" onClick={onCancel}>
                        {t('common.cancel')}
                    </Button>
                )}
                <Button
                    type="button"
                    disabled={sending || empty}
                    onClick={send}
                >
                    {sending && <Spinner />}
                    {submitLabel}
                </Button>
            </div>
        </div>
    );
}
