import type { TFunction } from 'i18next';
import { formatMinutes } from '@/lib/duration';
import type { ActivityItem } from '@/types';

type Value = string | number | null | undefined;

function str(value: unknown): string {
    return typeof value === 'string' || typeof value === 'number'
        ? String(value)
        : '';
}

function list(value: unknown, locale: string): string {
    return Array.isArray(value)
        ? new Intl.ListFormat(locale, { type: 'conjunction' }).format(
              value.map(str),
          )
        : '';
}

/**
 * A task or project field's value as a person reads it: translated
 * names for types, priorities and statuses, h:mm for estimates.
 */
function fieldValue(
    t: TFunction,
    field: string,
    value: Value,
    formatDate: (iso: string) => string,
): string {
    if (value === null || value === undefined || value === '') {
        return '';
    }

    switch (field) {
        case 'type':
            return t(`tasks.types.${value}`);
        case 'priority':
            return t(`tasks.priorities.${value}`);
        case 'status':
            return t(`projects.statuses.${value}`);
        case 'estimate_minutes':
            return formatMinutes(Number(value));
        case 'custom':
            return String(value) === 'true'
                ? t('projects.taskFields.yes')
                : /^\d{4}-\d\d-\d\d$/.test(String(value))
                  ? formatDate(String(value))
                  : String(value);
        case 'starts_on':
        case 'due_on':
            return formatDate(String(value));
        default:
            return String(value);
    }
}

/**
 * What an activity entry says, without the name of who did it: the
 * interface puts the name first (T-402).
 */
export function activitySentence(
    t: TFunction,
    item: ActivityItem,
    formatDate: (iso: string) => string,
    locale: string,
): string {
    const p = item.properties;
    const field = str(p.field);
    const value = (v: unknown) => fieldValue(t, field, v as Value, formatDate);

    switch (item.event) {
        case 'task.created':
            return t('collaboration.activity.taskCreated');
        case 'task.deleted':
            return t('collaboration.activity.taskDeleted', {
                ref: item.task?.ref ?? '',
                title: str(p.title),
            });
        case 'task.status':
            return t('collaboration.activity.status', {
                from: str(p.from),
                to: str(p.to),
            });
        case 'task.field':
        case 'project.field': {
            if (field === 'title') {
                return t('collaboration.activity.renamed', { to: str(p.to) });
            }

            if (field === 'name') {
                return t('collaboration.activity.projectRenamed', {
                    to: str(p.to),
                });
            }

            if (field === 'description') {
                return t('collaboration.activity.description');
            }

            if (field === 'archived') {
                return p.to
                    ? t('collaboration.activity.projectArchived')
                    : t('collaboration.activity.projectRestored');
            }

            const label =
                field === 'custom'
                    ? str(p.name)
                    : t(`collaboration.activity.fields.${field}`);
            const from = value(p.from);
            const to = value(p.to);

            if (to === '') {
                return t('collaboration.activity.fieldCleared', {
                    field: label,
                });
            }

            return from === ''
                ? t('collaboration.activity.fieldSet', { field: label, to })
                : t('collaboration.activity.fieldChanged', {
                      field: label,
                      from,
                      to,
                  });
        }
        case 'task.assigned':
            return t('collaboration.activity.assigned', {
                people: list(p.users, locale),
            });
        case 'task.unassigned':
            return t('collaboration.activity.unassigned', {
                people: list(p.users, locale),
            });
        case 'task.labels':
            return [
                list(p.added, locale) &&
                    t('collaboration.activity.labelsAdded', {
                        labels: list(p.added, locale),
                    }),
                list(p.removed, locale) &&
                    t('collaboration.activity.labelsRemoved', {
                        labels: list(p.removed, locale),
                    }),
            ]
                .filter(Boolean)
                .join(' · ');
        case 'task.blocker':
            return p.added
                ? t('collaboration.activity.blockerAdded', {
                      ref: str(p.blocker),
                  })
                : t('collaboration.activity.blockerRemoved', {
                      ref: str(p.blocker),
                  });
        case 'comment.created':
            return t('collaboration.activity.commented');
        case 'github.linked':
            return t(
                p.kind === 'commit'
                    ? 'collaboration.activity.githubCommit'
                    : 'collaboration.activity.githubPullRequest',
                { ref: `${str(p.repository)} ${str(p.ref)}` },
            );
        case 'github.merged':
            return t('collaboration.activity.githubMerged', {
                ref: `${str(p.repository)} ${str(p.ref)}`,
            });
        case 'project.member_added':
            return t('collaboration.activity.memberAdded', {
                member: str(p.name),
                role: t(`projects.roles.${str(p.role)}`),
            });
        case 'project.member_removed':
            return t('collaboration.activity.memberRemoved', {
                member: str(p.name),
            });
        case 'project.member_role':
            return t('collaboration.activity.memberRole', {
                member: str(p.name),
                role: t(`projects.roles.${str(p.role)}`),
            });
        case 'project.milestone':
            switch (p.action) {
                case 'created':
                    return t('collaboration.activity.milestoneCreated', {
                        name: str(p.name),
                        date: formatDate(str(p.due_on)),
                    });
                case 'moved':
                    return t('collaboration.activity.milestoneMoved', {
                        name: str(p.name),
                        date: formatDate(str(p.due_on)),
                    });
                case 'deleted':
                    return t('collaboration.activity.milestoneDeleted', {
                        name: str(p.name),
                    });
                default:
                    return t('collaboration.activity.milestoneUpdated', {
                        name: str(p.name),
                    });
            }
        case 'project.sprint':
            switch (p.action) {
                case 'created':
                    return t('collaboration.activity.sprintCreated', {
                        name: str(p.name),
                    });
                case 'started':
                    return t('collaboration.activity.sprintStarted', {
                        name: str(p.name),
                    });
                case 'completed':
                    if (!p.moved) {
                        return t('collaboration.activity.sprintCompleted', {
                            name: str(p.name),
                        });
                    }

                    return p.to
                        ? t('collaboration.activity.sprintCompletedMoved', {
                              name: str(p.name),
                              count: Number(p.moved),
                              to: str(p.to),
                          })
                        : t('collaboration.activity.sprintCompletedBacklog', {
                              name: str(p.name),
                              count: Number(p.moved),
                          });
                case 'deleted':
                    return t('collaboration.activity.sprintDeleted', {
                        name: str(p.name),
                    });
                default:
                    return t('collaboration.activity.sprintUpdated', {
                        name: str(p.name),
                    });
            }
        default:
            return '';
    }
}

// The name shown for a change a service made, such as GitHub moving a
// task when its pull request is merged (T-505).
const SERVICES: Record<string, string> = { github: 'GitHub' };

/** Who made the change: a person, a service, or someone no longer here. */
export function activityActor(t: TFunction, item: ActivityItem): string {
    if (item.user) {
        return item.user.name;
    }

    const via = item.properties.via;

    return typeof via === 'string' && SERVICES[via]
        ? SERVICES[via]
        : t('collaboration.activity.someone');
}
