import type { SVGAttributes } from 'react';

/**
 * Ember House flame mark (from the approved design).
 * Line icon: colour comes from `currentColor`; fill is always off so `fill-current` classes don't paint it solid.
 */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg
            {...props}
            viewBox="0 0 24 24"
            stroke="currentColor"
            strokeWidth={1.8}
            strokeLinecap="round"
            strokeLinejoin="round"
            style={{ fill: 'none', ...props.style }}
            xmlns="http://www.w3.org/2000/svg"
            aria-hidden="true"
        >
            <path d="M12 3c1 3 4 4.5 4 8.5a4 4 0 0 1-8 0c0-1.6.7-2.8 1.6-3.7.2 1.4 1 2.2 1.9 2.2 0-2.6-.5-4.6.5-7z" />
            <path d="M5 21h14" />
        </svg>
    );
}
