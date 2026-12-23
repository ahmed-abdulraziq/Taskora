import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import {
    LIMIT_KEYS,
    LogTable,
    StatusBadge,
    useDates,
} from '@/components/platform/bits';
import type {
    LimitKey,
    LogEntry,
    PlatformStatus,
} from '@/components/platform/bits';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import {
    index,
    limits as saveLimits,
    restore,
    suspend,
} from '@/routes/platform/companies';
import type { Usage } from '@/types';

type Props = {
    company: {
        id: number;
        name: string;
        slug: string;
        status: PlatformStatus;
        created_at: string | null;
        verified_domain: string | null;
        timezone: string;
        suspension_reason: string | null;
        purge_at: string | null;
        owners: { id: number; name: string; email: string }[];
    };
    usage: Record<'members' | 'departments' | 'projects' | 'storage_mb', Usage>;
    plan: { name: string } & Record<LimitKey, number>;
    overrides: Partial<Record<LimitKey, number>>;
    log: LogEntry[];
};

// Which use each limit is measured against; the file size has none.
const USED: Partial<Record<LimitKey, keyof Props['usage']>> = {
    max_members: 'members',
    max_projects: 'projects',
    max_departments: 'departments',
    max_storage_mb: 'storage_mb',
};

/**
 * One company, for the platform's admins (T-605): who owns it, what it
 * uses, its own limits (T-604), and suspending it.
 */
export default function PlatformCompany({
    company,
    usage,
    plan,
    overrides,
    log,
}: Props) {
    const { t } = useTranslation();
    const { date } = useDates();

    const limitsForm = useForm<Record<LimitKey, string>>(
        Object.fromEntries(
            LIMIT_KEYS.map((key) => [key, String(overrides[key] ?? '')]),
        ) as Record<LimitKey, string>,
    );
    const suspendForm = useForm({ reason: '' });
    const restoreForm = useForm({});

    const submitLimits = (event: FormEvent) => {
        event.preventDefault();
        limitsForm.transform((data) =>
            Object.fromEntries(
                LIMIT_KEYS.map((key) => [
                    key,
                    data[key] === '' ? null : Number(data[key]),
                ]),
            ),
        );
        limitsForm.put(saveLimits.url(company.id), { preserveScroll: true });
    };

    const submitSuspend = (event: FormEvent) => {
        event.preventDefault();
        suspendForm.post(suspend.url(company.id), {
            preserveScroll: true,
            onSuccess: () => suspendForm.reset(),
        });
    };

    return (
        <>
            <Head title={company.name} />

            <div className="flex flex-wrap items-center gap-3">
                <Button variant="ghost" size="icon" asChild>
                    <Link href={index()} aria-label={t('platform.back')}>
                        <ArrowLeft className="rtl:rotate-180" />
                    </Link>
                </Button>
                <h2 className="text-xl font-semibold" dir="auto">
                    {company.name}
                </h2>
                <StatusBadge status={company.status} />
            </div>

            <dl className="grid gap-x-6 gap-y-2 rounded-xl border p-4 text-sm sm:grid-cols-[auto_1fr]">
                <dt className="text-muted-foreground">
                    {t('platform.address')}
                </dt>
                <dd>
                    <bdi>{company.slug}</bdi>
                </dd>
                <dt className="text-muted-foreground">{t('platform.owner')}</dt>
                <dd className="grid gap-0.5">
                    {company.owners.map((owner) => (
                        <span key={owner.id}>
                            <bdi>{owner.name}</bdi>{' '}
                            <span className="text-muted-foreground">
                                {owner.email}
                            </span>
                        </span>
                    ))}
                </dd>
                <dt className="text-muted-foreground">
                    {t('platform.created')}
                </dt>
                <dd>{date(company.created_at)}</dd>
                <dt className="text-muted-foreground">
                    {t('platform.domain')}
                </dt>
                <dd>
                    <bdi>{company.verified_domain ?? t('platform.none')}</bdi>
                </dd>
                {company.purge_at && (
                    <>
                        <dt className="text-muted-foreground">
                            {t('platform.erasedOn')}
                        </dt>
                        <dd>{date(company.purge_at)}</dd>
                    </>
                )}
            </dl>

            <section className="grid gap-3 rounded-xl border p-4">
                <div>
                    <h3 className="font-medium">{t('platform.limitsTitle')}</h3>
                    <p className="text-sm text-muted-foreground">
                        {t('platform.limitsHint', { plan: plan.name })}
                    </p>
                </div>
                <form onSubmit={submitLimits} className="grid gap-3">
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                        {LIMIT_KEYS.map((key) => {
                            const used = USED[key];

                            return (
                                <div key={key} className="grid gap-1.5">
                                    <Label htmlFor={`limit-${key}`}>
                                        {t(`platform.limits.${key}`)}
                                    </Label>
                                    <Input
                                        id={`limit-${key}`}
                                        type="number"
                                        min={1}
                                        value={limitsForm.data[key]}
                                        onChange={(e) =>
                                            limitsForm.setData(
                                                key,
                                                e.target.value,
                                            )
                                        }
                                        placeholder={String(plan[key])}
                                    />
                                    <span className="text-xs text-muted-foreground">
                                        {used
                                            ? t('platform.usedOf', {
                                                  used: usage[used].used,
                                                  limit: usage[used].limit,
                                              })
                                            : t('platform.planValue', {
                                                  n: plan[key],
                                              })}
                                    </span>
                                    <InputError
                                        message={limitsForm.errors[key]}
                                    />
                                </div>
                            );
                        })}
                    </div>
                    <div>
                        <Button disabled={limitsForm.processing}>
                            {limitsForm.processing && <Spinner />}
                            {t('platform.saveLimits')}
                        </Button>
                    </div>
                </form>
            </section>

            <section className="grid gap-3 rounded-xl border p-4">
                <h3 className="font-medium">{t('platform.suspendTitle')}</h3>
                {company.status === 'suspended' ? (
                    <div className="grid gap-3">
                        <p className="text-sm">
                            {t('platform.suspendedBecause', {
                                reason: company.suspension_reason ?? '',
                            })}
                        </p>
                        <div>
                            <Button
                                variant="outline"
                                disabled={restoreForm.processing}
                                onClick={() =>
                                    restoreForm.delete(
                                        restore.url(company.id),
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                {t('platform.reopenCompany')}
                            </Button>
                        </div>
                    </div>
                ) : (
                    <form onSubmit={submitSuspend} className="grid gap-3">
                        <p className="text-sm text-muted-foreground">
                            {t('platform.suspendCompanyHint')}
                        </p>
                        <div className="grid gap-1.5">
                            <Label htmlFor="suspend-reason">
                                {t('platform.reason')}
                            </Label>
                            <Textarea
                                id="suspend-reason"
                                value={suspendForm.data.reason}
                                onChange={(e) =>
                                    suspendForm.setData(
                                        'reason',
                                        e.target.value,
                                    )
                                }
                                rows={2}
                            />
                            <InputError message={suspendForm.errors.reason} />
                        </div>
                        <div>
                            <Button
                                variant="destructive"
                                disabled={suspendForm.processing}
                            >
                                {t('platform.suspendCompany')}
                            </Button>
                        </div>
                    </form>
                )}
            </section>

            <section className="grid gap-3">
                <h3 className="font-medium">{t('platform.companyLog')}</h3>
                <LogTable entries={log} />
            </section>
        </>
    );
}
