import { router } from '@inertiajs/react';
import { AtSign, Paperclip, SendHorizontal, X } from 'lucide-react';
import { useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { PersonAvatar } from '@/components/projects/bits';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import {
    ROOM_MENTION,
    matchPeople,
    mentionQuery,
    mentionedIds,
    mentionsRoom,
} from '@/lib/chat';
import { formatBytes } from '@/lib/files';
import { cn } from '@/lib/utils';
import { store } from '@/routes/chat/messages';
import type { Person } from '@/types';

type Props = {
    conversationId: number;
    parentId?: number | null;
    /** People who can be @mentioned. */
    people: Person[];
    /** Rooms and groups can notify everyone with @room. */
    allowRoomMention: boolean;
    placeholder: string;
    onTyping?: () => void;
};

type Suggestion = { id: number; name: string; person: Person | null };

const ROOM_SUGGESTION_ID = 0;

/**
 * Writing a message (T-410): Enter sends, Shift+Enter starts a new line,
 * "@" suggests people to mention (and @room), and files can be attached.
 */
export function Composer({
    conversationId,
    parentId = null,
    people,
    allowRoomMention,
    placeholder,
    onTyping,
}: Props) {
    const { t } = useTranslation();
    const input = useRef<HTMLTextAreaElement>(null);
    const fileInput = useRef<HTMLInputElement>(null);
    const [body, setBody] = useState('');
    const [files, setFiles] = useState<File[]>([]);
    const [mention, setMention] = useState<{
        start: number;
        query: string;
    } | null>(null);
    const [highlight, setHighlight] = useState(0);
    const [sending, setSending] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const suggestions: Suggestion[] = mention
        ? [
              ...(allowRoomMention &&
              ROOM_MENTION.startsWith(mention.query.toLocaleLowerCase())
                  ? [
                        {
                            id: ROOM_SUGGESTION_ID,
                            name: ROOM_MENTION,
                            person: null,
                        },
                    ]
                  : []),
              ...matchPeople(people, mention.query).map((person) => ({
                  id: person.id,
                  name: person.name,
                  person,
              })),
          ]
        : [];

    const track = (text: string, caret: number) => {
        setBody(text);
        setMention(mentionQuery(text, caret));
        setHighlight(0);
        onTyping?.();
    };

    const pick = (suggestion: Suggestion) => {
        if (!mention) {
            return;
        }

        const caret = mention.start + 1 + mention.query.length;
        const insert = `@${suggestion.name} `;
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
        if (sending || (body.trim() === '' && files.length === 0)) {
            return;
        }

        setSending(true);
        setError(null);
        router.post(
            store.url({ conversation: conversationId }),
            {
                body: body.trim() === '' ? null : body,
                parent_id: parentId,
                mentions: mentionedIds(body, people),
                mention_room: allowRoomMention && mentionsRoom(body),
                files,
            },
            {
                forceFormData: files.length > 0,
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    setBody('');
                    setFiles([]);
                },
                onError: (errors) => setError(Object.values(errors)[0] ?? null),
                onFinish: () => {
                    setSending(false);
                    input.current?.focus();
                },
            },
        );
    };

    return (
        <div className="relative grid gap-2">
            {suggestions.length > 0 && (
                <ul
                    role="listbox"
                    className="absolute start-0 bottom-full z-20 mb-1 w-64 overflow-hidden rounded-md border bg-popover p-1 shadow-md"
                >
                    {suggestions.map((s, i) => (
                        <li key={`${s.id}-${s.name}`}>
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
                                    pick(s);
                                }}
                            >
                                {s.person ? (
                                    <PersonAvatar
                                        person={s.person}
                                        className="size-5"
                                    />
                                ) : (
                                    <AtSign className="size-4" />
                                )}
                                <span className="truncate">
                                    {s.person ? s.name : t('chat.mentionRoom')}
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}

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

            <div className="flex items-end gap-2 rounded-2xl border bg-background p-1.5 shadow-xs focus-within:ring-2 focus-within:ring-ring/40">
                <input
                    ref={fileInput}
                    type="file"
                    multiple
                    className="hidden"
                    onChange={(e) => {
                        const picked = Array.from(e.target.files ?? []);
                        setFiles((list) => [...list, ...picked].slice(0, 10));
                        e.target.value = '';
                    }}
                />
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="size-8 shrink-0 rounded-xl"
                    aria-label={t('chat.attach')}
                    onClick={() => fileInput.current?.click()}
                >
                    <Paperclip className="size-4" />
                </Button>
                <Textarea
                    ref={input}
                    value={body}
                    // Empty, it follows the page, not the placeholder.
                    dir={body === '' ? undefined : 'auto'}
                    rows={1}
                    placeholder={placeholder}
                    className="max-h-48 min-h-8 resize-none border-0 px-1 py-1.5 shadow-none focus-visible:ring-0 dark:bg-transparent"
                    onChange={(e) =>
                        track(e.target.value, e.target.selectionStart)
                    }
                    onClick={(e) =>
                        setMention(
                            mentionQuery(
                                e.currentTarget.value,
                                e.currentTarget.selectionStart,
                            ),
                        )
                    }
                    onBlur={() => setMention(null)}
                    onPaste={(e) => {
                        const pasted = Array.from(e.clipboardData.files);

                        if (pasted.length > 0) {
                            e.preventDefault();
                            setFiles((list) =>
                                [...list, ...pasted].slice(0, 10),
                            );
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
                                setMention(null);

                                return;
                            }
                        }

                        if (
                            e.key === 'Enter' &&
                            !e.shiftKey &&
                            !e.nativeEvent.isComposing
                        ) {
                            e.preventDefault();
                            send();
                        }
                    }}
                />
                <Button
                    type="button"
                    size="icon"
                    className="size-8 shrink-0 rounded-xl"
                    aria-label={t('chat.send')}
                    disabled={
                        sending || (body.trim() === '' && files.length === 0)
                    }
                    onClick={send}
                >
                    {sending ? (
                        <Spinner />
                    ) : (
                        <SendHorizontal className="size-4 rtl:-scale-x-100" />
                    )}
                </Button>
            </div>
            {error && <p className="text-sm text-destructive">{error}</p>}
        </div>
    );
}
