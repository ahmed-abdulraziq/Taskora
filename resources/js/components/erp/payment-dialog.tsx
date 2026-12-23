import { useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Field } from '@/components/erp/bits';
import { FormDialog, KEEP } from '@/components/erp/dialogs';
import { NativeSelect } from '@/components/native-select';
import { Input } from '@/components/ui/input';
import { isoDay } from '@/lib/erp';
import type { PaymentMethod } from '@/types';

const METHODS: PaymentMethod[] = [
    'transfer',
    'cash',
    'card',
    'cheque',
    'other',
];

/** Money that came from a client, or went to a supplier. */
export function PaymentDialog({
    url,
    amount,
    currency,
    help,
    onClose,
}: {
    url: string;
    /** What's left, to start from. */
    amount: string;
    currency: string;
    help: string;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm<{
        amount: string;
        paid_on: string;
        method: PaymentMethod;
        reference: string;
    }>({
        amount,
        paid_on: isoDay(),
        method: 'transfer',
        reference: '',
    });

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t('erp.payments.record')}
            description={help}
            processing={form.processing}
            onSubmit={() =>
                form.post(url, {
                    ...KEEP,
                    onSuccess: onClose,
                })
            }
        >
            <div className="grid grid-cols-2 gap-4">
                <Field
                    id="pay-amount"
                    label={t('erp.expenses.amountIn', {
                        currency,
                    })}
                    error={form.errors.amount}
                >
                    <Input
                        id="pay-amount"
                        inputMode="decimal"
                        dir="ltr"
                        required
                        value={form.data.amount}
                        onChange={(e) => form.setData('amount', e.target.value)}
                    />
                </Field>
                <Field
                    id="pay-day"
                    label={t('erp.payments.paidOn')}
                    error={form.errors.paid_on}
                >
                    <Input
                        id="pay-day"
                        type="date"
                        required
                        value={form.data.paid_on}
                        onChange={(e) =>
                            form.setData('paid_on', e.target.value)
                        }
                    />
                </Field>
                <Field
                    id="pay-method"
                    label={t('erp.payments.method')}
                    error={form.errors.method}
                >
                    <NativeSelect
                        id="pay-method"
                        value={form.data.method}
                        onChange={(e) =>
                            form.setData(
                                'method',
                                e.target.value as PaymentMethod,
                            )
                        }
                    >
                        {METHODS.map((method) => (
                            <option key={method} value={method}>
                                {t(`erp.payments.methods.${method}`)}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    id="pay-reference"
                    label={t('erp.payments.reference')}
                    error={form.errors.reference}
                >
                    <Input
                        id="pay-reference"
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
