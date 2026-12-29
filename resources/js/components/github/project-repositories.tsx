import { Link, router, useForm } from '@inertiajs/react';
import { Github, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useLocale } from '@/hooks/use-locale';
import { formatMessageTime } from '@/lib/chat';
import { index as integrations } from '@/routes/integrations';
import { destroy, store } from '@/routes/projects/repositories';
import type { ProjectRepository } from '@/types';

const EXAMPLE = 'acme/website';

/**
 * Project settings → GitHub: the repositories whose activity goes to the
 * project's GitHub tab and to its members. Owners and Admins link them.
 */
export function ProjectRepositories({
    projectKey,
    repositories,
    connected,
    canLink,
}: {
    projectKey: string;
    repositories: ProjectRepository[];
    connected: boolean;
    canLink: boolean;
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const form = useForm({ repository: '' });

    const link = (event: FormEvent) => {
        event.preventDefault();
        form.post(store.url({ project: projectKey }), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    const unlink = (repository: ProjectRepository) => {
        if (
            window.confirm(
                t('github.repositories.unlinkConfirm', {
                    repository: repository.repository,
                }),
            )
        ) {
            router.delete(
                destroy.url({
                    project: projectKey,
                    repository: repository.id,
                }),
                { preserveScroll: true },
            );
        }
    };

    return (
        <div className="grid gap-3">
            {!connected && (
                <p className="rounded-xl bg-amber-500/10 px-4 py-3 text-sm text-amber-800 dark:text-amber-300">
                    {t('github.repositories.notConnected')}{' '}
                    {canLink && (
                        <Link href={integrations()} className="underline">
                            {t('github.repositories.openIntegrations')}
                        </Link>
                    )}
                </p>
            )}

            {repositories.length > 0 && (
                <ul className="divide-y rounded-xl border">
                    {repositories.map((repository) => (
                        <li
                            key={repository.id}
                            className="flex items-center gap-3 px-3 py-2"
                        >
                            <Github className="size-4 shrink-0" />
                            <div className="min-w-0 flex-1">
                                <p className="truncate text-start font-mono text-sm">
                                    <bdi dir="ltr">{repository.repository}</bdi>
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {repository.last_delivery_at
                                        ? t('github.repositories.last', {
                                              when: formatMessageTime(
                                                  repository.last_delivery_at,
                                                  locale,
                                              ),
                                          })
                                        : t('github.repositories.nothingYet')}
                                </p>
                            </div>
                            <Button
                                variant="ghost"
                                size="icon"
                                className="text-destructive"
                                onClick={() => unlink(repository)}
                            >
                                <Trash2 className="size-4" />
                                <span className="sr-only">
                                    {t('common.remove')}
                                </span>
                            </Button>
                        </li>
                    ))}
                </ul>
            )}

            {canLink ? (
                <form
                    onSubmit={link}
                    className="flex flex-wrap items-end gap-3"
                >
                    <div className="grid gap-2 sm:w-72">
                        <Label htmlFor="github-repository">
                            {t('github.repositories.add')}
                        </Label>
                        <Input
                            id="github-repository"
                            dir="ltr"
                            required
                            maxLength={500}
                            placeholder={EXAMPLE}
                            value={form.data.repository}
                            onChange={(e) =>
                                form.setData('repository', e.target.value)
                            }
                        />
                    </div>
                    <Button type="submit" disabled={form.processing}>
                        {form.processing && <Spinner />}
                        {t('github.repositories.link')}
                    </Button>
                    <InputError
                        className="w-full"
                        message={form.errors.repository}
                    />
                </form>
            ) : (
                <p className="text-sm text-muted-foreground">
                    {t('github.repositories.askAdmin')}
                </p>
            )}
        </div>
    );
}
