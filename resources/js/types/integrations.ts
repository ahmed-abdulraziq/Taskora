import type { OnlineReason } from '@/types/meetings';

export type IntegrationState =
    | 'not_set_up'
    | 'off'
    | 'untested'
    | 'active'
    | 'credentials_wrong';

/**
 * A company's connection to an online meeting service, as Settings →
 * Integrations shows it. The secret never comes back: only whether one
 * is saved.
 */
export type IntegrationService = {
    state: IntegrationState;
    saved: boolean;
    enabled: boolean;
    tenant_id: string | null;
    client_id: string | null;
    has_secret: boolean;
    secret_expires_on: string | null;
    secret_expiring: boolean;
    status_reason: OnlineReason | null;
    tested_at: string | null;
    organizer_email: string | null;
    organizer: {
        status: 'connected' | 'needs_reconnect' | null;
        name: string | null;
        connected_at: string | null;
    };
    redirect_uri: string;
    permissions: string[];
};
