import { router, useForm } from '@inertiajs/react';
import { useEffect } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import { Field } from '@/components/erp/bits';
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
import { Textarea } from '@/components/ui/textarea';

export const KEEP = { preserveScroll: true } as const;

/** For a button with no form to show an error in: it's said in a toast. */
export const ACT = {
    ...KEEP,
    onError: (errors: Record<string, string>) => {
        toast.error(Object.values(errors)[0]);
    },
};

/** A dialog around a form, with Cancel and one button that sends it. */
export function FormDialog({
    open,
    onClose,
    title,
    description,
    submitLabel,
    destructive = false,
    processing,
    onSubmit,
    error,
    children,
    wide = false,
}: {
    open: boolean;
    onClose: () => void;
    title: string;
    description?: ReactNode;
    submitLabel?: string;
    destructive?: boolean;
    processing: boolean;
    onSubmit: () => void;
    /** An error that belongs to no field. */
    error?: string;
    children: ReactNode;
    wide?: boolean;
}) {
    const { t } = useTranslation();

    const submit = (event: FormEvent) => {
        event.preventDefault();
        onSubmit();
    };

    return (
        <Dialog open={open} onOpenChange={(next) => !next && onClose()}>
            <DialogContent
                className={`max-h-[90svh] overflow-y-auto ${wide ? 'sm:max-w-2xl' : 'sm:max-w-lg'}`}
            >
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>{title}</DialogTitle>
                        <DialogDescription
                            className={description ? undefined : 'sr-only'}
                        >
                            {description ?? title}
                        </DialogDescription>
                    </DialogHeader>
                    {children}
                    <InputError message={error} />
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                        >
                            {t('common.cancel')}
                        </Button>
                        <Button
                            type="submit"
                            variant={destructive ? 'destructive' : 'default'}
                            disabled={processing}
                        >
                            {processing && <Spinner />}
                            {submitLabel ?? t('common.save')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** Asks for the reason of something before doing it. */
export function ReasonDialog({
    url,
    field,
    open,
    onClose,
    title,
    description,
    label,
    submitLabel,
}: {
    url: string;
    field: 'reason' | 'note';
    open: boolean;
    onClose: () => void;
    title: string;
    description: string;
    label: string;
    submitLabel: string;
}) {
    const form = useForm({ text: '' });
    const errors = form.errors as Partial<Record<string, string>>;

    useEffect(() => {
        if (open) {
            form.clearErrors();
            form.setData('text', '');
        }
        // Only when it opens.
    }, [open]);

    const submit = () => {
        form.transform((data) => ({ [field]: data.text }));
        form.post(url, { ...KEEP, onSuccess: onClose });
    };

    return (
        <FormDialog
            open={open}
            onClose={onClose}
            title={title}
            description={description}
            submitLabel={submitLabel}
            destructive
            processing={form.processing}
            onSubmit={submit}
            error={
                errors.document ??
                errors.expense ??
                errors.leave ??
                errors.advance
            }
        >
            <Field id="reason" label={label} error={errors[field]}>
                <Textarea
                    id="reason"
                    rows={3}
                    maxLength={500}
                    required
                    value={form.data.text}
                    onChange={(e) => form.setData('text', e.target.value)}
                />
            </Field>
        </FormDialog>
    );
}

/** Asks, then deletes. */
export function confirmDelete(question: string, url: string) {
    if (window.confirm(question)) {
        router.delete(url, ACT);
    }
}
