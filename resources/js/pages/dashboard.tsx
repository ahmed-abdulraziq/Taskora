import { Head, usePage } from '@inertiajs/react';
import { Building2, FolderKanban, Timer } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { dashboard } from '@/routes';

export default function Dashboard() {
    const { t } = useTranslation();
    const { auth } = usePage().props;

    const steps = [
        { icon: Building2, label: t('dashboard.stepCompanies') },
        { icon: FolderKanban, label: t('dashboard.stepProjects') },
        { icon: Timer, label: t('dashboard.stepTime') },
    ];

    return (
        <>
            <Head title={t('dashboard.title')} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="space-y-1">
                    <h1 className="text-2xl font-semibold">
                        {t('dashboard.greeting', { name: auth.user.name })}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {t('dashboard.intro')}
                    </p>
                </div>

                <section className="space-y-3">
                    <h2 className="text-sm font-medium text-muted-foreground">
                        {t('dashboard.nextSteps')}
                    </h2>
                    <div className="grid gap-4 md:grid-cols-3">
                        {steps.map(({ icon: Icon, label }) => (
                            <div
                                key={label}
                                className="flex items-center gap-3 rounded-2xl border bg-card p-4"
                            >
                                <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-accent text-accent-foreground">
                                    <Icon className="size-5" />
                                </span>
                                <span className="text-sm font-medium">
                                    {label}
                                </span>
                            </div>
                        ))}
                    </div>
                </section>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'nav.dashboard',
            href: dashboard(),
        },
    ],
};
