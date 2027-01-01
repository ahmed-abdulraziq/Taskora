import { Head, Link, router, setLayoutProps, useForm } from '@inertiajs/react';
import { FileText, Trash2, UserPlus } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { ErpPage, Facts, Panel, useErpFormat } from '@/components/erp/bits';
import { ACT, confirmDelete, FormDialog, KEEP } from '@/components/erp/dialogs';
import { HIRING_STAGES, HiringStagePill } from '@/components/hiring/bits';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { index, show as showJob } from '@/routes/hiring';
import {
    cv,
    destroy,
    hire,
    move,
    note,
    show,
} from '@/routes/hiring/applications';
import type { JobApplication } from '@/types';

/** One person who applied: their CV, their stage and what was said. */
export default function ShowApplication({
    application,
}: {
    application: JobApplication;
}) {
    const { t } = useTranslation();
    const { date } = useErpFormat();
    const [hiring, setHiring] = useState(false);
    const ids = {
        jobOpening: application.job.id,
        application: application.id,
    };
    const form = useForm({ body: '' });
    const hireForm = useForm({});

    setLayoutProps({
        breadcrumbs: [
            { title: t('hiring.title'), href: index() },
            {
                title: application.job.title,
                href: showJob({ jobOpening: application.job.id }),
            },
            { title: application.name, href: show(ids) },
        ],
    });

    const addNote = (event: FormEvent) => {
        event.preventDefault();
        form.post(note.url(ids), { ...KEEP, onSuccess: () => form.reset() });
    };

    return (
        <>
            <Head title={application.name} />
            <ErpPage
                title={application.name}
                description={
                    <span className="flex flex-wrap items-center gap-2">
                        <HiringStagePill stage={application.stage} />
                        <Facts
                            of={[
                                application.job.title,
                                date(application.created_at),
                                application.stage === 'hired' &&
                                    t(
                                        application.joined
                                            ? 'hiring.joined'
                                            : 'hiring.invited',
                                    ),
                            ]}
                        />
                    </span>
                }
                actions={
                    <>
                        {application.can_hire &&
                            application.stage !== 'hired' && (
                                <Button onClick={() => setHiring(true)}>
                                    <UserPlus />
                                    {t('hiring.hire')}
                                </Button>
                            )}
                        <Button variant="outline" asChild>
                            <a
                                href={cv.url(ids)}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <FileText />
                                {t('hiring.openCv')}
                            </a>
                        </Button>
                        <Button
                            variant="ghost"
                            size="icon"
                            className="text-destructive"
                            aria-label={t('hiring.deleteApplication')}
                            onClick={() =>
                                confirmDelete(
                                    t('hiring.confirmDeleteApplication'),
                                    destroy.url(ids),
                                )
                            }
                        >
                            <Trash2 />
                        </Button>
                    </>
                }
            >
                <div className="grid items-start gap-5 lg:grid-cols-3">
                    <div className="grid gap-5 lg:col-span-2">
                        {(application.message ||
                            application.answers.length > 0) && (
                            <Panel title={t('hiring.wrote')}>
                                <div className="grid gap-4 text-sm">
                                    {application.message && (
                                        <p
                                            className="whitespace-pre-line"
                                            dir="auto"
                                        >
                                            {application.message}
                                        </p>
                                    )}
                                    {application.answers.map((answer, i) => (
                                        <div key={i}>
                                            <p
                                                className="text-xs text-muted-foreground"
                                                dir="auto"
                                            >
                                                {answer.label}
                                            </p>
                                            <p
                                                className="whitespace-pre-line"
                                                dir="auto"
                                            >
                                                {answer.answer}
                                            </p>
                                        </div>
                                    ))}
                                </div>
                            </Panel>
                        )}
                        <Panel title={t('hiring.history')}>
                            <form onSubmit={addNote} className="grid gap-2">
                                <Label htmlFor="ja-note" className="sr-only">
                                    {t('hiring.note')}
                                </Label>
                                <Textarea
                                    id="ja-note"
                                    required
                                    rows={2}
                                    maxLength={5000}
                                    placeholder={t('hiring.note')}
                                    value={form.data.body}
                                    onChange={(e) =>
                                        form.setData('body', e.target.value)
                                    }
                                />
                                <InputError message={form.errors.body} />
                                <div>
                                    <Button
                                        size="sm"
                                        type="submit"
                                        disabled={form.processing}
                                    >
                                        {t('hiring.addNote')}
                                    </Button>
                                </div>
                            </form>
                            <ul className="mt-4 grid gap-4 text-sm">
                                {application.notes.map((line) => (
                                    <li key={line.id} className="grid gap-1">
                                        <p className="text-xs text-muted-foreground">
                                            <Facts
                                                of={[
                                                    line.user?.name,
                                                    date(line.created_at),
                                                ]}
                                            />
                                        </p>
                                        {line.stage && (
                                            <p className="flex items-center gap-2">
                                                {t('hiring.movedTo')}
                                                <HiringStagePill
                                                    stage={line.stage}
                                                />
                                            </p>
                                        )}
                                        {line.body && (
                                            <p
                                                className="whitespace-pre-line"
                                                dir="auto"
                                            >
                                                {line.body}
                                            </p>
                                        )}
                                    </li>
                                ))}
                                <li className="text-xs text-muted-foreground">
                                    <Facts
                                        of={[
                                            t('hiring.appliedOn'),
                                            date(application.created_at),
                                        ]}
                                    />
                                </li>
                            </ul>
                        </Panel>
                    </div>
                    <div className="grid gap-5">
                        <Panel>
                            <div className="grid gap-4 text-sm">
                                <div className="grid gap-1.5">
                                    <Label htmlFor="ja-stage">
                                        {t('hiring.stage')}
                                    </Label>
                                    <NativeSelect
                                        id="ja-stage"
                                        value={application.stage}
                                        disabled={application.joined}
                                        onChange={(e) =>
                                            router.post(
                                                move.url(ids),
                                                { stage: e.target.value },
                                                ACT,
                                            )
                                        }
                                    >
                                        {HIRING_STAGES.filter(
                                            (stage) =>
                                                stage !== 'hired' ||
                                                application.stage === 'hired',
                                        ).map((stage) => (
                                            <option key={stage} value={stage}>
                                                {t(`hiring.stages.${stage}`)}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </div>
                                <div>
                                    <p className="text-xs text-muted-foreground">
                                        {t('hiring.email')}
                                    </p>
                                    <a
                                        href={`mailto:${application.email}`}
                                        className="break-all hover:underline"
                                    >
                                        <bdi>{application.email}</bdi>
                                    </a>
                                </div>
                                <div>
                                    <p className="text-xs text-muted-foreground">
                                        {t('hiring.phone')}
                                    </p>
                                    <a
                                        href={`tel:${application.phone.replace(/[^\d+]/g, '')}`}
                                        className="hover:underline"
                                    >
                                        <bdi dir="ltr">{application.phone}</bdi>
                                    </a>
                                </div>
                                {application.link && (
                                    <div>
                                        <p className="text-xs text-muted-foreground">
                                            {t('hiring.link')}
                                        </p>
                                        <a
                                            href={application.link}
                                            target="_blank"
                                            rel="noreferrer nofollow"
                                            className="break-all text-primary hover:underline"
                                            dir="ltr"
                                        >
                                            {application.link}
                                        </a>
                                    </div>
                                )}
                            </div>
                        </Panel>
                        {application.others.length > 0 && (
                            <Panel title={t('hiring.others')}>
                                <ul className="grid gap-2 text-sm">
                                    {application.others.map((other) => (
                                        <li
                                            key={other.id}
                                            className="flex items-center gap-2"
                                        >
                                            <Link
                                                href={show({
                                                    jobOpening: other.job.id,
                                                    application: other.id,
                                                })}
                                                className="me-auto hover:underline"
                                                dir="auto"
                                            >
                                                {other.job.title}
                                            </Link>
                                            <HiringStagePill
                                                stage={other.stage}
                                            />
                                        </li>
                                    ))}
                                </ul>
                            </Panel>
                        )}
                    </div>
                </div>
            </ErpPage>
            <FormDialog
                open={hiring}
                onClose={() => setHiring(false)}
                title={t('hiring.hireTitle', { name: application.name })}
                description={t('hiring.hireText', {
                    email: application.email,
                    job: application.job.title,
                })}
                submitLabel={t('hiring.hire')}
                processing={hireForm.processing}
                error={
                    Object.values(hireForm.errors as Record<string, string>)[0]
                }
                onSubmit={() =>
                    hireForm.post(hire.url(ids), {
                        ...KEEP,
                        onSuccess: () => setHiring(false),
                    })
                }
            >
                {null}
            </FormDialog>
        </>
    );
}
