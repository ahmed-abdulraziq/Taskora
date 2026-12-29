import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Field } from '@/components/erp/bits';
import { Input } from '@/components/ui/input';

const ENDS = ['from', 'to'] as const;

export type Period = { from: string; to: string };

/** The first and last day a page is about. */
export function PeriodPicker({
    value,
    onChange,
}: {
    value: Period;
    onChange: (period: Period) => void;
}) {
    const { t } = useTranslation();
    const errors = usePage().props.errors as Partial<Record<string, string>>;

    return (
        <div className="flex flex-wrap gap-3">
            {ENDS.map((field) => (
                <Field
                    key={field}
                    id={`period-${field}`}
                    label={t(`erp.profit.${field}`)}
                    error={errors[field]}
                >
                    <Input
                        id={`period-${field}`}
                        type="date"
                        value={value[field]}
                        onChange={(e) =>
                            e.target.value &&
                            onChange({ ...value, [field]: e.target.value })
                        }
                    />
                </Field>
            ))}
        </div>
    );
}
