export type BandPositionKey = 'below' | 'q1' | 'q2' | 'q3' | 'q4' | 'above';

export type BandPosition = {
    band: {
        id: number;
        grade: string;
        country: string;
        job_family: string | null;
        currency: string;
        min: string;
        mid: string;
        max: string;
    } | null;
    salary_in_band_currency: string | null;
    compa_ratio: string | null;
    penetration: string | null;
    position: BandPositionKey | null;
    position_label: string;
    reason: string | null;
};

/** Text colour for a position: outside the range stands out, inside is calm. */
export function positionClass(position: string | null): string {
    switch (position) {
        case 'below':
            return 'text-amber-600 dark:text-amber-400';
        case 'above':
            return 'text-red-600 dark:text-red-400';
        default:
            return '';
    }
}
