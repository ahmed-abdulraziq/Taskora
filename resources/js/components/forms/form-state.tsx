import { useTranslation } from 'react-i18next';
import { Pill } from '@/components/erp/bits';
import type { RequestForm } from '@/types';

/** Whether people can send it now. */
export function FormState({ form }: { form: RequestForm }) {
    const { t } = useTranslation();

    return (
        <Pill tone={form.takes_answers ? 'good' : 'neutral'}>
            {t(
                form.takes_answers
                    ? 'forms.states.open'
                    : 'forms.states.closed',
            )}
        </Pill>
    );
}
