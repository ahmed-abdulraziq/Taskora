import { Link, router } from '@inertiajs/react';
import { Download, Eye, Paperclip, Upload } from 'lucide-react';
import { useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ItemIcon } from '@/components/files/file-icon';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { formatBytes } from '@/lib/files';
import { index as files } from '@/routes/files';
import { download } from '@/routes/files/items';
import { store } from '@/routes/tasks/attachments';
import type { FileItem } from '@/types';

/**
 * Files attached to a task (T-115). They are kept in the task's folder
 * inside the project's files, so the project's access applies.
 */
export function TaskAttachments({
    taskId,
    attachments,
    canEdit,
}: {
    taskId: number;
    attachments: FileItem[];
    canEdit: boolean;
}) {
    const { t } = useTranslation();
    const input = useRef<HTMLInputElement>(null);
    const [uploading, setUploading] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const send = (list: FileList | null) => {
        if (!list || list.length === 0) {
            return;
        }

        setUploading(true);
        setError(null);
        router.post(
            store.url({ task: taskId }),
            { files: Array.from(list) },
            {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onError: (errors) => setError(Object.values(errors)[0] ?? null),
                onFinish: () => {
                    setUploading(false);

                    if (input.current) {
                        input.current.value = '';
                    }
                },
            },
        );
    };

    const folderId = attachments[0]?.folder_id;

    return (
        <section className="grid gap-2">
            <h3 className="flex items-center gap-1.5 text-sm font-medium">
                <Paperclip className="size-4" />
                <span className="me-auto">
                    {t('files.attachments', { count: attachments.length })}
                </span>
                {folderId && (
                    <Button variant="ghost" size="sm" asChild>
                        <Link
                            href={files.url(undefined, {
                                query: { folder: folderId },
                            })}
                        >
                            {t('files.open')}
                        </Link>
                    </Button>
                )}
                {canEdit && (
                    <>
                        <input
                            ref={input}
                            type="file"
                            multiple
                            className="hidden"
                            onChange={(e) => send(e.target.files)}
                        />
                        <Button
                            variant="outline"
                            size="sm"
                            disabled={uploading}
                            onClick={() => input.current?.click()}
                        >
                            {uploading ? (
                                <Spinner />
                            ) : (
                                <Upload className="size-4" />
                            )}
                            {t('files.upload')}
                        </Button>
                    </>
                )}
            </h3>
            {error && <p className="text-sm text-destructive">{error}</p>}
            {attachments.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('files.noAttachments')}
                </p>
            ) : (
                <ul className="grid gap-1">
                    {attachments.map((file) => (
                        <li
                            key={file.id}
                            className="flex items-center gap-2 rounded-lg border px-2 py-1.5"
                        >
                            <ItemIcon item={file} />
                            <div className="me-auto min-w-0">
                                <p className="truncate text-sm" dir="auto">
                                    {file.name}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {formatBytes(file.size)}
                                    {file.uploaded_by &&
                                        ` · ${file.uploaded_by.name}`}
                                </p>
                            </div>
                            {file.previewable && (
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    className="size-7"
                                    asChild
                                >
                                    <a
                                        href={download.url(
                                            { file: file.id },
                                            { query: { inline: 1 } },
                                        )}
                                        target="_blank"
                                        rel="noreferrer"
                                        aria-label={t('files.preview')}
                                    >
                                        <Eye className="size-4" />
                                    </a>
                                </Button>
                            )}
                            {file.can.download && (
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    className="size-7"
                                    asChild
                                >
                                    <a
                                        href={download.url({ file: file.id })}
                                        aria-label={t('files.download')}
                                    >
                                        <Download className="size-4" />
                                    </a>
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
