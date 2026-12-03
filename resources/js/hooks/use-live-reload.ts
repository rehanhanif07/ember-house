import { router } from '@inertiajs/react';
import { useConnectionStatus, useEcho } from '@laravel/echo-react';
import { useCallback, useEffect, useRef } from 'react';

/** While live updates work, a slow check is enough to catch anything missed. */
const CONNECTED_MS = 60_000;

/**
 * Reload some props as soon as the server says an order changed. If the WebSocket
 * server is down it checks every `fallbackMs` instead, so a screen never goes stale.
 */
export function useLiveReload(
    channel: string,
    only: string[],
    {
        fallbackMs,
        connectedMs = CONNECTED_MS,
        enabled = true,
    }: { fallbackMs: number; connectedMs?: number; enabled?: boolean },
) {
    const connected = useConnectionStatus() === 'connected';
    const timer = useRef<number | undefined>(undefined);
    const key = only.join();

    const reload = useCallback(() => {
        router.reload({ only: key.split(',') });
    }, [key]);

    // Several changes at once, like a busy minute, become one reload.
    const reloadSoon = useCallback(() => {
        if (!enabled) {
            return;
        }

        window.clearTimeout(timer.current);
        timer.current = window.setTimeout(reload, 250);
    }, [enabled, reload]);

    useEcho(channel, '.order.changed', reloadSoon, [reloadSoon]);

    useEffect(() => () => window.clearTimeout(timer.current), []);

    useEffect(() => {
        if (!enabled) {
            return;
        }

        const id = window.setInterval(
            reload,
            connected ? connectedMs : fallbackMs,
        );

        return () => window.clearInterval(id);
    }, [enabled, connected, connectedMs, fallbackMs, reload]);

    // Back after a lost connection: fetch what was missed.
    const wasConnected = useRef(connected);

    useEffect(() => {
        if (connected && !wasConnected.current && enabled) {
            reload();
        }

        wasConnected.current = connected;
    }, [connected, enabled, reload]);
}
