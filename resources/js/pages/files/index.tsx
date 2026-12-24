import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    Download,
    FolderPlus,
    Info,
    KeyRound,
    MoreHorizontal,
    Pencil,
    RotateCcw,
    Search,
    Settings2,
    Share2,
    Trash2,
    Upload,
    Users,
} from 'lucide-react';
import { useRef, useState } from 'react';
import type { DragEvent, FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { DetailsPanel } from '@/components/files/details-panel';
import { ItemIcon } from '@/components/files/file-icon';
import { RequestAccessDialog } from '@/components/files/request-access-dialog';
import { useShortDate } from '@/components/files/use-short-date';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useLocale } from '@/hooks/use-locale';
import { FILE_TYPES, formatBytes } from '@/lib/files';
import { cn } from '@/lib/utils';
import { dashboard as companyDashboard } from '@/routes/company';
import { index, reclaim, upload } from '@/routes/files';
import { index as adminIndex } from '@/routes/files/admin';
import {
    destroy as destroyFolder,
    store as storeFolder,
    update as updateFolder,
} from '@/routes/files/folders';
import {
    destroy as destroyFile,
    download,
    update as updateFile,
} from '@/routes/files/items';
import { purge, restore } from '@/routes/files/trash';
import type {
    FileTree,
    FileType,
    FolderItem,
    ItemDetails,
    LibraryItem,
    ShareCandidate,
} from '@/types';

type OpenFolder = FolderItem & { breadcrumbs: { id: number; name: string }[] };

type Props = {
    tree: FileTree;
    view: 'trash' | 'shared' | null;
    filters: { q: string; type: FileType | null };
    folder: OpenFolder | null;
    contents: { folders: LibraryItem[]; files: LibraryItem[] };
    details: ItemDetails | null;
    denied: { type: 'folder' | 'file'; id: number } | null;
    members: ShareCandidate[];
    externalSharing: boolean;
    storage: { used: number; limit: number };
    /** The company's own storage, when new files go there. */
    ownStorage: string | null;
    maxFileMb: number;
    canAdmin: boolean;
    isOwner: boolean;
};

const KEEP = { preserveScroll: true, preserveState: true } as const;

type Query = Record<string, string | number | undefined>;

function go(query: Query, options: { keepState?: boolean } = {}) {
    const clean = Object.fromEntries(
        Object.entries(query).filter(([, v]) => v !== undefined && v !== ''),
    );

    router.get(
        index.url(undefined, { query: clean }),
        {},
        {
            preserveScroll: true,
            preserveState: options.keepState ?? false,
        },
    );
}

/**
 * The file library (T-406): company, department, project and personal
 * folders on the side, the open folder in the middle, and the details of
 * the chosen file on the other side. What anyone sees depends on their
 * access (T-407).
 */
