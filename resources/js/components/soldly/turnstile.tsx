import { usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

import { type SharedData } from '@/types';

declare global {
    interface Window {
        turnstile?: {
            render: (el: HTMLElement, options: { sitekey: string; callback: (token: string) => void; 'expired-callback': () => void }) => string;
            remove: (id: string) => void;
        };
    }
}

const SCRIPT_SRC = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';

interface TurnstileProps {
    onToken: (token: string) => void;
}

/**
 * Cloudflare Turnstile bot check. Renders nothing when no site key is configured
 * (local development and tests); the server skips the check in that case too.
 */
export function Turnstile({ onToken }: TurnstileProps) {
    const { turnstileSiteKey } = usePage<SharedData>().props;
    const ref = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (!turnstileSiteKey || !ref.current) {
            return;
        }

        let widgetId: string | null = null;
        const mount = () => {
            if (window.turnstile && ref.current && widgetId === null) {
                widgetId = window.turnstile.render(ref.current, {
                    sitekey: turnstileSiteKey,
                    callback: onToken,
                    'expired-callback': () => onToken(''),
                });
            }
        };

        if (window.turnstile) {
            mount();
        } else {
            let script = document.querySelector<HTMLScriptElement>(`script[src="${SCRIPT_SRC}"]`);
            if (!script) {
                script = document.createElement('script');
                script.src = SCRIPT_SRC;
                script.async = true;
                document.head.appendChild(script);
            }
            script.addEventListener('load', mount);
        }

        return () => {
            if (widgetId !== null) {
                window.turnstile?.remove(widgetId);
            }
        };
    }, [turnstileSiteKey, onToken]);

    if (!turnstileSiteKey) {
        return null;
    }

    return <div ref={ref} className="min-h-16" />;
}
