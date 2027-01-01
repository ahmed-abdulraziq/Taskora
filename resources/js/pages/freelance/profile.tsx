import { Head, Link, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Field, Panel, Pill } from '@/components/erp/bits';
import { KEEP } from '@/components/erp/dialogs';
import { SkillsInput, SpecialtyOptions } from '@/components/market/bits';
import { MarketFrame } from '@/components/market/frame';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { show } from '@/routes/freelance/people';
import { update, verify } from '@/routes/freelance/profile';
import type { FreelancerProfile, Specialty } from '@/types';

const MAX_WORKS = 12;
const VERIFY_KINDS = ['freelance', 'register'] as const;

/** A freelancer writes their own page. */
export default function EditFreelanceProfile({
    profile,
}: {
    profile: FreelancerProfile | null;
}) {
    const { t } = useTranslation();
    const form = useForm({
        headline: profile?.headline ?? '',
        specialty: profile?.specialty ?? ('development' as Specialty),
        skills: profile?.skills ?? [],
        bio: profile?.bio ?? '',
        city: profile?.city ?? '',
        works: (profile?.works ?? []).map((work) => ({
            title: work.title,
            text: work.text ?? '',
            url: work.url ?? '',
        })),
        published: profile?.published ?? true,
        available: profile?.available ?? true,
    });
    const { data, setData } = form;
    const errors = form.errors as Partial<Record<string, string>>;

    const setWork = (at: number, key: 'title' | 'text' | 'url', to: string) =>
        setData(
            'works',
            data.works.map((work, i) =>
                i === at ? { ...work, [key]: to } : work,
            ),
        );

    return (
        <>
            <Head title={t('market.yourPage')} />
            <MarketFrame>
                <div className="flex flex-wrap items-start gap-3">
                    <div className="me-auto grid gap-1">
                        <h1 className="text-2xl font-semibold">
                            {t('market.yourPage')}
                        </h1>
                        <p className="text-muted-foreground">
                            {t('market.yourPageText')}
                        </p>
                    </div>
                    {profile && (
                        <Button variant="outline" asChild>
                            <Link href={show({ slug: profile.slug })}>
                                {t('market.viewPage')}
                            </Link>
                        </Button>
                    )}
                </div>
                <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_20rem]">
                    <form
                        className="grid min-w-0 gap-5"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.put(update.url(), KEEP);
                        }}
                    >
                        <Panel>
                            <div className="grid gap-4">
                                <Field
                                    id="fp-headline"
                                    label={t('market.headline')}
                                    hint={t('market.headlineHint')}
                                    error={errors.headline}
                                >
                                    <Input
                                        id="fp-headline"
                                        required
                                        maxLength={120}
                                        value={data.headline}
                                        onChange={(e) =>
                                            setData('headline', e.target.value)
                                        }
                                    />
                                </Field>
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <Field
                                        id="fp-specialty"
                                        label={t('market.specialty')}
                                        error={errors.specialty}
                                    >
                                        <NativeSelect
                                            id="fp-specialty"
                                            value={data.specialty}
                                            onChange={(e) =>
                                                setData(
                                                    'specialty',
                                                    e.target.value as Specialty,
                                                )
                                            }
                                        >
                                            <SpecialtyOptions />
                                        </NativeSelect>
                                    </Field>
                                    <Field
                                        id="fp-city"
                                        label={t('market.city')}
                                        error={errors.city}
                                    >
                                        <Input
                                            id="fp-city"
                                            maxLength={100}
                                            value={data.city}
                                            onChange={(e) =>
                                                setData('city', e.target.value)
                                            }
                                        />
                                    </Field>
                                </div>
                                <Field
                                    id="fp-skills"
                                    label={t('market.skills')}
                                    error={errors.skills}
                                >
                                    <SkillsInput
                                        id="fp-skills"
                                        value={data.skills}
                                        onChange={(skills) =>
                                            setData('skills', skills)
                                        }
                                    />
                                </Field>
                                <Field
                                    id="fp-bio"
                                    label={t('market.about')}
                                    hint={t('market.bioHint')}
                                    error={errors.bio}
                                >
                                    <Textarea
                                        id="fp-bio"
                                        required
                                        rows={7}
                                        maxLength={5000}
                                        value={data.bio}
                                        onChange={(e) =>
                                            setData('bio', e.target.value)
                                        }
                                    />
                                </Field>
                            </div>
                        </Panel>
                        <Panel
                            title={t('market.works')}
                            action={
                                data.works.length < MAX_WORKS && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            setData('works', [
                                                ...data.works,
                                                {
                                                    title: '',
                                                    text: '',
                                                    url: '',
                                                },
                                            ])
                                        }
                                    >
                                        <Plus />
                                        {t('market.addWork')}
                                    </Button>
                                )
                            }
                        >
                            {data.works.length === 0 && (
                                <p className="text-sm text-muted-foreground">
                                    {t('market.noWorks')}
                                </p>
                            )}
                            <ul className="grid gap-5">
                                {data.works.map((work, i) => (
                                    <li
                                        key={i}
                                        className="grid gap-3 border-b pb-5 last:border-0 last:pb-0"
                                    >
                                        <div className="flex items-end gap-2">
                                            <Field
                                                id={`work-title-${i}`}
                                                label={t('market.workTitle')}
                                                error={
                                                    errors[`works.${i}.title`]
                                                }
                                                className="flex-1"
                                            >
                                                <Input
                                                    id={`work-title-${i}`}
                                                    required
                                                    maxLength={120}
                                                    value={work.title}
                                                    onChange={(e) =>
                                                        setWork(
                                                            i,
                                                            'title',
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                            </Field>
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="ghost"
                                                aria-label={t(
                                                    'market.removeWork',
                                                )}
                                                onClick={() =>
                                                    setData(
                                                        'works',
                                                        data.works.filter(
                                                            (_, at) => at !== i,
                                                        ),
                                                    )
                                                }
                                            >
                                                <Trash2 />
                                            </Button>
                                        </div>
                                        <Field
                                            id={`work-url-${i}`}
                                            label={t('market.workUrl')}
                                            error={errors[`works.${i}.url`]}
                                        >
                                            <Input
                                                id={`work-url-${i}`}
                                                type="url"
                                                dir="ltr"
                                                maxLength={255}
                                                value={work.url}
                                                onChange={(e) =>
                                                    setWork(
                                                        i,
                                                        'url',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                        <Field
                                            id={`work-text-${i}`}
                                            label={t('market.workText')}
                                            error={errors[`works.${i}.text`]}
                                        >
                                            <Textarea
                                                id={`work-text-${i}`}
                                                rows={2}
                                                maxLength={1000}
                                                value={work.text}
                                                onChange={(e) =>
                                                    setWork(
                                                        i,
                                                        'text',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                    </li>
                                ))}
                            </ul>
                        </Panel>
                        <Panel>
                            <div className="grid gap-3 text-sm">
                                <label className="flex items-center gap-2">
                                    <Checkbox
                                        checked={data.published}
                                        onCheckedChange={(v) =>
                                            setData('published', v === true)
                                        }
                                    />
                                    {t('market.publish')}
                                </label>
                                <label className="flex items-center gap-2">
                                    <Checkbox
                                        checked={data.available}
                                        onCheckedChange={(v) =>
                                            setData('available', v === true)
                                        }
                                    />
                                    {t('market.availableNow')}
                                </label>
                                <div className="mt-2">
                                    <Button
                                        type="submit"
                                        disabled={form.processing}
                                    >
                                        {t('common.save')}
                                    </Button>
                                </div>
                            </div>
                        </Panel>
                    </form>
                    {profile && <Verification status={profile.verify_status} />}
                </div>
            </MarketFrame>
        </>
    );
}

function Verification({
    status,
}: {
    status: FreelancerProfile['verify_status'];
}) {
    const { t } = useTranslation();
    const form = useForm({ kind: 'freelance', number: '' });

    return (
        <Panel
            title={t('market.verification')}
            action={
                status && (
                    <Pill
                        tone={
                            status === 'approved'
                                ? 'good'
                                : status === 'pending'
                                  ? 'warn'
                                  : 'bad'
                        }
                    >
                        {t(`market.verifyStatus.${status}`)}
                    </Pill>
                )
            }
        >
            <div className="grid gap-3 text-sm">
                <p className="text-muted-foreground">
                    {t('market.verificationText')}
                </p>
                {(status === null || status === 'rejected') && (
                    <form
                        className="grid gap-3"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(verify.url(), {
                                ...KEEP,
                                onSuccess: () => form.reset('number'),
                            });
                        }}
                    >
                        <Field
                            id="verify-kind"
                            label={t('market.verifyKind')}
                            error={form.errors.kind}
                        >
                            <NativeSelect
                                id="verify-kind"
                                value={form.data.kind}
                                onChange={(e) =>
                                    form.setData('kind', e.target.value)
                                }
                            >
                                {VERIFY_KINDS.map((kind) => (
                                    <option key={kind} value={kind}>
                                        {t(`market.verifyKinds.${kind}`)}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Field
                            id="verify-number"
                            label={t('market.verifyNumber')}
                            error={form.errors.number}
                        >
                            <Input
                                id="verify-number"
                                required
                                dir="ltr"
                                maxLength={60}
                                value={form.data.number}
                                onChange={(e) =>
                                    form.setData('number', e.target.value)
                                }
                            />
                        </Field>
                        <div>
                            <Button
                                size="sm"
                                variant="outline"
                                type="submit"
                                disabled={form.processing}
                            >
                                {t('market.verifySend')}
                            </Button>
                        </div>
                    </form>
                )}
            </div>
        </Panel>
    );
}
