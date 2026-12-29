import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { deactivate } from '@/routes/members';

type Person = { id: number; name: string };

/**
 * Offboarding (T-120): the person is signed out everywhere at once, and
 * their open tasks go to someone else, or to no one.
 */
export function DeactivateDialog({
    member,
    openTasks,
    heirs,
    onClose,
}: {
    member: { id: number; user: Person } | null;
    openTasks: number;
    heirs: Person[];
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const [heir, setHeir] = useState('');
    const [error, setError] = useState<string | undefined>();
    const [processing, setProcessing] = useState(false);

    useEffect(() => {
        setHeir('');
        setError(undefined);
    }, [member?.id]);

    const submit = () => {
        if (!member) {
            return;
        }

        setProcessing(true);
        router.post(
            deactivate.url({ member: member.id }),
            { hand_over_to: heir === '' ? null : Number(heir) },
            {
                preserveScroll: true,
                onSuccess: onClose,
                onError: (errors) =>
                    setError(errors.hand_over_to ?? errors.member),
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <Dialog
            open={member !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        {t('members.deactivate.title', {
                            name: member?.user.name,
                        })}
                    </DialogTitle>
                    <DialogDescription>
                        {t('members.deactivate.description')}
                    </DialogDescription>
                </DialogHeader>
                <div className="grid gap-2">
                    <Label htmlFor="hand-over-to">
                        {t('members.deactivate.handOver', {
                            n: openTasks,
                        })}
                    </Label>
                    <NativeSelect
                        id="hand-over-to"
                        value={heir}
                        onChange={(e) => setHeir(e.target.value)}
                        disabled={openTasks === 0}
                    >
                        <option value="">
                            {t('members.deactivate.nobody')}
                        </option>
                        {heirs.map((person) => (
                            <option key={person.id} value={person.id}>
                                {person.name}
                            </option>
                        ))}
                    </NativeSelect>
                    <InputError message={error} />
                </div>
                <DialogFooter>
                    <Button variant="outline" onClick={onClose}>
                        {t('common.cancel')}
                    </Button>
                    <Button
                        variant="destructive"
                        onClick={submit}
                        disabled={processing}
                    >
                        {processing && <Spinner />}
                        {t('members.deactivate.confirm')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
