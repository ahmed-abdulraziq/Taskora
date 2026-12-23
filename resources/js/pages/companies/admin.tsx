import { Head, Link } from '@inertiajs/react';
import {
    BadgeCheck,
    ChevronRight,
    KeyRound,
    MailQuestion,
    Network,
    ScrollText,
    ShieldCheck,
    UserCog,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { index as audit } from '@/routes/audit';
import { admin } from '@/routes/company';
import { edit as security } from '@/routes/company/security';
import { index as departments } from '@/routes/departments';
import { index as members } from '@/routes/members';
import { index as roles } from '@/routes/roles';
import type { CompanyRole, Usage } from '@/types';

type Props = {
    people: {
        active: number;
        deactivated: number;
        byRole: { role: CompanyRole; n: number }[];
        invitations: number;
        requests: number;
    };
    departments: number;
    security: {
        domain: string | null;
        verified_domain: string | null;
        join_policy: 'off' | 'auto' | 'request';
        sso_provider: string | null;
        two_factor_required: boolean;
    };
    roles: { id: number; name: string }[];
    usage: Record<'members' | 'departments' | 'projects' | 'storage_mb', Usage>;
    recent: {
        id: number;
        at: string | null;
        user: string | null;
        action: string;
        details: string;
    }[];
};

const USAGE_LABELS = {
    members: 'company.usageMembers',
    departments: 'company.usageDepartments',
    projects: 'company.usageProjects',
    storage_mb: 'company.usageStorage',
} as const;

const PROVIDER_NAMES: Record<string, string> = {
    google: 'Google',
    microsoft: 'Microsoft',
};

/**
 * The company admin panel (T-509), for Owners and Admins: everything
 * that needs looking after, each card leading to the page that changes it.
 */
export default function AdminPanel({
    people,
    departments: departmentCount,
    security: rules,
    roles: customRoles,
    usage,
    recent,
}: Props) {
    const { t, i18n } = useTranslation();
    const waiting = people.invitations + people.requests;

    return (
        <>
            <Head title={t('adminPanel.title')} />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <Heading
                    title={t('adminPanel.title')}
                    description={t('adminPanel.description')}
                />

                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    <Card
                        icon={<UserCog />}
                        title={t('adminPanel.people')}
                        href={members()}
                        action={t('adminPanel.manageMembers')}
                    >
                        <p className="text-3xl font-semibold tabular-nums">
                            {people.active}
                        </p>
                        <div className="flex flex-wrap gap-1.5">
                            {people.byRole
                                .filter((row) => row.n > 0)
                                .map((row) => (
                                    <Badge key={row.role} variant="outline">
                                        {t('adminPanel.roleCount', {
                                            role: t(`roles.${row.role}`),
                                            n: row.n,
                                        })}
                                    </Badge>
                                ))}
                        </div>
                        {people.deactivated > 0 && (
                            <p className="text-xs text-muted-foreground">
                                {t('adminPanel.deactivated', {
                                    n: people.deactivated,
                                })}
                            </p>
                        )}
                    </Card>

                    <Card
                        icon={<MailQuestion />}
                        title={t('adminPanel.waiting')}
                        href={members()}
                        action={t('adminPanel.review')}
                        highlight={people.requests > 0}
                    >
                        <p className="text-3xl font-semibold tabular-nums">
                            {waiting}
                        </p>
                        <p className="text-sm text-muted-foreground">
                            {t('adminPanel.invitations', {
                                n: people.invitations,
                            })}
                        </p>
                        <p className="text-sm text-muted-foreground">
                            {t('adminPanel.requests', { n: people.requests })}
                        </p>
                    </Card>

                    <Card
                        icon={<Network />}
                        title={t('adminPanel.departments')}
                        href={departments()}
                        action={t('adminPanel.manageDepartments')}
                    >
                        <p className="text-3xl font-semibold tabular-nums">
                            {departmentCount}
                        </p>
                    </Card>

                    <Card
                        icon={<ShieldCheck />}
                        title={t('adminPanel.security')}
                        href={security()}
                        action={t('adminPanel.manageSecurity')}
                    >
                        <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1.5 text-sm">
                            <dt className="text-muted-foreground">
                                {t('adminPanel.domain')}
                            </dt>
                            <dd className="flex items-center gap-1.5">
                                {rules.verified_domain ? (
                                    <>
                                        <BadgeCheck className="size-4 text-emerald-600" />
                                        <bdi>{rules.verified_domain}</bdi>
                                    </>
                                ) : (
                                    t('adminPanel.notVerified')
                                )}
                            </dd>
                            <dt className="text-muted-foreground">
                                {t('adminPanel.joining')}
                            </dt>
                            <dd>
                                {t(`companySecurity.join.${rules.join_policy}`)}
                            </dd>
                            <dt className="text-muted-foreground">
                                {t('adminPanel.signIn')}
                            </dt>
                            <dd>
                                {rules.sso_provider
                                    ? t('companySecurity.sso.provider', {
                                          provider:
                                              PROVIDER_NAMES[
                                                  rules.sso_provider
                                              ] ?? rules.sso_provider,
                                      })
                                    : t('companySecurity.sso.none')}
                            </dd>
                            <dt className="text-muted-foreground">
                                {t('adminPanel.twoFactor')}
                            </dt>
                            <dd>
                                {rules.two_factor_required
                                    ? t('adminPanel.required')
                                    : t('adminPanel.optional')}
                            </dd>
                        </dl>
                    </Card>

                    <Card
                        icon={<KeyRound />}
                        title={t('adminPanel.roles')}
                        href={roles()}
                        action={t('adminPanel.manageRoles')}
                    >
                        {customRoles.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('adminPanel.noRoles')}
                            </p>
                        ) : (
                            <div className="flex flex-wrap gap-1.5">
                                {customRoles.map((role) => (
                                    <Badge key={role.id} variant="secondary">
                                        {role.name}
                                    </Badge>
                                ))}
                            </div>
                        )}
                    </Card>

                    <Card icon={<ScrollText />} title={t('adminPanel.usage')}>
                        {(
                            Object.keys(
                                USAGE_LABELS,
                            ) as (keyof typeof USAGE_LABELS)[]
                        ).map((key) => {
                            const { used, limit } = usage[key];
                            const percent =
                                limit > 0
                                    ? Math.min(
                                          100,
                                          Math.round((used / limit) * 100),
                                      )
                                    : 0;

                            return (
                                <div key={key} className="grid gap-1">
                                    <div className="flex justify-between text-sm">
                                        <span>{t(USAGE_LABELS[key])}</span>
                                        <span className="text-muted-foreground">
                                            {t('company.usageOf', {
                                                used,
                                                limit,
                                            })}
                                        </span>
                                    </div>
                                    <div
                                        className="h-2 overflow-hidden rounded-full bg-muted"
                                        role="progressbar"
                                        aria-valuenow={used}
                                        aria-valuemin={0}
                                        aria-valuemax={limit}
                                        aria-label={t(USAGE_LABELS[key])}
                                    >
                                        <div
                                            className={
                                                percent >= 90
                                                    ? 'h-full bg-destructive'
                                                    : 'h-full bg-primary'
                                            }
                                            style={{ width: `${percent}%` }}
                                        />
                                    </div>
                                </div>
                            );
                        })}
                    </Card>
                </div>

                <section className="grid gap-3">
                    <div className="flex items-center justify-between">
                        <h2 className="text-sm font-medium">
                            {t('adminPanel.recent')}
                        </h2>
                        <Link
                            href={audit()}
                            className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                        >
                            {t('adminPanel.allActivity')}
                            <ChevronRight className="size-4 rtl:rotate-180" />
                        </Link>
                    </div>
                    {recent.length === 0 ? (
                        <p className="rounded-2xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                            {t('adminPanel.noActivity')}
                        </p>
                    ) : (
                        <ul className="divide-y rounded-2xl border text-sm">
                            {recent.map((entry) => (
                                <li
                                    key={entry.id}
                                    className="flex flex-wrap items-baseline gap-x-3 gap-y-1 px-4 py-3"
                                >
                                    <span className="font-medium">
                                        {entry.user ?? t('adminPanel.system')}
                                    </span>
                                    <span>{entry.action}</span>
                                    {entry.details && (
                                        <span className="text-muted-foreground">
                                            {entry.details}
                                        </span>
                                    )}
                                    {entry.at && (
                                        <span className="ms-auto text-xs text-muted-foreground">
                                            {new Date(entry.at).toLocaleString(
                                                i18n.language === 'ar'
                                                    ? 'ar-EG'
                                                    : 'en-GB',
                                                {
                                                    dateStyle: 'medium',
                                                    timeStyle: 'short',
                                                },
                                            )}
                                        </span>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}

function Card({
    icon,
    title,
    href,
    action,
    highlight = false,
    children,
}: {
    icon: ReactNode;
    title: string;
    href?: ReturnType<typeof members>;
    action?: string;
    highlight?: boolean;
    children: ReactNode;
}) {
    return (
        <article
            className={
                highlight
                    ? 'flex flex-col gap-3 rounded-2xl border border-primary/50 p-4'
                    : 'flex flex-col gap-3 rounded-2xl border p-4'
            }
        >
            <header className="flex items-center gap-2 text-sm font-medium [&_svg]:size-4 [&_svg]:text-muted-foreground">
                {icon}
                {title}
            </header>
            <div className="grid flex-1 content-start gap-2">{children}</div>
            {href && action && (
                <Link
                    href={href}
                    className="inline-flex items-center gap-1 self-start text-sm text-primary hover:underline"
                >
                    {action}
                    <ChevronRight className="size-4 rtl:rotate-180" />
                </Link>
            )}
        </article>
    );
}

AdminPanel.layout = {
    breadcrumbs: [{ title: 'adminPanel.title', href: admin() }],
};
