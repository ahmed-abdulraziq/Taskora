import { useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Field } from '@/components/erp/bits';
import { FormDialog, KEEP } from '@/components/erp/dialogs';
import { SkillsInput, SpecialtyOptions } from '@/components/market/bits';
import { NativeSelect } from '@/components/native-select';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { store, update } from '@/routes/market';
import type { PostedProject, Specialty } from '@/types';

const CURRENCIES = ['SAR', 'EGP', 'AED', 'QAR', 'USD', 'EUR', 'GBP'];

/** The day this many days from now, as 2027-01-31. */
function daysAhead(days: number): string {
    const day = new Date();
    day.setDate(day.getDate() + days);

    return day.toLocaleDateString('en-CA');
}

/** Posts work for freelancers, or changes it. */
export function ProjectDialog({
    project,
    currency = 'SAR',
    onClose,
}: {
    project: PostedProject | null;
    /** The company's own. */
    currency?: string;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({
        title: project?.title ?? '',
        description: project?.description ?? '',
        specialty: project?.specialty ?? ('development' as Specialty),
        skills: project?.skills ?? [],
        budget_min: project ? String(Number(project.budget_min)) : '',
        budget_max: project ? String(Number(project.budget_max)) : '',
        currency: project?.currency ?? currency,
        days: String(project?.days ?? 14),
        closes_on: project?.closes_on ?? daysAhead(14),
    });
    const { data, setData, errors } = form;

    const submit = () => {
        const done = { ...KEEP, onSuccess: onClose };

        if (project) {
            form.put(update.url({ marketProject: project.id }), done);
        } else {
            form.post(store.url(), done);
        }
    };

    return (
        <FormDialog
            open
            wide
            onClose={onClose}
            title={t(project ? 'market.editProject' : 'market.newProject')}
            submitLabel={project ? undefined : t('market.post')}
            processing={form.processing}
            onSubmit={submit}
            error={(errors as Partial<Record<string, string>>).project}
        >
            <Field
                id="mp-title"
                label={t('market.fields.title')}
                error={errors.title}
            >
                <Input
                    id="mp-title"
                    required
                    maxLength={120}
                    value={data.title}
                    onChange={(e) => setData('title', e.target.value)}
                />
            </Field>
            <Field
                id="mp-description"
                label={t('market.fields.description')}
                hint={t('market.fields.descriptionHint')}
                error={errors.description}
            >
                <Textarea
                    id="mp-description"
                    required
                    rows={7}
                    maxLength={10000}
                    value={data.description}
                    onChange={(e) => setData('description', e.target.value)}
                />
            </Field>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field
                    id="mp-specialty"
                    label={t('market.specialty')}
                    error={errors.specialty}
                >
                    <NativeSelect
                        id="mp-specialty"
                        value={data.specialty}
                        onChange={(e) =>
                            setData('specialty', e.target.value as Specialty)
                        }
                    >
                        <SpecialtyOptions />
                    </NativeSelect>
                </Field>
                <Field
                    id="mp-skills"
                    label={t('market.skills')}
                    error={errors.skills}
                >
                    <SkillsInput
                        id="mp-skills"
                        value={data.skills}
                        onChange={(skills) => setData('skills', skills)}
                    />
                </Field>
            </div>
            <div className="grid gap-4 sm:grid-cols-3">
                <Field
                    id="mp-min"
                    label={t('market.fields.budgetMin')}
                    error={errors.budget_min}
                >
                    <Input
                        id="mp-min"
                        type="number"
                        min={1}
                        step="0.01"
                        required
                        value={data.budget_min}
                        onChange={(e) => setData('budget_min', e.target.value)}
                    />
                </Field>
                <Field
                    id="mp-max"
                    label={t('market.fields.budgetMax')}
                    error={errors.budget_max}
                >
                    <Input
                        id="mp-max"
                        type="number"
                        min={1}
                        step="0.01"
                        required
                        value={data.budget_max}
                        onChange={(e) => setData('budget_max', e.target.value)}
                    />
                </Field>
                <Field
                    id="mp-currency"
                    label={t('market.fields.currency')}
                    error={errors.currency}
                >
                    <NativeSelect
                        id="mp-currency"
                        value={data.currency}
                        onChange={(e) => setData('currency', e.target.value)}
                    >
                        {CURRENCIES.map((code) => (
                            <option key={code} value={code}>
                                {code}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field
                    id="mp-days"
                    label={t('market.fields.days')}
                    error={errors.days}
                >
                    <Input
                        id="mp-days"
                        type="number"
                        min={1}
                        max={365}
                        required
                        value={data.days}
                        onChange={(e) => setData('days', e.target.value)}
                    />
                </Field>
                <Field
                    id="mp-closes"
                    label={t('market.fields.closesOn')}
                    error={errors.closes_on}
                >
                    <Input
                        id="mp-closes"
                        type="date"
                        required
                        min={daysAhead(0)}
                        max={daysAhead(90)}
                        value={data.closes_on}
                        onChange={(e) => setData('closes_on', e.target.value)}
                    />
                </Field>
            </div>
        </FormDialog>
    );
}
