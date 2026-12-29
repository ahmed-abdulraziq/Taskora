import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { ACCESS_LEVELS } from '@/lib/files';
import { store as storeRequest } from '@/routes/files/requests';
import type { AccessLevel } from '@/types';

/**
 * Ask for access to a folder or file (T-408). The request goes to whoever
 * manages it, by email and on their Approvals page.
 */
export function RequestAccessDialog({
    target,
    current,
    open,
    onOpenChange,
}: {
    target: { type: 'folder' | 'file'; id: number };
    current: AccessLevel | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const { t } = useTranslation();
    const higher = ACCESS_LEVELS.filter(
        (level) =>
            !current ||
            ACCESS_LEVELS.indexOf(level) > ACCESS_LEVELS.indexOf(current),
    );
    const form = useForm<{ level: AccessLevel; message: string }>({
        level: higher[0] ?? 'view',
        message: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(storeRequest.url(target), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                form.reset();
                onOpenChange(false);
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{t('files.request.title')}</DialogTitle>
                    <DialogDescription>
                        {t('files.request.intro')}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="flex flex-col gap-3">
                    <div className="grid gap-1.5">
                        <Label htmlFor="request-level">
                            {t('files.share.level')}
                        </Label>
                        <NativeSelect
                            id="request-level"
                            value={form.data.level}
                            onChange={(e) =>
                                form.setData(
                                    'level',
                                    e.target.value as AccessLevel,
                                )
                            }
                        >
                            {higher.map((level) => (
                                <option key={level} value={level}>
                                    {t(`files.levels.${level}`)}
                                </option>
                            ))}
                        </NativeSelect>
                        <InputError message={form.errors.level} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="request-message">
                            {t('files.request.message')}
                        </Label>
                        <Textarea
                            id="request-message"
                            dir="auto"
                            maxLength={500}
                            value={form.data.message}
                            onChange={(e) =>
                                form.setData('message', e.target.value)
                            }
                        />
                        <InputError message={form.errors.message} />
                    </div>
                    <Button
                        type="submit"
                        disabled={form.processing}
                        className="self-end"
                    >
                        {form.processing && <Spinner />}
                        {t('files.request.send')}
                    </Button>
                </form>
            </DialogContent>
        </Dialog>
    );
}
