import { usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { useLocale } from '@/hooks/use-locale';

type TurnstileApi = {
    render: (
        element: HTMLElement,
        options: Record<string, unknown>,
    ) => string | undefined;
    remove: (id: string) => void;
};

declare global {
    interface Window {
        turnstile?: TurnstileApi;
    }
}

const SCRIPT_URL =
    'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';

function loadScript(): Promise<void> {
    if (window.turnstile) {
        return Promise.resolve();
    }

    return new Promise((resolve, reject) => {
        const existing = document.querySelector<HTMLScriptElement>(
            `script[src="${SCRIPT_URL}"]`,
        );
        const script = existing ?? document.createElement('script');

        script.addEventListener('load', () => resolve());
        script.addEventListener('error', () => reject(new Error('turnstile')));

        if (!existing) {
            script.src = SCRIPT_URL;
            script.async = true;
            document.head.appendChild(script);
        }
    });
}

/**
 * Cloudflare Turnstile, the CAPTCHA on the sign-up form. It adds a hidden
 * "cf-turnstile-response" field to the form. Renders nothing until the
 * server has a site key.
 */
export function Turnstile({ error }: { error?: string }) {
    const { t } = useTranslation();
    const { turnstileSiteKey } = usePage().props;
    const { locale } = useLocale();
    const container = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (!turnstileSiteKey || !container.current) {
            return;
        }

        let widgetId: string | undefined;
        let cancelled = false;

        loadScript()
            .then(() => {
                if (!cancelled && container.current && window.turnstile) {
                    widgetId = window.turnstile.render(container.current, {
                        sitekey: turnstileSiteKey,
                        language: locale,
                        'response-field-name': 'cf-turnstile-response',
                    });
                }
            })
            .catch(() => undefined);

        return () => {
            cancelled = true;

            if (widgetId && window.turnstile) {
                window.turnstile.remove(widgetId);
            }
        };
    }, [turnstileSiteKey, locale]);

    if (!turnstileSiteKey) {
        return null;
    }

    return (
        <div className="grid gap-2">
            <div ref={container} aria-label={t('captcha.label')} />
            <InputError message={error} />
        </div>
    );
}
