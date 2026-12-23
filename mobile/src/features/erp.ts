import type { MyErp } from '@/api/types';
import { useApi } from '@/lib/query';

/**
 * What the ERP has for this person: attendance, leave and pay. A company
 * without the ERP answers 404, and guests 403: the app then hides it all.
 */
export function useMyErp() {
    return useApi<{ data: MyErp }>('erp/me');
}

/** What clocking in or a leave changes. */
export const ERP_TOUCHES = ['erp'];
