import { usePage } from '@inertiajs/react';
import { setUrlDefaults } from '@/wayfinder';
import type { CompanyPermission, CurrentCompany } from '@/types';

export type UseCompanyReturn = {
    readonly company: CurrentCompany | null;
    readonly can: (permission: CompanyPermission) => boolean;
};

/**
 * The company of the current page and what the user may do in it. Only
 * for showing or hiding UI: the server checks every action again.
 */
export function useCompany(): UseCompanyReturn {
    const { currentCompany } = usePage().props;

    return {
        company: currentCompany,
        can: (permission) =>
            currentCompany?.permissions.includes(permission) ?? false,
    };
}

/**
 * Company routes look like /{company}/members. This fills {company} with
 * the current company's slug, so route helpers such as members.index()
 * work without passing it every time. Call it high in the layout, before
 * any child builds a URL.
 */
export function useCompanyUrlDefaults(): void {
    const { currentCompany } = usePage().props;

    setUrlDefaults({ company: currentCompany?.slug ?? '' });
}
