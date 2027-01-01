import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Empty, ErpPage, Facts } from '@/components/erp/bits';
import { RequestFormDialog } from '@/components/forms/form-dialog';
import { FormState } from '@/components/forms/form-state';
import { Button } from '@/components/ui/button';
import { index, show } from '@/routes/forms';
import type { FormOptions, RequestForm } from '@/types';

/** The forms people outside the company fill in. */
export default function Forms({
    forms,
    options,
}: {
    forms: RequestForm[];
    options: FormOptions;
}) {
    const { t } = useTranslation();
    const [adding, setAdding] = useState(false);

    setLayoutProps({
        breadcrumbs: [{ title: t('forms.title'), href: index() }],
    });

    return (
        <>
            <Head title={t('forms.title')} />
            <ErpPage
                title={t('forms.title')}
                description={t('forms.description')}
                actions={
                    <Button onClick={() => setAdding(true)}>
                        <Plus />
                        {t('forms.new')}
                    </Button>
                }
            >
                {forms.length === 0 ? (
                    <Empty
                        title={t('forms.emptyTitle')}
                        text={t('forms.emptyText')}
                    />
                ) : (
                    <ul className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        {forms.map((form) => (
                            <li key={form.id}>
                                <Link
                                    href={show({ requestForm: form.id })}
                                    className="grid h-full content-start gap-2 rounded-2xl border bg-card p-4 hover:bg-muted/40"
                                >
                                    <span className="flex items-start gap-2">
                                        <span
                                            className="me-auto font-medium"
                                            dir="auto"
                                        >
                                            {form.name}
                                        </span>
                                        <FormState form={form} />
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        <Facts
                                            of={[
                                                form.target === 'lead'
                                                    ? t('forms.targets.lead')
                                                    : (form.project?.name ??
                                                      t('forms.targets.task')),
                                                form.owner?.name,
                                            ]}
                                        />
                                    </span>
                                    <span className="text-sm">
                                        {t('forms.received', {
                                            n: form.entries_count,
                                        })}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </ErpPage>
            {adding && (
                <RequestFormDialog
                    form={null}
                    options={options}
                    onClose={() => setAdding(false)}
                />
            )}
        </>
    );
}
