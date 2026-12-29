import { router } from '@inertiajs/react';
import { CircleAlert, CircleCheck, Upload } from 'lucide-react';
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
import { importMethod } from '@/routes/invitations';
import { preview } from '@/routes/invitations/import';

type Row = {
    line: number;
    email: string;
    name: string;
    department: string;
    role: string;
    error: string | null;
};

// The columns the file has, the same in every language.
const SAMPLE = 'email,name,department,role';
const ROLE_KEYS = ['owner', 'admin', 'manager', 'member', 'guest'];

/**
 * Bulk invite (T-120): pick an Excel file or a CSV, see every row and why a row can't be
 * sent, then send the rest.
 */
export function ImportInvitationsDialog({
    open,
    onOpenChange,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const { t } = useTranslation();
    const input = useRef<HTMLInputElement>(null);
    const [rows, setRows] = useState<Row[] | null>(null);
    const [error, setError] = useState<string | undefined>();
    const [processing, setProcessing] = useState(false);
    const good = rows?.filter((row) => row.error === null) ?? [];

    // The checked rows come back once, right after the upload.
    useEffect(
        () =>
            router.on('flash', (event) => {
                const flash = (event as CustomEvent).detail?.flash as
                    | { importPreview?: Row[] }
                    | undefined;

                if (flash?.importPreview) {
                    setRows(flash.importPreview);
                }
            }),
        [],
    );

    useEffect(() => {
        if (!open) {
            setRows(null);
            setError(undefined);
        }
    }, [open]);

    const upload = (file: File | undefined) => {
        if (!file) {
            return;
        }

        setProcessing(true);
        setError(undefined);
        router.post(
            preview.url(),
            { file },
            {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onError: (errors) => setError(errors.file),
                onFinish: () => {
                    setProcessing(false);

                    if (input.current) {
                        input.current.value = '';
                    }
                },
            },
        );
    };

    const send = () => {
        setProcessing(true);
        router.post(
            importMethod.url(),
            {
                rows: good.map(({ email, name, department, role }) => ({
                    email,
                    name,
                    department,
                    role,
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => onOpenChange(false),
                onError: (errors) => setError(Object.values(errors)[0]),
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>{t('members.import.title')}</DialogTitle>
                    <DialogDescription>
                        {t('members.import.description')}
                    </DialogDescription>
                </DialogHeader>

                <div className="grid gap-3">
                    <code
                        dir="ltr"
                        className="w-fit rounded-md bg-muted px-2 py-1 text-xs"
                    >
                        {SAMPLE}
                    </code>
                    <div>
                        <input
                            ref={input}
                            type="file"
                            accept=".xlsx,.csv"
                            className="sr-only"
                            id="import-file"
                            onChange={(e) => upload(e.target.files?.[0])}
                        />
                        <Button
                            variant="outline"
                            onClick={() => input.current?.click()}
                            disabled={processing}
                        >
                            {processing && !rows ? <Spinner /> : <Upload />}
                            {rows
                                ? t('members.import.another')
                                : t('members.import.pick')}
                        </Button>
                    </div>
                    <InputError message={error} />

                    {rows && (
                        <div className="max-h-80 overflow-auto rounded-xl border">
                            <table className="w-full text-sm">
                                <thead className="sticky top-0 bg-muted text-xs text-muted-foreground">
                                    <tr>
                                        <th className="px-3 py-2 text-start font-medium">
                                            #
                                        </th>
                                        <th className="px-3 py-2 text-start font-medium">
                                            {t('members.email')}
                                        </th>
                                        <th className="px-3 py-2 text-start font-medium">
                                            {t('members.name')}
                                        </th>
                                        <th className="px-3 py-2 text-start font-medium">
                                            {t('members.department')}
                                        </th>
                                        <th className="px-3 py-2 text-start font-medium">
                                            {t('members.role')}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.map((row) => (
                                        <tr
                                            key={row.line}
                                            className={cn(
                                                'border-t align-top',
                                                row.error && 'bg-destructive/5',
                                            )}
                                        >
                                            <td className="px-3 py-2 text-muted-foreground tabular-nums">
                                                {row.line}
                                            </td>
                                            <td className="px-3 py-2">
                                                <span className="flex items-start gap-1.5">
                                                    {row.error ? (
                                                        <CircleAlert className="mt-0.5 size-4 shrink-0 text-destructive" />
                                                    ) : (
                                                        <CircleCheck className="mt-0.5 size-4 shrink-0 text-emerald-600" />
                                                    )}
                                                    <span className="grid">
                                                        <span dir="ltr">
                                                            {row.email}
                                                        </span>
                                                        {row.error && (
                                                            <span className="text-xs text-destructive">
                                                                {row.error}
                                                            </span>
                                                        )}
                                                    </span>
                                                </span>
                                            </td>
                                            <td
                                                className="px-3 py-2"
                                                dir="auto"
                                            >
                                                {row.name}
                                            </td>
                                            <td
                                                className="px-3 py-2"
                                                dir="auto"
                                            >
                                                {row.department}
                                            </td>
                                            <td className="px-3 py-2">
                                                {ROLE_KEYS.includes(row.role)
                                                    ? t(`roles.${row.role}`)
                                                    : row.role}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </div>

                <DialogFooter>
                    {rows && (
                        <span className="me-auto self-center text-sm text-muted-foreground">
                            {t('members.import.summary', {
                                good: good.length,
                                bad: rows.length - good.length,
                            })}
                        </span>
                    )}
                    <Button
                        variant="outline"
                        onClick={() => onOpenChange(false)}
                    >
                        {t('common.cancel')}
                    </Button>
                    <Button
                        onClick={send}
                        disabled={processing || good.length === 0}
                    >
                        {processing && rows && <Spinner />}
                        {t('members.import.send', { n: good.length })}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
