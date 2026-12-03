import { router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { orders } from '@/routes/staff';

const SOUND_KEY = 'ember-house.staff.sound';
const REPEAT_MS = 30_000;

let audio: AudioContext | null = null;

/** Orders already popped up. Kept between staff screens, but a refresh shows waiting ones again. */
let seen: string[] = [];

/** Three rising notes, so no sound file has to load. */
function ring() {
    if (audio?.state !== 'running') {
        return;
    }

    [660, 880, 1100].forEach((frequency, i) => {
        const start = audio!.currentTime + i * 0.22;
        const tone = audio!.createOscillator();
        const volume = audio!.createGain();
        tone.frequency.value = frequency;
        volume.gain.setValueAtTime(0.0001, start);
        volume.gain.exponentialRampToValueAtTime(0.5, start + 0.02);
        volume.gain.exponentialRampToValueAtTime(0.0001, start + 0.2);
        tone.connect(volume).connect(audio!.destination);
        tone.start(start);
        tone.stop(start + 0.21);
    });
}

export type SoundState = 'on' | 'off' | 'blocked';

/**
 * Rings and shows a pop-up when an order starts waiting to be accepted, and rings again
 * every 30 seconds until none are. Browsers keep sound blocked until someone taps the page.
 */
export function useNewOrderAlert(waiting: string[], enabled: boolean) {
    const [wanted, setWanted] = useState(false);
    const [running, setRunning] = useState(false);
    const list = waiting.join();
    const shown = useRef<string[]>([]);

    const unlock = useCallback(async () => {
        audio ??= new AudioContext();

        try {
            await audio.resume();
        } catch {
            // Still blocked; the button says so.
        }

        setRunning(audio.state === 'running');
    }, []);

    useEffect(() => {
        if (enabled) {
            setWanted(localStorage.getItem(SOUND_KEY) === 'on');
            setRunning(audio?.state === 'running');
        }
    }, [enabled]);

    // Sound was on last time: the first tap anywhere brings it back.
    useEffect(() => {
        if (!enabled || !wanted || running) {
            return;
        }

        const tap = () => void unlock();
        window.addEventListener('pointerdown', tap);

        return () => window.removeEventListener('pointerdown', tap);
    }, [enabled, wanted, running, unlock]);

    useEffect(() => {
        if (!enabled) {
            return;
        }

        const now = list ? list.split(',') : [];
        const fresh = now.filter((number) => !seen.includes(number));
        seen = now;

        // Accepted orders don't need their pop-up any more.
        shown.current
            .filter((number) => !now.includes(number))
            .forEach((number) => toast.dismiss(number));
        shown.current = now;

        fresh.forEach((number) =>
            toast(`New order ${number}`, {
                id: number,
                duration: Infinity,
                // The header, not the order buttons, is what it covers.
                position: 'top-center',
                description: 'Waiting to be accepted.',
                action: {
                    label: 'Open orders',
                    onClick: () => router.visit(orders()),
                },
            }),
        );

        if (fresh.length > 0 && wanted) {
            ring();
        }
    }, [list, enabled, wanted]);

    useEffect(() => {
        if (!enabled || !wanted || !running || !list) {
            return;
        }

        const id = window.setInterval(ring, REPEAT_MS);

        return () => window.clearInterval(id);
    }, [enabled, wanted, running, list]);

    const toggle = async () => {
        // "Blocked" means they want it on: this tap is what unblocks it.
        const on = !(wanted && running);
        localStorage.setItem(SOUND_KEY, on ? 'on' : 'off');
        setWanted(on);

        if (on) {
            await unlock();
            ring();
        }
    };

    const sound: SoundState = !wanted ? 'off' : running ? 'on' : 'blocked';

    return { sound, toggle };
}
