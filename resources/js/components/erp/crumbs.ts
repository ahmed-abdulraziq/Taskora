import { index as erpHome } from '@/routes/erp';
import { index as quotes } from '@/routes/erp/quotes';
import { index as statements } from '@/routes/erp/statements';
import type { BreadcrumbItem, ErpDocumentType } from '@/types';

/** The way to a document: the ERP, its list, then the page itself. */
export function documentCrumbs(
    type: ErpDocumentType,
    page?: BreadcrumbItem,
): BreadcrumbItem[] {
    return [
        { title: 'nav.sectionErp', href: erpHome() },
        type === 'quote'
            ? { title: 'nav.erpQuotes', href: quotes() }
            : { title: 'nav.erpStatements', href: statements() },
        ...(page ? [page] : []),
    ];
}
