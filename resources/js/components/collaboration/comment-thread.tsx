import { router } from '@inertiajs/react';
import { Download, MessageSquare, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import type { CommentPayload } from '@/components/collaboration/comment-editor';
import { CommentEditor } from '@/components/collaboration/comment-editor';
import { ItemIcon } from '@/components/files/file-icon';
import { PersonAvatar } from '@/components/projects/bits';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/hooks/use-locale';
import { formatMessageTime, splitMentions } from '@/lib/chat';
import { formatBytes } from '@/lib/files';
import { destroy, update } from '@/routes/comments';
import { download } from '@/routes/files/items';
import type { CommentItem, Person } from '@/types';

const OPTIONS = { preserveScroll: true, preserveState: true } as const;

type Props = {
    comments: CommentItem[];
    /** People who can be @mentioned. */
    people: Person[];
    /** Where new comments are posted, or null when the reader can't. */
    postUrl: string | null;
    /** Whether new comments can carry files (the reader edits the task). */
    allowFiles: boolean;
    /** Shown instead of the editor when comments are closed. */
    closedNotice?: string | null;
};

/**
 * A conversation on a task or a project (T-401): the comments, oldest
 * first, and a box to add one.
 */
export function CommentThread({
    comments,
    people,
    postUrl,
    allowFiles,
    closedNotice,
}: Props) {
    const { t } = useTranslation();
    const [error, setError] = useState<string | null>(null);

    const post = (payload: CommentPayload, done: (ok: boolean) => void) => {
        if (!postUrl) {
            return;
        }

        setError(null);
        router.post(
            postUrl,
            {
                body: payload.body,
                mention_ids: payload.mention_ids,
                files: payload.files,
            },
            {
                ...OPTIONS,
                forceFormData: payload.files.length > 0,
                onSuccess: () => done(true),
                onError: (errors) => {
                    setError(Object.values(errors)[0] ?? null);
                    done(false);
                },
            },
        );
    };

    return (
        <div className="grid gap-3">
            {comments.length === 0 ? (
                <p className="flex items-center gap-2 text-sm text-muted-foreground">
                    <MessageSquare className="size-4" />
                    {t('collaboration.comments.empty')}
                </p>
            ) : (
                <ol className="grid gap-3">
                    {comments.map((comment) => (
                        <CommentRow
                            key={comment.id}
                            comment={comment}
                            people={people}
                        />
                    ))}
                </ol>
            )}

            {postUrl ? (
                <CommentEditor
                    people={people}
                    allowFiles={allowFiles}
                    submitLabel={t('collaboration.comments.post')}
                    onSubmit={post}
                />
            ) : (
                closedNotice && (
                    <p className="text-sm text-muted-foreground">
                        {closedNotice}
                    </p>
                )
            )}
            {error && <p className="text-sm text-destructive">{error}</p>}
        </div>
    );
}

function CommentRow({
    comment,
    people,
}: {
    comment: CommentItem;
    people: Person[];
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const [editing, setEditing] = useState(false);
    const author = comment.author;

    const save = (payload: CommentPayload, done: (ok: boolean) => void) =>
        router.patch(
            update.url({ comment: comment.id }),
            { body: payload.body, mention_ids: payload.mention_ids },
            {
                ...OPTIONS,
                onSuccess: () => {
                    done(true);
                    setEditing(false);
                },
                onError: () => done(false),
            },
        );

    const remove = () => {
        if (window.confirm(t('collaboration.comments.confirmDelete'))) {
            router.delete(destroy.url({ comment: comment.id }), OPTIONS);
        }
    };

    return (
        <li className="flex gap-2" id={`comment-${comment.id}`}>
            {author ? (
                <PersonAvatar person={author} className="mt-0.5 size-7" />
            ) : (
                <span className="mt-0.5 size-7 shrink-0 rounded-full bg-muted" />
            )}
            <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-baseline gap-x-2 text-sm">
                    <span className="font-medium">
                        {author?.name ??
                            t('collaboration.comments.deletedUser')}
                    </span>
                    {comment.created_at && (
                        <time
                            dateTime={comment.created_at}
                            className="text-xs text-muted-foreground"
                        >
                            {formatMessageTime(comment.created_at, locale)}
                        </time>
                    )}
                    {comment.edited && (
                        <span className="text-xs text-muted-foreground">
                            ({t('collaboration.comments.edited')})
                        </span>
                    )}
                    <span className="ms-auto flex gap-0.5">
                        {comment.can.edit && !editing && (
                            <Button
                                variant="ghost"
                                size="icon"
                                className="size-6"
                                aria-label={t('collaboration.comments.edit')}
                                onClick={() => setEditing(true)}
                            >
                                <Pencil className="size-3.5" />
                            </Button>
                        )}
                        {comment.can.delete && (
                            <Button
                                variant="ghost"
                                size="icon"
                                className="size-6"
                                aria-label={t('collaboration.comments.delete')}
                                onClick={remove}
                            >
                                <Trash2 className="size-3.5" />
                            </Button>
                        )}
                    </span>
                </div>

                {editing ? (
                    <div className="mt-1">
                        <CommentEditor
                            people={people}
                            initial={comment.body}
                            autoFocus
                            submitLabel={t('common.save')}
                            onSubmit={save}
                            onCancel={() => setEditing(false)}
                        />
                    </div>
                ) : (
                    comment.body !== '' && (
                        <p
                            className="mt-0.5 text-sm break-words whitespace-pre-wrap"
                            dir="auto"
                        >
                            {splitMentions(
                                comment.body,
                                comment.mentions.map((m) => m.name),
                            ).map((part, i) =>
                                part.kind === 'mention' ? (
                                    <span
                                        key={i}
                                        className="rounded bg-primary/10 px-0.5 font-medium text-primary"
                                    >
                                        {part.text}
                                    </span>
                                ) : (
                                    <span key={i}>{part.text}</span>
                                ),
                            )}
                        </p>
                    )
                )}

                {comment.files.length > 0 && (
                    <ul className="mt-1.5 flex flex-wrap gap-1.5">
                        {comment.files.map((file) => (
                            <li
                                key={file.id}
                                className="flex max-w-full items-center gap-1.5 rounded-md border px-2 py-1 text-xs"
                            >
                                <ItemIcon item={file} />
                                <span className="truncate" dir="auto">
                                    {file.name}
                                </span>
                                <span className="text-muted-foreground">
                                    {formatBytes(file.size)}
                                </span>
                                {file.can.download && (
                                    <a
                                        href={download.url({ file: file.id })}
                                        aria-label={t('files.download')}
                                        className="text-muted-foreground hover:text-foreground"
                                    >
                                        <Download className="size-3.5" />
                                    </a>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </li>
    );
}
