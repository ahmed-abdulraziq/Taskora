import { router } from '@inertiajs/react';
import {
    CircleAlert,
    CircleCheck,
    Download,
    FileSpreadsheet,
    Upload,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { preview, store, template } from '@/routes/imports';

type Preview = {
    columns: { key: string; label: string }[];
    ignored: string[];
    rows: {
        line: number;
        values: Record<string, string>;
        error: string | null;
    }[];
};

type Target =
    | { target: 'clients' | 'items'; project?: undefined }
    | { target: 'tasks'; project: string };

/** The button that opens the import, and its dialog. */
export function SheetImportButton(props: Target) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);

    return (
        <>
            <Button variant="outline" onClick={() => setOpen(true)}>
                <FileSpreadsheet />
                {t('imports.open')}
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                {/* Closing it forgets the file. */}
                {open && (
                    <SheetImport {...props} onClose={() => setOpen(false)} />
                )}
            </Dialog>
        </>
    );
}

/**
 * Adding many at once from an Excel file or a CSV: pick the file, see
 * every row and why one can't be added, then add the rest.
 */
function SheetImport({
    target,
    project,
    onClose,
}: Target & { onClose: () => void }) {
    const { t } = useTranslation();
    const input = useRef<HTMLInputElement>(null);
    const [file, setFile] = useState<Preview | null>(null);
    const [error, setError] = useState<string | undefined>();
    const [processing, setProcessing] = useState(false);
    const where = { target, project };
    const good = file?.rows.filter((row) => row.error === null) ?? [];

    // The checked rows come back once, right after the upload.
    useEffect(
        () =>
            router.on('flash', (event) => {
                const flash = (event as CustomEvent).detail?.flash as
                    | { sheetPreview?: Preview }
                    | undefined;

                if (flash?.sheetPreview) {
                    setFile(flash.sheetPreview);
                }
            }),
        [],
    );

    const upload = (chosen: File | undefined) => {
        if (!chosen) {
            return;
        }

        setProcessing(true);
        setError(undefined);
        setFile(null);
        router.post(
            preview.url(where),
            { file: chosen },
            {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onError: (errors) => setError(Object.values(errors)[0]),
                onFinish: () => {
                    setProcessing(false);

                    if (input.current) {
                        input.current.value = '';
                    }
                },
            },
        );
    };

    const add = () => {
        setProcessing(true);
        setError(undefined);
        router.post(
            store.url(where),
            { rows: good.map((row) => row.values) },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: onClose,
                onError: (errors) => setError(Object.values(errors)[0]),
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-4xl">
            <DialogHeader>
                <DialogTitle>{t(`imports.titles.${target}`)}</DialogTitle>
                <DialogDescription>
                    {t('imports.description')}
                </DialogDescription>
            </DialogHeader>

            <div className="grid min-w-0 gap-3">
                <div className="flex flex-wrap gap-2">
                    <input
                        ref={input}
                        type="file"
                        accept=".xlsx,.csv"
                        className="sr-only"
                        tabIndex={-1}
                        aria-label={t('imports.pick')}
                        data-test="import-file"
                        onChange={(e) => upload(e.target.files?.[0])}
                    />
                    <Button
                        variant={file ? 'outline' : 'default'}
                        onClick={() => input.current?.click()}
                        disabled={processing}
                    >
                        {processing && !file ? <Spinner /> : <Upload />}
                        {file ? t('imports.another') : t('imports.pick')}
                    </Button>
                    <Button variant="outline" asChild>
                        <a href={template.url(where)} download>
                            <Download />
                            {t('imports.template')}
                        </a>
                    </Button>
                </div>
                <InputError message={error} />

                {file && file.ignored.length > 0 && (
                    <p className="text-sm text-muted-foreground">
                        {t('imports.ignored', {
                            names: file.ignored.join(' · '),
                        })}
                    </p>
                )}

                {file && (
                    <div className="max-h-96 overflow-auto rounded-xl border">
                        <table className="w-full text-sm">
                            <thead className="sticky top-0 bg-muted text-xs text-muted-foreground">
                                <tr>
                                    <th className="px-3 py-2 text-start font-medium">
                                        {t('imports.line')}
                                    </th>
                                    {file.columns.map((column) => (
                                        <th
                                            key={column.key}
                                            className="px-3 py-2 text-start font-medium whitespace-nowrap"
                                        >
                                            {column.label}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {file.rows.map((row) => (
                                    <tr
                                        key={row.line}
                                        className={cn(
                                            'border-t align-top',
                                            row.error && 'bg-destructive/5',
                                        )}
                                    >
                                        <td className="px-3 py-2 text-muted-foreground tabular-nums">
                                            <span className="flex items-center gap-1.5">
                                                {row.error ? (
                                                    <CircleAlert className="size-4 shrink-0 text-destructive" />
                                                ) : (
                                                    <CircleCheck className="size-4 shrink-0 text-emerald-600" />
                                                )}
                                                {row.line}
                                            </span>
                                        </td>
                                        {file.columns.map((column, i) => (
                                            <td
                                                key={column.key}
                                                className="max-w-64 min-w-24 px-3 py-2"
                                            >
                                                <span
                                                    className="line-clamp-2 break-words"
                                                    dir="auto"
                                                >
                                                    {row.values[column.key]}
                                                </span>
                                                {i === 0 && row.error && (
                                                    <span className="text-xs text-destructive">
                                                        {row.error}
                                                    </span>
                                                )}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>

            <DialogFooter>
                {file && (
                    <span className="me-auto self-center text-sm text-muted-foreground">
                        {t('imports.summary', {
                            good: good.length,
                            bad: file.rows.length - good.length,
                        })}
                    </span>
                )}
                <Button variant="outline" onClick={onClose}>
                    {t('common.cancel')}
                </Button>
                {file && (
                    <Button
                        onClick={add}
                        disabled={processing || good.length === 0}
                    >
                        {processing && <Spinner />}
                        {t('imports.add', { n: good.length })}
                    </Button>
                )}
            </DialogFooter>
        </DialogContent>
    );
}
