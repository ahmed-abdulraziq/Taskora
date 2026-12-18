import { Head, Link } from '@inertiajs/react';
import { ChevronLeft, Download, Eye, Folder } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useShortDate } from '@/components/files/use-short-date';
import AppLogo from '@/components/app-logo';
import { Button } from '@/components/ui/button';
import { formatBytes } from '@/lib/files';
import { download, show } from '@/routes/files/shared';

type SharedFile = {
    id: number;
    name: string;
    extension: string | null;
    size: number;
    previewable: boolean;
    updated_at: string | null;
};

type Props = {
    token: string;
    company: { name: string; logo_url: string | null };
    item: { type: 'folder' | 'file'; name: string };
    folder: { id: number; name: string; is_top: boolean } | null;
    parentId: number | null;
    folders: { id: number; name: string }[];
    files: SharedFile[];
    allowDownload: boolean;
    expiresAt: string | null;
};

/**
 * What someone outside the company sees from a share link (T-408): the
 * shared file, or the shared folder to browse, with downloads if allowed.
 */
export default function Shared({
    token,
    company,
    item,
    folder,
    parentId,
    folders,
    files,
    allowDownload,
    expiresAt,
}: Props) {
    const { t } = useTranslation();
    const shortDate = useShortDate();

    const folderUrl = (id: number) =>
        show.url({ token }, { query: { folder: id } });

    return (
        <>
            <Head title={item.name} />
            <div className="min-h-svh bg-muted/40">
                <div className="mx-auto flex max-w-3xl flex-col gap-6 p-4 md:p-10">
                    <header className="flex items-center gap-3">
                        {company.logo_url ? (
                            <img
                                src={company.logo_url}
                                alt=""
                                className="size-10 rounded-lg object-cover"
                            />
                        ) : (
                            <AppLogo />
                        )}
                        <div className="min-w-0">
                            <p className="text-sm text-muted-foreground">
                                {t('files.sharedPage.from', {
                                    name: company.name,
                                })}
                            </p>
                            <h1
                                className="truncate text-xl font-semibold"
                                dir="auto"
                            >
                                {item.name}
                            </h1>
                        </div>
                    </header>

                    <section className="rounded-2xl border bg-card">
                        {folder && !folder.is_top && (
                            <div className="flex items-center gap-2 border-b px-4 py-3">
                                {parentId && (
                                    <Button variant="ghost" size="sm" asChild>
                                        <Link href={folderUrl(parentId)}>
                                            <ChevronLeft className="size-4 rtl:rotate-180" />
                                            {t('files.sharedPage.back')}
                                        </Link>
                                    </Button>
                                )}
                                <strong dir="auto">{folder.name}</strong>
                            </div>
                        )}

                        {folders.length === 0 && files.length === 0 ? (
                            <p className="p-4 text-sm text-muted-foreground">
                                {t('files.empty')}
                            </p>
                        ) : (
                            <ul className="divide-y">
                                {folders.map((child) => (
                                    <li key={`d${child.id}`}>
                                        <Link
                                            href={folderUrl(child.id)}
                                            className="flex items-center gap-3 px-4 py-3 hover:bg-muted/50"
                                        >
                                            <Folder className="size-5 text-muted-foreground" />
                                            <span
                                                className="truncate"
                                                dir="auto"
                                            >
                                                {child.name}
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                                {files.map((file) => (
                                    <li
                                        key={`f${file.id}`}
                                        className="flex flex-wrap items-center gap-3 px-4 py-3"
                                    >
                                        <span className="inline-flex h-6 min-w-9 items-center justify-center rounded bg-muted px-1 text-[10px] font-semibold uppercase">
                                            {(file.extension ?? '?').slice(
                                                0,
                                                4,
                                            )}
                                        </span>
                                        <div className="me-auto min-w-0">
                                            <p
                                                className="truncate font-medium"
                                                dir="auto"
                                            >
                                                {file.name}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {formatBytes(file.size)}
                                                {file.updated_at &&
                                                    ` · ${shortDate(file.updated_at)}`}
                                            </p>
                                        </div>
                                        {file.previewable && (
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                asChild
                                            >
                                                <a
                                                    href={download.url(
                                                        {
                                                            token,
                                                            file: file.id,
                                                        },
                                                        {
                                                            query: {
                                                                inline: 1,
                                                            },
                                                        },
                                                    )}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                >
                                                    <Eye className="size-4" />
                                                    {t('files.preview')}
                                                </a>
                                            </Button>
                                        )}
                                        {allowDownload && (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                asChild
                                            >
                                                <a
                                                    href={download.url({
                                                        token,
                                                        file: file.id,
                                                    })}
                                                >
                                                    <Download className="size-4" />
                                                    {t('files.download')}
                                                </a>
                                            </Button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    <p className="text-center text-xs text-muted-foreground">
                        {expiresAt
                            ? t('files.sharedPage.expires', {
                                  date: shortDate(expiresAt),
                              })
                            : t('files.sharedPage.noExpiry')}
                        {!allowDownload &&
                            ` · ${t('files.sharedPage.viewOnly')}`}
                    </p>
                </div>
            </div>
        </>
    );
}
