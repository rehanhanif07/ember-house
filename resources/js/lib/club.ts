import { currency } from '@/lib/menu';

/** The Ember Club rules the customer pages show. */
export type ClubRules = { perDollar: number; foodOnly: boolean };

export type ClubOffer = ClubRules & { welcome: number; treat: string | null };

export type ClubCard = ClubRules & {
    points: number;
    next: { name: string; toGo: number; percent: number } | null;
    treat: string | null;
};

export function earnText({ perDollar, foodOnly }: ClubRules): string {
    return `Earn ${perDollar} ${perDollar === 1 ? 'point' : 'points'} for every ${currency()}1${foodOnly ? ' on food and drinks' : ''}`;
}
