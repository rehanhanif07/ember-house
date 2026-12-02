import { cn } from '@/lib/utils';

type Props = {
    name: string;
    saved: boolean;
    onToggle: () => void;
    /** "pill" shows Save / Saved text next to the heart. */
    variant?: 'round' | 'pill';
};

export function HeartButton({
    name,
    saved,
    onToggle,
    variant = 'round',
}: Props) {
    const label = saved
        ? `Remove ${name} from favourites`
        : `Save ${name} to favourites`;

    return (
        <button
            type="button"
            onClick={(e) => {
                e.stopPropagation();
                onToggle();
            }}
            aria-pressed={saved}
            aria-label={label}
            title={label}
            className={cn(
                'flex shrink-0 cursor-pointer items-center justify-center bg-white text-ember-charcoal transition-colors hover:border-ember-charcoal',
                variant === 'round'
                    ? 'size-10 rounded-full border border-[#DCCFBD]'
                    : 'h-11 gap-2 rounded-full border-[1.5px] border-[#DCCFBD] px-3.5 text-sm font-bold',
            )}
        >
            <svg
                width="20"
                height="20"
                viewBox="0 0 24 24"
                fill={saved ? '#E85D2A' : 'none'}
                stroke={saved ? '#E85D2A' : '#1C1A17'}
                strokeWidth="2"
                strokeLinejoin="round"
                aria-hidden="true"
            >
                <path d="M12 20.5s-7.6-4.7-9.4-9.6C1.4 7.6 3.6 4.5 6.9 4.5c2.1 0 3.9 1.2 5.1 3 1.2-1.8 3-3 5.1-3 3.3 0 5.5 3.1 4.3 6.4-1.8 4.9-9.4 9.6-9.4 9.6z" />
            </svg>
            {variant === 'pill' && (saved ? 'Saved' : 'Save')}
        </button>
    );
}
