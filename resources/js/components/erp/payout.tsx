import { useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Field, Money } from '@/components/erp/bits';
import { FormDialog, KEEP } from '@/components/erp/dialogs';
import { NativeSelect } from '@/components/native-select';
import { Input } from '@/components/ui/input';
import { isoDay } from '@/lib/erp';

const PAY_METHODS = ['transfer', 'cash', 'cheque', 'other'] as const;

/** When and how salaries or a settlement went out. */
export function PayoutDialog({
    url,
    amount,
    currency,
    help,
    onClose,
}: {
    url: string;
    amount: string;
    currency: string;
    help: string;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({
        paid_on: isoDay(),
        method: 'transfer',
        reference: '',
    });
    const errors = form.errors as Partial<Record<string, string>>;

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t('erp.payroll.pay')}
            description={
                <>
                    <Money amount={amount} currency={currency} />
                    <span className="mt-1 block">{help}</span>
                </>
            }
            submitLabel={t('erp.payroll.pay')}
            processing={form.processing}
            onSubmit={() =>
                form.post(url, {
                    ...KEEP,
                    onSuccess: onClose,
                })
            }
            error={errors.payroll ?? errors.settlement}
        >
            <div className="grid grid-cols-2 gap-4">
                <Field
                    id="pa-day"
                    label={t('erp.leave.day')}
                    error={errors.paid_on}
                >
                    <Input
                        id="pa-day"
                        type="date"
                        required
                        value={form.data.paid_on}
                        onChange={(e) =>
                            form.setData('paid_on', e.target.value)
                        }
                    />
                </Field>
                <Field
                    id="pa-method"
                    label={t('erp.advances.method')}
                    error={errors.method}
                >
                    <NativeSelect
                        id="pa-method"
                        value={form.data.method}
                        onChange={(e) => form.setData('method', e.target.value)}
                    >
                        {PAY_METHODS.map((one) => (
                            <option key={one} value={one}>
                                {t(`erp.payments.methods.${one}`)}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    id="pa-ref"
                    label={t('erp.advances.reference')}
                    error={errors.reference}
                    className="col-span-2"
                >
                    <Input
                        id="pa-ref"
                        dir="auto"
                        maxLength={120}
                        value={form.data.reference}
                        onChange={(e) =>
                            form.setData('reference', e.target.value)
                        }
                    />
                </Field>
            </div>
        </FormDialog>
    );
}
