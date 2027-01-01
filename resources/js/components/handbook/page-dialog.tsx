import { useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Field } from '@/components/erp/bits';
import { FormDialog, KEEP } from '@/components/erp/dialogs';
import { NativeSelect } from '@/components/native-select';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { store, update } from '@/routes/handbook';
import type { CompanyPage, HandbookOptions, PageKind } from '@/types';

const CHECKS = [
    'pinned',
    'confirm',
    'published',
    'read_again',
    'email',
] as const;

/** Writes a page or an announcement. */
export function PageDialog({
    page,
    kind,
    options,
    onClose,
}: {
    page: CompanyPage | null;
    kind: PageKind;
    options: HandbookOptions;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const form = useForm({
        kind,
        title: page?.title ?? '',
        body: page?.body ?? '',
        section: page?.section ?? '',
        department_id: page?.department ? String(page.department.id) : '',
        pinned: page?.pinned ?? false,
        confirm: page?.confirm ?? false,
        published: page ? page.published_at !== null : true,
        email: !page && kind === 'announcement',
        read_again: false,
    });
    const { data, setData, errors } = form;
    const live = page !== null && page.published_at !== null;

    // Which choices make sense for what's being saved.
    const checks = CHECKS.filter(
        (name) =>
            ({
                pinned: kind === 'announcement',
                confirm: true,
                published: true,
                read_again: live && data.published,
                email: data.published && (!live || data.read_again),
            })[name],
    );

    return (
        <FormDialog
            open
            onClose={onClose}
            title={t(`handbook.${page ? 'edit' : 'new'}.${kind}`)}
            submitLabel={data.published ? undefined : t('handbook.saveDraft')}
            processing={form.processing}
            wide
            onSubmit={() => {
                const done = { ...KEEP, onSuccess: onClose };

                if (page) {
                    form.put(update.url({ companyPage: page.id }), done);
                } else {
                    form.post(store.url(), done);
                }
            }}
        >
            <Field
                id="hp-title"
                label={t('handbook.fields.title')}
                error={errors.title}
            >
                <Input
                    id="hp-title"
                    required
                    maxLength={150}
                    value={data.title}
                    onChange={(e) => setData('title', e.target.value)}
                />
            </Field>
            <Field
                id="hp-body"
                label={t('handbook.fields.body')}
                hint={t('handbook.fields.bodyHint')}
                error={errors.body}
            >
                <Textarea
                    id="hp-body"
                    required
                    rows={12}
                    maxLength={50000}
                    dir="auto"
                    value={data.body}
                    onChange={(e) => setData('body', e.target.value)}
                />
            </Field>
            <div className="grid gap-4 sm:grid-cols-2">
                {kind === 'handbook' && (
                    <Field
                        id="hp-section"
                        label={t('handbook.fields.section')}
                        error={errors.section}
                    >
                        <Input
                            id="hp-section"
                            maxLength={60}
                            list="hp-sections"
                            value={data.section}
                            onChange={(e) => setData('section', e.target.value)}
                        />
                        <datalist id="hp-sections">
                            {options.sections.map((section) => (
                                <option key={section} value={section} />
                            ))}
                        </datalist>
                    </Field>
                )}
                <Field
                    id="hp-department"
                    label={t('handbook.fields.for')}
                    error={errors.department_id}
                >
                    <NativeSelect
                        id="hp-department"
                        value={data.department_id}
                        onChange={(e) =>
                            setData('department_id', e.target.value)
                        }
                    >
                        <option value="">{t('handbook.everyone')}</option>
                        {options.departments.map((department) => (
                            <option key={department.id} value={department.id}>
                                {department.name}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            </div>
            <div className="grid gap-3">
                {checks.map((name) => (
                    <label
                        key={name}
                        className="flex items-center gap-2 text-sm"
                    >
                        <Checkbox
                            checked={data[name]}
                            onCheckedChange={(v) => setData(name, v === true)}
                        />
                        {t(`handbook.fields.${name}`)}
                    </label>
                ))}
            </div>
        </FormDialog>
    );
}