export default function Files(props: Props) {
    const { t } = useTranslation();
    const { direction } = useLocale();
    const { tree, view, filters, folder, contents, details, denied, storage } =
        props;
    const [search, setSearch] = useState(filters.q);
    const [naming, setNaming] = useState<LibraryItem | 'new' | null>(null);
    const [moving, setMoving] = useState<LibraryItem | null>(null);
    const [requesting, setRequesting] = useState(false);
    const [dragging, setDragging] = useState(false);
    const fileInput = useRef<HTMLInputElement>(null);
    const uploadForm = useForm<{ folder_id: number | null; files: File[] }>({
        folder_id: null,
        files: [],
    });
    const items = [...contents.folders, ...contents.files];
    const rootId = folder?.breadcrumbs[0]?.id;
    const Chevron = direction === 'rtl' ? ChevronLeft : ChevronRight;
    const canUpload = !!folder?.can.edit && !view && !filters.q;

    const base: Query = {
        folder: folder?.id,
        q: filters.q || undefined,
        type: filters.type ?? undefined,
        view: view ?? undefined,
    };

    const sendFiles = (list: FileList | null) => {
        if (!folder || !list || list.length === 0) {
            return;
        }

        uploadForm.transform(() => ({
            folder_id: folder.id,
            files: Array.from(list),
        }));
        uploadForm.post(upload.url(), {
            ...KEEP,
            forceFormData: true,
            onFinish: () => {
                if (fileInput.current) {
                    fileInput.current.value = '';
                }
            },
        });
    };

    const onDrop = (event: DragEvent) => {
        event.preventDefault();
        setDragging(false);

        if (canUpload) {
            sendFiles(event.dataTransfer.files);
        }
    };

    const open = (item: LibraryItem) => {
        if (item.locked_out) {
            return;
        }

        if (view === 'trash') {
            return;
        }

        if (item.type === 'folder') {
            go({ folder: item.id });
        } else {
            go(
                {
                    ...base,
                    folder: item.folder_id,
                    file: item.id,
                    view: undefined,
                    q: filters.q || undefined,
                },
                { keepState: true },
            );
        }
    };

    const remove = (item: LibraryItem) => {
        const url =
            item.type === 'folder'
                ? destroyFolder.url({ folder: item.id })
                : destroyFile.url({ file: item.id });
        router.delete(url, KEEP);
    };

    return (
        <>
            <Head title={t('files.title')} />
            <div className="flex flex-col gap-4 p-4 md:p-6 lg:flex-row lg:items-start">
                <nav
                    aria-label={t('files.folders')}
                    className="flex w-full shrink-0 flex-col gap-1 rounded-2xl border bg-card p-3 lg:w-60"
                >
                    {tree.roots.map((root) => (
                        <button
                            key={root.id}
                            type="button"
                            onClick={() => go({ folder: root.id })}
                            className={cn(
                                'flex min-h-9 items-center gap-2 rounded-md px-2 text-start text-sm hover:bg-muted',
                                !view &&
                                    !filters.q &&
                                    rootId === root.id &&
                                    'bg-muted font-medium',
                            )}
                        >
                            <ItemIcon item={root} className="size-4" />
                            <span className="truncate" dir="auto">
                                {root.name}
                            </span>
                        </button>
                    ))}
                    <div className="my-1 border-t" />
                    <button
                        type="button"
                        onClick={() => go({ view: 'shared' })}
                        className={cn(
                            'flex min-h-9 items-center gap-2 rounded-md px-2 text-start text-sm hover:bg-muted',
                            view === 'shared' && 'bg-muted font-medium',
                        )}
                    >
                        <Users className="size-4 text-muted-foreground" />
                        {t('files.sharedWithMe')}
                        {tree.shared.length > 0 && (
                            <span className="ms-auto text-xs text-muted-foreground tabular-nums">
                                {tree.shared.length}
                            </span>
                        )}
                    </button>
                    <button
                        type="button"
                        onClick={() => go({ view: 'trash' })}
                        className={cn(
                            'flex min-h-9 items-center gap-2 rounded-md px-2 text-start text-sm hover:bg-muted',
                            view === 'trash' && 'bg-muted font-medium',
                        )}
                    >
                        <Trash2 className="size-4 text-muted-foreground" />
                        {t('files.trash')}
                    </button>
                    {props.canAdmin && (
                        <Link
                            href={adminIndex.url()}
                            className="flex min-h-9 items-center gap-2 rounded-md px-2 text-sm hover:bg-muted"
                        >
                            <Settings2 className="size-4 text-muted-foreground" />
                            {t('files.admin.title')}
                        </Link>
                    )}
                    <div className="mt-2 flex flex-col gap-1 px-2 text-xs text-muted-foreground">
                        {props.ownStorage ? (
                            <span>
                                {t('files.ownStorage', {
                                    service: props.ownStorage,
                                })}
                            </span>
                        ) : (
                            <>
                                <span>
                                    {t('files.storage', {
                                        used: storage.used,
                                        limit: storage.limit,
                                    })}
                                </span>
                                <div className="h-1.5 overflow-hidden rounded-full bg-muted">
                                    <div
                                        className="h-full rounded-full bg-primary"
                                        style={{
                                            width: `${Math.min(100, (storage.used / Math.max(1, storage.limit)) * 100)}%`,
                                        }}
                                    />
                                </div>
                            </>
                        )}
                    </div>
                </nav>

                <section
                    className={cn(
                        'flex min-w-0 flex-1 flex-col gap-3 rounded-2xl border bg-card p-4',
                        dragging && 'ring-2 ring-primary',
                    )}
                    onDragOver={(e) => {
                        if (canUpload) {
                            e.preventDefault();
                            setDragging(true);
                        }
                    }}
                    onDragLeave={() => setDragging(false)}
                    onDrop={onDrop}
                >
                    <div className="flex flex-wrap items-center gap-2">
                        <div className="me-auto flex min-w-0 flex-col gap-0.5">
                            <h1 className="flex flex-wrap items-center gap-1 text-lg font-semibold">
                                {view === 'trash' && t('files.trash')}
                                {view === 'shared' && t('files.sharedWithMe')}
                                {!view &&
                                    filters.q &&
                                    t('files.results', { q: filters.q })}
                                {!view &&
                                    !filters.q &&
                                    folder?.breadcrumbs.map((crumb, i) => (
                                        <span
                                            key={crumb.id}
                                            className="flex items-center gap-1"
                                        >
                                            {i > 0 && (
                                                <Chevron className="size-4 text-muted-foreground" />
                                            )}
                                            {i <
                                            folder.breadcrumbs.length - 1 ? (
                                                <button
                                                    type="button"
                                                    className="hover:underline"
                                                    dir="auto"
                                                    onClick={() =>
                                                        go({ folder: crumb.id })
                                                    }
                                                >
                                                    {crumb.name}
                                                </button>
                                            ) : (
                                                <span dir="auto">
                                                    {crumb.name}
                                                </span>
                                            )}
                                        </span>
                                    ))}
                            </h1>
                            <span className="text-xs text-muted-foreground">
                                {view === 'trash'
                                    ? t('files.trashHint')
                                    : t('files.count', { count: items.length })}
                            </span>
                        </div>
                        <form
                            className="relative"
                            onSubmit={(e: FormEvent) => {
                                e.preventDefault();
                                go({
                                    q: search || undefined,
                                    type: filters.type ?? undefined,
                                    folder: search ? undefined : folder?.id,
                                });
                            }}
                        >
                            <Search className="pointer-events-none absolute start-2.5 top-2.5 size-4 text-muted-foreground" />
                            <Input
                                type="search"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder={t('files.searchPlaceholder')}
                                aria-label={t('files.searchPlaceholder')}
                                className="w-48 ps-8"
                            />
                        </form>
                        <NativeSelect
                            aria-label={t('files.type')}
                            className="w-36"
                            value={filters.type ?? ''}
                            onChange={(e) =>
                                go({
                                    ...base,
                                    type: e.target.value || undefined,
                                })
                            }
                        >
                            <option value="">{t('files.allTypes')}</option>
                            {FILE_TYPES.map((type) => (
                                <option key={type} value={type}>
                                    {t(`files.fileTypes.${type}`)}
                                </option>
                            ))}
                        </NativeSelect>
                        {folder && !view && !filters.q && (
                            <Button
                                variant="ghost"
                                size="icon"
                                aria-label={t('files.folderInfo')}
                                onClick={() =>
                                    go(
                                        { folder: folder.id, info: 1 },
                                        { keepState: true },
                                    )
                                }
                            >
                                <Info className="size-4" />
                            </Button>
                        )}
                        {canUpload && (
                            <>
                                <Button
                                    variant="outline"
                                    onClick={() => setNaming('new')}
                                >
                                    <FolderPlus className="size-4" />
                                    {t('files.newFolder')}
                                </Button>
                                <Button
                                    onClick={() => fileInput.current?.click()}
                                    disabled={uploadForm.processing}
                                >
                                    {uploadForm.processing ? (
                                        <Spinner />
                                    ) : (
                                        <Upload className="size-4" />
                                    )}
                                    {t('files.upload')}
                                </Button>
                                <input
                                    ref={fileInput}
                                    type="file"
                                    multiple
                                    hidden
                                    onChange={(e) => sendFiles(e.target.files)}
                                />
                            </>
                        )}
                    </div>

                    {canUpload && (
                        <p className="text-xs text-muted-foreground">
                            {t('files.dropHint', { size: props.maxFileMb })}
                        </p>
                    )}
                    <InputError
                        message={
                            uploadForm.errors.files ??
                            (uploadForm.errors as Record<string, string>).file
                        }
                    />

                    {denied && (
                        <div className="flex flex-wrap items-center gap-3 rounded-lg border border-dashed p-4 text-sm">
                            <KeyRound className="size-5 text-muted-foreground" />
                            <span className="me-auto">{t('files.denied')}</span>
                            <Button
                                size="sm"
                                onClick={() => setRequesting(true)}
                            >
                                {t('files.request.title')}
                            </Button>
                            <RequestAccessDialog
                                target={denied}
                                current={null}
                                open={requesting}
                                onOpenChange={setRequesting}
                            />
                        </div>
                    )}

                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="text-xs text-muted-foreground">
                                <tr className="border-b">
                                    <th className="py-2 text-start font-medium">
                                        {t('files.name')}
                                    </th>
                                    <th className="hidden py-2 text-start font-medium md:table-cell">
                                        {t('files.updated')}
                                    </th>
                                    <th className="hidden py-2 text-start font-medium sm:table-cell">
                                        {t('files.size')}
                                    </th>
                                    <th className="py-2 text-start font-medium">
                                        {t('files.yourAccess')}
                                    </th>
                                    <th className="w-10 py-2">
                                        <span className="sr-only">
                                            {t('files.actionsColumn')}
                                        </span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {items.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={5}
                                            className="py-10 text-center text-muted-foreground"
                                        >
                                            {view === 'trash'
                                                ? t('files.emptyTrash')
                                                : canUpload
                                                  ? t('files.emptyDrop')
                                                  : t('files.empty')}
                                        </td>
                                    </tr>
                                )}
                                {items.map((item) => (
                                    <Row
                                        key={`${item.type}-${item.id}`}
                                        item={item}
                                        inTrash={view === 'trash'}
                                        selected={
                                            details?.item.type === item.type &&
                                            details.item.id === item.id
                                        }
                                        isOwner={props.isOwner}
                                        onOpen={() => open(item)}
                                        onRename={() => setNaming(item)}
                                        onMove={() => setMoving(item)}
                                        onDetails={() =>
                                            item.type === 'file'
                                                ? open(item)
                                                : go({
                                                      folder: item.id,
                                                      info: 1,
                                                  })
                                        }
                                        onDelete={() => remove(item)}
                                    />
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>

                {details && (
                    <DetailsPanel
                        details={details}
                        members={props.members}
                        externalSharing={props.externalSharing}
                        onClose={() =>
                            go(
                                { ...base, file: undefined, info: undefined },
                                { keepState: true },
                            )
                        }
                    />
                )}
            </div>

            <NameDialog
                target={naming}
                parentId={folder?.id ?? null}
                onClose={() => setNaming(null)}
            />
            <MoveDialog
                item={moving}
                options={[
                    ...tree.roots.filter((r) => r.can.edit),
                    ...contents.folders.filter(
                        (f): f is FolderItem =>
                            f.type === 'folder' && f.can.edit,
                    ),
                ]}
                onClose={() => setMoving(null)}
            />
        </>
    );
}

function Row({
    item,
    inTrash,
    selected,
    isOwner,
    onOpen,
    onRename,
    onMove,
    onDetails,
    onDelete,
}: {
    item: LibraryItem;
    inTrash: boolean;
    selected: boolean;
    isOwner: boolean;
    onOpen: () => void;
    onRename: () => void;
    onMove: () => void;
    onDetails: () => void;
    onDelete: () => void;
}) {
    const { t } = useTranslation();
    const shortDate = useShortDate();
    const target = { type: item.type, id: item.id };

    return (
        <tr
            className={cn(
                'border-b last:border-0',
                selected && 'bg-muted/60',
                item.locked_out && 'text-muted-foreground',
            )}
        >
            <td className="py-2">
                <button
                    type="button"
                    onClick={onOpen}
                    className="flex max-w-full items-center gap-2.5 text-start"
                    disabled={item.locked_out}
                >
                    <ItemIcon item={item} />
                    <span className="flex min-w-0 flex-col">
                        <span className="truncate font-medium" dir="auto">
                            {item.name}
                        </span>
                        {item.type === 'file' && item.location && (
                            <span
                                className="truncate text-xs text-muted-foreground"
                                dir="auto"
                            >
                                {item.location}
                            </span>
                        )}
                        {item.type === 'file' && item.task && (
                            <span className="text-xs text-muted-foreground">
                                {item.task.ref}
                            </span>
                        )}
                    </span>
                </button>
            </td>
            <td className="hidden py-2 text-muted-foreground md:table-cell">
                {shortDate(item.deleted_at ?? item.updated_at)}
            </td>
            <td className="hidden py-2 text-muted-foreground tabular-nums sm:table-cell">
                {item.type === 'file' ? formatBytes(item.size) : ''}
            </td>
            <td className="py-2 text-xs">
                {item.locked_out
                    ? t('files.locked')
                    : item.level
                      ? t(`files.levels.${item.level}`)
                      : ''}
            </td>
            <td className="py-2 text-end">
                {item.locked_out ? (
                    isOwner && (
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() =>
                                router.post(reclaim.url(target), {}, KEEP)
                            }
                        >
                            {t('files.reclaim')}
                        </Button>
                    )
                ) : (
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button
                                variant="ghost"
                                size="icon"
                                className="size-8"
                                aria-label={t('files.actionsColumn')}
                            >
                                <MoreHorizontal className="size-4" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            {inTrash ? (
                                <>
                                    <DropdownMenuItem
                                        onSelect={() =>
                                            router.post(
                                                restore.url(target),
                                                {},
                                                KEEP,
                                            )
                                        }
                                    >
                                        <RotateCcw className="size-4" />
                                        {t('files.restore')}
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        className="text-destructive"
                                        onSelect={() => {
                                            if (
                                                window.confirm(
                                                    t('files.purgeConfirm', {
                                                        name: item.name,
                                                    }),
                                                )
                                            ) {
                                                router.delete(
                                                    purge.url(target),
                                                    KEEP,
                                                );
                                            }
                                        }}
                                    >
                                        <Trash2 className="size-4" />
                                        {t('files.purge')}
                                    </DropdownMenuItem>
                                </>
                            ) : (
                                <>
                                    <DropdownMenuItem onSelect={onDetails}>
                                        <Info className="size-4" />
                                        {t('files.details')}
                                    </DropdownMenuItem>
                                    {item.type === 'file' &&
                                        item.can.download && (
                                            <DropdownMenuItem asChild>
                                                <a
                                                    href={download.url({
                                                        file: item.id,
                                                    })}
                                                >
                                                    <Download className="size-4" />
                                                    {t('files.download')}
                                                </a>
                                            </DropdownMenuItem>
                                        )}
                                    {item.can.manage && (
                                        <DropdownMenuItem onSelect={onDetails}>
                                            <Share2 className="size-4" />
                                            {t('files.share.open')}
                                        </DropdownMenuItem>
                                    )}
                                    {item.can.edit &&
                                        !(
                                            item.type === 'folder' &&
                                            item.is_root
                                        ) && (
                                            <>
                                                <DropdownMenuItem
                                                    onSelect={onRename}
                                                >
                                                    <Pencil className="size-4" />
                                                    {t('files.rename')}
                                                </DropdownMenuItem>
                                                <DropdownMenuItem
                                                    onSelect={onMove}
                                                >
                                                    <ChevronRight className="size-4 rtl:rotate-180" />
                                                    {t('files.move')}
                                                </DropdownMenuItem>
                                            </>
                                        )}
                                    {item.can.manage &&
                                        !(
                                            item.type === 'folder' &&
                                            item.is_root
                                        ) && (
                                            <>
                                                <DropdownMenuSeparator />
                                                <DropdownMenuItem
                                                    className="text-destructive"
                                                    onSelect={onDelete}
                                                >
                                                    <Trash2 className="size-4" />
                                                    {t('files.delete')}
                                                </DropdownMenuItem>
                                            </>
                                        )}
                                </>
                            )}
                        </DropdownMenuContent>
                    </DropdownMenu>
                )}
            </td>
        </tr>
    );
}

/**
 * A new folder's name, or a new name for a file or folder.
 */
function NameDialog({
    target,
    parentId,
    onClose,
}: {
    target: LibraryItem | 'new' | null;
    parentId: number | null;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({ name: '' });
    const isNew = target === 'new';

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (!target) {
            return;
        }

        const done = {
            ...KEEP,
            onSuccess: () => {
                form.reset();
                onClose();
            },
        };

        if (isNew) {
            form.transform((data) => ({ ...data, parent_id: parentId }));
            form.post(storeFolder.url(), { ...done, preserveState: false });
        } else if (target.type === 'folder') {
            form.patch(updateFolder.url({ folder: target.id }), done);
        } else {
            form.patch(updateFile.url({ file: target.id }), done);
        }
    };

    return (
        <Dialog
            open={target !== null}
            onOpenChange={(next) => {
                if (!next) {
                    onClose();
                } else if (target && target !== 'new') {
                    form.setData('name', target.name);
                }
            }}
        >
            <DialogContent className="sm:max-w-sm">
                <DialogHeader>
                    <DialogTitle>
                        {isNew ? t('files.newFolder') : t('files.rename')}
                    </DialogTitle>
                </DialogHeader>
                <form onSubmit={submit} className="flex flex-col gap-3">
                    <div className="grid gap-1.5">
                        <Label htmlFor="item-name">{t('files.name')}</Label>
                        <Input
                            id="item-name"
                            dir="auto"
                            autoFocus
                            maxLength={200}
                            value={
                                form.data.name ||
                                (target && target !== 'new' && !form.isDirty
                                    ? target.name
                                    : form.data.name)
                            }
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                            required
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    <Button
                        type="submit"
                        disabled={form.processing}
                        className="self-end"
                    >
                        {form.processing && <Spinner />}
                        {t('common.save')}
                    </Button>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/**
 * Moves a file or folder to one of the main folders or a folder here.
 */
function MoveDialog({
    item,
    options,
    onClose,
}: {
    item: LibraryItem | null;
    options: FolderItem[];
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const [target, setTarget] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const choices = options.filter(
        (o) => !(item?.type === 'folder' && o.id === item.id),
    );

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (!item || !target) {
            return;
        }

        const url =
            item.type === 'folder'
                ? updateFolder.url({ folder: item.id })
                : updateFile.url({ file: item.id });
        const field = item.type === 'folder' ? 'parent_id' : 'folder_id';

        router.patch(
            url,
            { [field]: Number(target) },
            {
                ...KEEP,
                onError: (e) => setErrors(e),
                onSuccess: () => {
                    setTarget('');
                    setErrors({});
                    onClose();
                },
            },
        );
    };

    return (
        <Dialog
            open={item !== null}
            onOpenChange={(next) => !next && onClose()}
        >
            <DialogContent className="sm:max-w-sm">
                <DialogHeader>
                    <DialogTitle>
                        {t('files.moveTitle', { name: item?.name ?? '' })}
                    </DialogTitle>
                </DialogHeader>
                <form onSubmit={submit} className="flex flex-col gap-3">
                    <NativeSelect
                        aria-label={t('files.moveTo')}
                        value={target}
                        onChange={(e) => setTarget(e.target.value)}
                        required
                    >
                        <option value="">{t('files.moveTo')}</option>
                        {choices.map((f) => (
                            <option key={f.id} value={f.id}>
                                {f.name}
                            </option>
                        ))}
                    </NativeSelect>
                    <InputError message={errors.folder_id ?? errors.name} />
                    <Button type="submit" className="self-end">
                        {t('files.move')}
                    </Button>
                </form>
            </DialogContent>
        </Dialog>
    );
}

Files.layout = {
    breadcrumbs: [
        { title: 'nav.dashboard', href: companyDashboard() },
        { title: 'nav.files', href: index() },
    ],
};
