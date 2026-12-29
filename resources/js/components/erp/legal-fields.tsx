import { useTranslation } from 'react-i18next';
import { Field } from '@/components/erp/bits';
import { Input } from '@/components/ui/input';
import type { LegalDetails } from '@/types';

const FIELDS = [
    ['legal_name', 'sm:col-span-2'],
    ['tax_number', ''],
    ['registration_number', ''],
    ['building', ''],
    ['street', ''],
    ['district', ''],
    ['city', ''],
    ['postal_code', ''],
    ['country', ''],
] as const;
const LTR = new Set<string>([
    'tax_number',
    'registration_number',
    'postal_code',
    'country',
]);

/** The registered details of the company or of a client. */
export function LegalFields({
    value,
    onChange,
    errors,
}: {
    value: LegalDetails;
    onChange: (value: LegalDetails) => void;
    errors: Partial<Record<string, string>>;
}) {
    const { t } = useTranslation();

    return (
        <div className="grid gap-4 sm:grid-cols-2">
            {FIELDS.map(([field, className]) => (
                <Field
                    key={field}
                    id={`legal-${field}`}
                    label={t(`erp.legal.${field}`)}
                    error={errors[`legal.${field}`]}
                    className={className}
                >
                    <Input
                        id={`legal-${field}`}
                        value={value[field] ?? ''}
                        dir={LTR.has(field) ? 'ltr' : 'auto'}
                        maxLength={field === 'country' ? 2 : undefined}
                        onChange={(e) =>
                            onChange({ ...value, [field]: e.target.value })
                        }
                    />
                </Field>
            ))}
        </div>
    );
}
