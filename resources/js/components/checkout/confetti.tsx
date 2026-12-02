import type { CSSProperties } from 'react';

const COLOURS = [
    '#E85D2A',
    '#F2B441',
    '#2F5214',
    '#B8431A',
    '#FBE3D6',
    '#1C1A17',
];

/** Burst of confetti from one point, plus a "You saved $X" badge. Re-mount (new key) to replay. */
export function PromoCelebration({ saved }: { saved: string }) {
    const bits = Array.from({ length: 28 }, (_, i) => {
        const angle = (i / 28) * Math.PI * 2 + (i % 3) * 0.2;
        const distance = 70 + ((i * 37) % 90);
        const round = i % 3 === 0;
        const size = 6 + (i % 4) * 2;

        return {
            key: i,
            style: {
                position: 'absolute',
                left: 0,
                top: 0,
                width: size,
                height: round ? size : size * 1.6,
                margin: `-${size / 2}px 0 0 -${size / 2}px`,
                borderRadius: round ? '50%' : 2,
                background: COLOURS[i % COLOURS.length],
                '--dx': `${Math.round(Math.cos(angle) * distance)}px`,
                '--dy': `${Math.round(Math.sin(angle) * distance * 0.85) - 10}px`,
                '--rot': `${((i * 97) % 540) - 270}deg`,
                animationDelay: `${(i % 5) * 30}ms`,
            } as CSSProperties,
        };
    });

    return (
        <>
            <div
                aria-hidden="true"
                className="pointer-events-none absolute top-[26px] left-1/2 z-30 size-0"
            >
                {bits.map((b) => (
                    <span key={b.key} className="eh-confetti" style={b.style} />
                ))}
            </div>
            <div
                role="status"
                className="eh-badge pointer-events-none absolute -top-[46px] left-1/2 z-[31] rounded-full bg-ember-charcoal px-4 py-2 text-[15px] font-bold whitespace-nowrap text-ember-gold shadow-[0_8px_20px_rgba(28,26,23,0.3)]"
            >
                🎉 You saved {saved}
            </div>
        </>
    );
}
