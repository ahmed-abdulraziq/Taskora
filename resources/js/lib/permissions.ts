/**
 * The i18n key of a company permission's label: `projects.view-all`
 * becomes `permissions.projects_view_all`.
 */
export function permissionKey(permission: string): string {
    return `permissions.${permission.replace(/[.-]/g, '_')}`;
}
